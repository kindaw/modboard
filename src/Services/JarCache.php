<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Exceptions\ApplyException;
use Kindaw\Modboard\Models\Jar;

/**
 * Jars kept on the panel: storage/app/<modboard.cache_path>/<sha1>.jar, one row each in mm_jars.
 * Uploaded and adopted jars live here; Apply streams them to Wings with ServerFiles::writeJar.
 */
class JarCache
{
    public function dir(): string
    {
        return storage_path('app/'.trim((string) config('modboard.cache_path', 'modboard/cache'), '/'));
    }

    public function path(string $sha1): string
    {
        $sha1 = strtolower($sha1);
        if (! preg_match('/^[0-9a-f]{40}$/', $sha1)) {
            throw new ApplyException('bad_sha1');
        }

        return $this->dir().'/'.$sha1.'.jar';
    }

    public function has(string $sha1): bool
    {
        $row = Jar::query()->find(strtolower($sha1));
        if ($row === null) {
            return false;
        }
        $path = $this->path($sha1);
        clearstatcache(true, $path);

        return is_file($path) && filesize($path) === (int) $row->size;
    }

    /** Copy a local jar into the cache (the source file is left alone). */
    public function put(string $localPath, ?string $sourceUrl = null): Jar
    {
        $sha1 = (string) sha1_file($localPath);
        $size = (int) filesize($localPath);
        $dest = $this->path($sha1);
        if (! is_dir(dirname($dest))) {
            @mkdir(dirname($dest), 0750, true);
        }
        if (! is_file($dest) || filesize($dest) !== $size) {
            $part = $dest.'.'.getmypid().'.part';
            if (! @copy($localPath, $part) || ! @rename($part, $dest)) {
                @unlink($part);
                throw new ApplyException('cache_write_failed');
            }
        }

        return Jar::query()->updateOrCreate(['sha1' => $sha1], [
            'size' => $size,
            'path' => trim((string) config('modboard.cache_path', 'modboard/cache'), '/').'/'.$sha1.'.jar',
            'source_url' => $sourceUrl,
            'last_used_at' => now(),
        ]);
    }

    public function touch(string $sha1): void
    {
        Jar::query()->whereKey(strtolower($sha1))->update(['last_used_at' => now()]);
    }

    /**
     * Download a mod site file into the cache, streamed to a temp file and checked by sha1.
     * The URL always comes from the mod site (never from a CSV or a user).
     */
    public function fetch(string $url, string $sha1, string $title): string
    {
        $sha1 = strtolower($sha1);
        if ($this->has($sha1)) {
            $this->touch($sha1);

            return $this->path($sha1);
        }
        if (! ServerFiles::isHttpsUrl($url)) {
            throw new ApplyException('bad_url', ['name' => $title]);
        }
        $tmp = ServerFiles::tempFile();
        try {
            try {
                $response = Http::withUserAgent((string) config('modboard.http.user_agent'))
                    ->timeout(300)
                    ->withOptions(['stream' => true])
                    ->get($url);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                throw new ApplyException('download_failed', ['title' => $title, 'status' => '-'], $e);
            }
            if (! $response->successful()) {
                throw new ApplyException('download_failed', ['title' => $title, 'status' => $response->status()]);
            }
            $body = $response->toPsrResponse()->getBody();
            $out = fopen($tmp, 'wb');
            while (! $body->eof()) {
                fwrite($out, $body->read(1 << 16));
            }
            fclose($out);
            if (sha1_file($tmp) !== $sha1) {
                throw new ApplyException('download_sha1_mismatch', ['title' => $title]);
            }
            $this->put($tmp, $url);
        } finally {
            @unlink($tmp);
        }

        return $this->path($sha1);
    }
}
