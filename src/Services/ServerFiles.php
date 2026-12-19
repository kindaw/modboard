<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\File;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Kindaw\Modboard\Exceptions\ApplyException;

/**
 * The only class that calls Wings file methods (docs/design.md section 4).
 *
 * - Only paths mods/<name>.jar: no "/", no "..", must end in .jar, at most 200 bytes.
 * - Wings overwrites without error and creates missing folders, so the overwrite check is here.
 * - Wings saves any HTTP 200 body as the jar, so every write is read back (streamed to a temp file)
 *   and checked by size and sha1. On a mismatch the file is deleted and the write fails.
 * - Every Wings call can throw ConnectionException; it becomes an ApplyException with a clear message.
 *
 * The raw Wings calls are the protected wings*() methods, so tests can replace only those.
 */
class ServerFiles
{
    public const DIR = '/mods';

    public const MAX_NAME_BYTES = 200;

    /** Seconds for a foreground pull (the stock pull() is fixed at the 15 s panel timeout). */
    public const PULL_TIMEOUT = 300;

    /** Seconds for a streamed write or read-back. */
    public const STREAM_TIMEOUT = 600;

    /**
     * A safe jar file name in mods/, from "<name>.jar", "mods/<name>.jar" or "/mods/<name>.jar".
     *
     * @throws ApplyException
     */
    public static function name(string $filename): string
    {
        $name = $filename;
        foreach (['/mods/', 'mods/'] as $prefix) {
            if (str_starts_with($name, $prefix)) {
                $name = substr($name, strlen($prefix));
                break;
            }
        }
        $ok = $name !== ''
            && strlen($name) <= self::MAX_NAME_BYTES
            && strlen($name) > 4
            && str_ends_with(strtolower($name), '.jar')
            && ! str_contains($name, '/')
            && ! str_contains($name, '\\')
            && ! str_contains($name, '..')
            && ! str_starts_with($name, '.')
            && trim($name) === $name
            && mb_check_encoding($name, 'UTF-8')
            && ! preg_match('/[\x00-\x1F\x7F]/', $name);
        if (! $ok) {
            throw new ApplyException('bad_filename', ['name' => mb_substr(mb_scrub($filename, 'UTF-8'), 0, 80)]);
        }

        return $name;
    }

    public static function isValidName(string $filename): bool
    {
        try {
            self::name($filename);

            return true;
        } catch (ApplyException) {
            return false;
        }
    }

