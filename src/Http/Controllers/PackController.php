<?php

namespace Kindaw\Modboard\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\JarCache;
use Kindaw\Modboard\Services\PackwizExporter;
use Kindaw\Modboard\Support\ZipStream;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the packwiz pack of a server at its secret link. Built fresh on every request from the saved mod list,
 * so it is always what Apply last saw. Server-only mods are not in it. Any wrong token or file is the same 404.
 */
class PackController
{
    private const HEADERS = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-cache', 'Referrer-Policy' => 'no-referrer'];

    public function file(string $token, string $path, PackwizExporter $exporter): Response
    {
        $files = $this->files($token, $exporter);

        return response($files[$path] ?? abort(404), 200, ['Content-Type' => 'text/plain; charset=utf-8'] + self::HEADERS);
    }

    /**
     * The jars of the pack as mods/<file>.jar, streamed. A jar the panel does not have is downloaded first, only from
     * a mod site's own URL: an own jar's link is typed by a user and is never fetched from this public route.
     */
    public function zip(string $token, PackwizExporter $exporter, JarCache $cache): StreamedResponse
    {
        [$row, $mods] = $this->pack($token);
        $keys = $this->build($row, $mods, $exporter)['mods'];
        // Each download holds a PHP worker until the player has it all; a panel has few, so only two at a time.
        foreach ([1, 2] as $slot) {
            $lock = Cache::lock("modboard:zip:$slot", 1800);
            if ($lock->get()) {
                break;
            }
            $lock = null;
        }
        abort_if($lock === null, 429, 'Other downloads are running. Try again in a few minutes.', ['Retry-After' => '120']);
        register_shutdown_function(static fn () => $lock->release());

        return response()->streamDownload(function () use ($mods, $keys, $cache, $lock) {
            ignore_user_abort(true); // checked below, so the slot is freed when the player gives up
            set_time_limit(0); // the first download of a big list takes minutes
            $zip = new ZipStream;
            $taken = $missing = [];
            foreach ($mods as $m) {
                if (connection_aborted()) {
                    break;
                }
                if (! isset($keys[$m->key])) {
                    continue;
                }
                $name = preg_replace('/[^A-Za-z0-9._+ ()\[\]-]/', '_', basename((string) $m->filename));
                if (isset($taken[strtolower($name)])) {
                    continue;
                }
                try {
                    if ($cache->has((string) $m->sha1)) {
                        $path = $cache->path((string) $m->sha1);
                        $cache->markUsed((string) $m->sha1);
                    } elseif (in_array($m->src, ['mr', 'cf'], true) && $m->file_url) {
                        $path = $cache->fetch((string) $m->file_url, (string) $m->sha1, $m->title);
                    } else {
                        $missing[] = $m->title;

                        continue;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $missing[] = $m->title;

                    continue;
                }
                $taken[strtolower($name)] = true;
                $zip->addFile('mods/'.$name, $path);
            }
            if ($missing) {
                $zip->addString('MISSING.txt', "These mods could not be added. Ask the server owner for them:\n".implode("\n", $missing)."\n");
            }
            $zip->finish();
            $lock->release();
        }, 'modboard-mods.zip', ['Content-Type' => 'application/zip', 'X-Accel-Buffering' => 'no'] + self::HEADERS);
    }

    /** @return array<string, string> */
    private function files(string $token, PackwizExporter $exporter): array
    {
        [$row, $mods] = $this->pack($token);

        return $this->build($row, $mods, $exporter)['files'];
    }

    /** @return array{0: ServerSettings, 1: \Illuminate\Support\Collection<int, Mod>} */
    private function pack(string $token): array
    {
        $row = ServerSettings::query()->where('pack_token', $token)->first();
        abort_if($row === null || $row->enabled === false || ! $row->loader || ! $row->mc, 404);

        return [$row, Mod::query()->where('server_id', $row->server_id)->orderBy('key')->get()];
    }

    private function build(ServerSettings $row, iterable $mods, PackwizExporter $exporter): array
    {
        return $exporter->build($row, (string) ($row->server?->name ?? 'Modboard pack'), $mods, clientOnly: true);
    }
}
