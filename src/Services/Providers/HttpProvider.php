<?php

namespace Kindaw\Modboard\Services\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Shared JSON-over-HTTP code for the mod sites. A 404 is "not found" (null), any other error throws.
 */
abstract class HttpProvider implements ProviderInterface
{
    abstract protected function baseUrl(): string;

    /** Human name for messages: "Modrinth" or "CurseForge". */
    abstract public function name(): string;

    protected function request(): PendingRequest
    {
        return Http::acceptJson()
            ->withUserAgent((string) config('modboard.http.user_agent', 'Modboard'))
            ->timeout((int) config('modboard.http.timeout', 30));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>|null
     */
    protected function get(string $path, array $query = []): ?array
    {
        // Kept 10 minutes: Add reuses what the Download dialog just fetched (each lookup is 1-3 s from the panel).
        // A 404 (null) and errors are not kept. Inside fresh() the site is always asked (and the copy renewed).
        $key = 'modboard:provider:'.sha1($this->baseUrl().'|'.$path.'|'.http_build_query($query));
        if (! self::$fresh) {
            return Cache::remember($key, 600, fn () => $this->send('GET', $path, $query));
        }
        $r = $this->send('GET', $path, $query);
        if ($r !== null) {
            Cache::put($key, $r, 600);
        }

        return $r;
    }

    private static bool $fresh = false;

    /** Run $fn with live lookups only: for anything that decides which version is newest. */
    public static function fresh(callable $fn): mixed
    {
        $was = self::$fresh;
        self::$fresh = true;
        try {
            return $fn();
        } finally {
            self::$fresh = $was;
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>|null
     */
    protected function post(string $path, array $body): ?array
    {
        return $this->send('POST', $path, $body);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<mixed>|null
     */
    private function send(string $method, string $path, array $data): ?array
    {
        $url = rtrim($this->baseUrl(), '/').'/'.ltrim($path, '/');
        try {
            $req = $this->request();
            $res = $method === 'GET' ? $req->get($url, $data) : $req->post($url, $data);
        } catch (ConnectionException) {
            // The exception text can contain request details; keep it out of the message.
            throw new ProviderException('provider_unreachable', ['site' => $this->name()]);
        }
        if ($res->status() === 404) {
            return null;
        }
        if (! $res->successful()) {
            throw new ProviderException('provider_error', ['site' => $this->name(), 'status' => $res->status()]);
        }
        $json = $res->json();

        return is_array($json) ? $json : null;
    }

    /** Encode one path segment (ids come from users or CSV files). */
    protected static function seg(string $s): string
    {
        return rawurlencode($s);
    }
}