    /**
     * The jars in mods/ (files only; folders, links and other names are left out).
     *
     * @return list<array{name: string, size: int, modified: ?string}>
     */
    public function listMods(Server $server): array
    {
        $raw = $this->guard(fn () => $this->wingsList($server));
        $out = [];
        foreach ($raw as $e) {
            if (! is_array($e) || ! is_string($e['name'] ?? null)) {
                continue;
            }
            if (($e['directory'] ?? false) || ($e['symlink'] ?? false) || ! ($e['file'] ?? true)) {
                continue;
            }
            if (! self::isValidName($e['name'])) {
                continue;
            }
            $out[] = [
                'name' => $e['name'],
                'size' => (int) ($e['size'] ?? 0),
                'modified' => is_string($e['modified'] ?? null) ? $e['modified'] : null,
            ];
        }
        usort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * Let Wings download a jar from the mod CDN into mods/, then check it.
     *
     * @return array{name: string, size: int, sha1: string}
     *
     * @throws ApplyException
     */
    /** @param ?callable(float): void $onProgress 0..1; the Wings download part is a guess (Wings reports none) */
    public function pullJar(Server $server, string $url, string $filename, ?int $expectedSize = null,
        ?string $expectedSha1 = null, bool $overwrite = false, ?callable $onProgress = null): array
    {
        $name = self::name($filename);
        if (! self::isHttpsUrl($url)) {
            throw new ApplyException('bad_url', ['name' => $name]);
        }
        if (! $overwrite) {
            $this->refuseExisting($server, $name);
        }
        $guess = null;
        if ($onProgress !== null) {
            // curl calls this about once a second while Wings downloads; ease towards 70% over the expected time.
            $start = microtime(true);
            $expect = max(2.0, ($expectedSize ?? 5_000_000) / 4_000_000);
            $guess = fn () => $onProgress(0.7 * (1 - exp(-(microtime(true) - $start) / $expect)));
        }
        $stat = $this->guard(fn () => $this->wingsPull($server, $url, $name, $guess), 'pull_failed', ['name' => $name]);
        $size = isset($stat['size']) ? (int) $stat['size'] : null;
        if ($expectedSize !== null && $size !== null && $size !== $expectedSize) {
            $this->deleteQuietly($server, $name);
            throw new ApplyException('size_mismatch', ['name' => $name, 'expected' => $expectedSize, 'got' => $size]);
        }

        return $this->verify($server, $name, $expectedSize, $expectedSha1, self::span($onProgress, 0.7, 0.3));
    }

    /**
     * Stream a local jar (the jar cache or an upload) into mods/, then check it.
     * Wings blocks private URLs, so the panel can never let Wings pull its own cache.
     *
     * @throws ApplyException
     */
    /** @param ?callable(float): void $onProgress 0..1: upload, then the read-back check */
    public function writeJar(Server $server, string $filename, string $localPath, ?string $expectedSha1 = null,
        bool $overwrite = false, ?callable $onProgress = null): void
    {
        $name = self::name($filename);
        if (! is_file($localPath) || ! is_readable($localPath)) {
            throw new ApplyException('local_missing', ['name' => $name]);
        }
        $size = (int) filesize($localPath);
        $sha1 = strtolower($expectedSha1 ?? (string) sha1_file($localPath));
        if (! $overwrite) {
            $this->refuseExisting($server, $name);
        }
        $up = self::span($onProgress, 0, 0.7);
        $this->guard(fn () => $this->wingsWrite($server, $name, $localPath,
            $up === null ? null : fn ($dlTotal, $dlNow, $ulTotal, $ulNow) => $size > 0 && $up($ulNow / $size)), 'write_failed', ['name' => $name]);
        $this->verify($server, $name, $size, $sha1, self::span($onProgress, 0.7, 0.3));
    }

    /**
     * Copy a jar from mods/ to a local temp file (streamed, never held in memory).
     * The caller deletes the file.
     *
     * @throws ApplyException
     */
    public function readJarToTemp(Server $server, string $filename, ?callable $onProgress = null, ?int $size = null): string
    {
        $name = self::name($filename);
        $tmp = self::tempFile();
        $read = $onProgress === null ? null : function ($dlTotal, $dlNow) use ($onProgress, $size) {
            $total = $size ?: $dlTotal;
            if ($total > 0) {
                $onProgress($dlNow / $total);
            }
        };
        try {
            $this->guard(fn () => $this->wingsRead($server, $name, $tmp, $read), 'read_failed', ['name' => $name]);
        } catch (\Throwable $e) {
            File::delete($tmp);
            throw $e;
        }
        clearstatcache(true, $tmp);
        if (! is_file($tmp)) {
            throw new ApplyException('read_failed', ['name' => $name, 'status' => '-']);
        }

        return $tmp;
    }

    /**
     * Delete jars from mods/. Every name is checked before anything is deleted.
     *
     * @param  list<string>  $filenames
     *
     * @throws ApplyException
     */
    public function deleteJars(Server $server, array $filenames): void
    {
        $names = array_values(array_unique(array_map(fn ($f) => self::name((string) $f), $filenames)));
        if ($names === []) {
            return;
        }
        $this->guard(fn () => $this->wingsDelete($server, $names), 'delete_failed', ['name' => implode(', ', $names)]);
    }

    /** An absolute https URL with a host and no whitespace (mod site CDN links). */
    public static function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== ''
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! preg_match('/\s/', $url);
    }

    /** A new empty temp file for jar read-backs. */
    public static function tempFile(): string
    {
        $dir = sys_get_temp_dir();
        $tmp = tempnam($dir, 'modboard-');
        if ($tmp === false) {
            throw new ApplyException('temp_failed');
        }

        return $tmp;
    }

    // ------------------------------------------------------------------ checks

    /** @return array{name: string, size: int, sha1: string} */
    private function verify(Server $server, string $name, ?int $expectedSize, ?string $expectedSha1, ?callable $onProgress = null): array
    {
        try {
            $tmp = $this->readJarToTemp($server, $name, $onProgress, $expectedSize);
        } catch (ApplyException $e) {
            // Can't check it, so don't leave it there.
            $this->deleteQuietly($server, $name);
            throw $e;
        }
        try {
            $size = (int) filesize($tmp);
            $sha1 = (string) sha1_file($tmp);
        } finally {
            File::delete($tmp);
        }
        if ($expectedSize !== null && $size !== $expectedSize) {
            $this->deleteQuietly($server, $name);
            throw new ApplyException('size_mismatch', ['name' => $name, 'expected' => $expectedSize, 'got' => $size]);
        }
        if ($expectedSha1 !== null && $expectedSha1 !== '' && strtolower($expectedSha1) !== $sha1) {
            $this->deleteQuietly($server, $name);
            throw new ApplyException('sha1_mismatch', ['name' => $name]);
        }

        return ['name' => $name, 'size' => $size, 'sha1' => $sha1];
    }

    private function refuseExisting(Server $server, string $name): void
    {
        foreach ($this->listMods($server) as $f) {
            if ($f['name'] === $name) {
                throw new ApplyException('file_exists', ['name' => $name]);
            }
        }
    }

    private function deleteQuietly(Server $server, string $name): void
    {
        try {
            $this->wingsDelete($server, [$name]);
        } catch (\Throwable) {
            // The original error matters more; a later scan shows the file if it is still there.
        }
    }

    /**
     * Run a Wings call and turn transport and HTTP errors into ApplyException.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @param  array<string, scalar|null>  $params
     * @return T
     */
    private function guard(callable $call, string $httpError = 'wings_error', array $params = []): mixed
    {
        try {
            return $call();
        } catch (ApplyException $e) {
            throw $e;
        } catch (ConnectionException $e) {
            throw new ApplyException('wings_unreachable', [], $e);
        } catch (RequestException $e) {
            throw new ApplyException($httpError, $params + ['status' => $e->response->status()], $e);
        } catch (TransferException $e) {
            throw new ApplyException('wings_unreachable', [], $e);
        }
    }

    // ------------------------------------------------------------------ raw Wings calls (replaced in tests)

    private function repo(Server $server): DaemonFileRepository
    {
        return app(DaemonFileRepository::class)->setServer($server);
    }

    /** @return array<mixed> raw list-directory entries; [] when mods/ does not exist */
    protected function wingsList(Server $server): array
    {
        try {
            $raw = $this->repo($server)->getDirectory(self::DIR);
        } catch (RequestException $e) {
            if ($e->response->status() === 404) {
                return [];
            }
            throw $e;
        }

        return is_array($raw) && array_is_list($raw) ? $raw : [];
    }

    /**
     * Foreground pull with a long timeout (docs/spike.md item 2). Never background mode: it never reports failure.
     *
     * @return array<string, mixed> Wings' stat of the written file
     */
    /** Maps a 0..1 callback onto [$from, $from + $width], clamped. */
    private static function span(?callable $p, float $from, float $width): ?callable
    {
        return $p === null ? null : fn (float $f) => $p($from + $width * max(0.0, min(1.0, $f)));
    }

    /** @param ?callable $progress Guzzle progress callback */
    protected function wingsPull(Server $server, string $url, string $name, ?callable $progress = null): array
    {
        $response = $this->repo($server)->getHttpClient()
            ->withOptions($progress === null ? [] : ['progress' => $progress])
            ->timeout(self::PULL_TIMEOUT)
            ->post("/api/servers/{$server->uuid}/files/pull", [
                'url' => $url,
                'root' => self::DIR,
                'file_name' => $name,
                'foreground' => true,
            ])
            ->throw();

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /** Streamed write: the jar is never held in PHP memory (docs/spike.md item 3). */
    protected function wingsWrite(Server $server, string $name, string $localPath, ?callable $progress = null): void
    {
        $fh = fopen($localPath, 'rb');
        if ($fh === false) {
            throw new ApplyException('local_missing', ['name' => $name]);
        }
        $this->repo($server)->getHttpClient()
            ->timeout(self::STREAM_TIMEOUT)
            ->withOptions($progress === null ? [] : ['progress' => $progress])
            ->withQueryParameters(['file' => self::DIR.'/'.$name])
            ->withBody(Utils::streamFor($fh), 'application/octet-stream')
            ->post("/api/servers/{$server->uuid}/files/write")
            ->throw();
    }

    /** Streamed read into $sinkPath (never getContent(), which holds the whole file in memory). */
    protected function wingsRead(Server $server, string $name, string $sinkPath, ?callable $progress = null): void
    {
        $this->repo($server)->getHttpClient()
            ->timeout(self::STREAM_TIMEOUT)
            ->withOptions(['sink' => $sinkPath] + ($progress === null ? [] : ['progress' => $progress]))
            ->get("/api/servers/{$server->uuid}/files/contents", ['file' => self::DIR.'/'.$name])
            ->throw();
    }

    /** @param list<string> $names already checked */
    protected function wingsDelete(Server $server, array $names): void
    {
        $response = $this->repo($server)->deleteFiles(self::DIR, $names);
        if (is_object($response) && method_exists($response, 'throw')) {
            $response->throw();
        }
    }
}
