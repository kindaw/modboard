<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Support\Toml;
use Kindaw\Modboard\Support\TomlException;
use ZipArchive;

/**
 * Reads a mod jar: loader, mod id, name, version and which side it runs on.
 *
 * Jars are untrusted. Only a fixed list of metadata entries is read, by exact name, each capped at
 * modboard.jar.max_meta_bytes after decompression. Nothing is extracted to disk.
 */
class JarInspector
{
    private const ENTRIES = [
        'fabric' => 'fabric.mod.json',
        'quilt' => 'quilt.mod.json',
        'neoforge' => 'META-INF/neoforge.mods.toml',
        'forge' => 'META-INF/mods.toml',
    ];

    /**
     * @return array{loader: ?string, loaders: list<string>, side: ?array, modId: ?string, name: ?string, version: ?string}
     *
     * @throws ModboardException when the file is not a readable zip
     */
    public function inspect(string $path, ?string $wantLoader = null): array
    {
        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ModboardException('jar_invalid', ['name' => basename($path)]);
        }
        try {
            return $this->read($zip, $wantLoader);
        } finally {
            $zip->close();
        }
    }

    private function read(ZipArchive $zip, ?string $wantLoader): array
    {
        $found = []; // list of [loader, side, info]

        $text = $this->entry($zip, self::ENTRIES['fabric']);
        if ($text !== null) {
            $j = json_decode($text, true);
            $info = is_array($j) ? [
                'modId' => self::str($j['id'] ?? null),
                'name' => self::str($j['name'] ?? null),
                'version' => self::str($j['version'] ?? null),
            ] : [];
            $env = is_array($j) && array_key_exists('environment', $j) ? self::str($j['environment']) : self::grabJson($text, 'environment');
            $found[] = ['fabric', self::envSide($env ?? '*', 'fabric.mod.json'), $info];
        }

        $text = $this->entry($zip, self::ENTRIES['quilt']);
        if ($text !== null) {
            $env = self::grabJson($text, 'environment') ?? '*';
            $found[] = ['quilt', self::envSide($env, 'quilt.mod.json'), []];
        }

        foreach (['neoforge', 'forge'] as $loader) {
            $text = $this->entry($zip, self::ENTRIES[$loader]);
            if ($text !== null) {
                [$side, $info] = self::forgeSide($text);
                $found[] = [$loader, $side, $info];
            }
        }

        if (! $found) {
            return ['loader' => null, 'loaders' => [], 'side' => null, 'modId' => null, 'name' => null, 'version' => null];
        }

        $pick = null;
        foreach ($found as $f) {
            if ($f[0] === $wantLoader) {
                $pick = $f;
                break;
            }
        }
        // Old NeoForge used mods.toml; Quilt runs Fabric mods.
        $fallback = ['neoforge' => 'forge', 'quilt' => 'fabric'][$wantLoader ?? ''] ?? null;
        if ($pick === null && $fallback !== null) {
            foreach ($found as $f) {
                if ($f[0] === $fallback) {
                    $pick = $f;
                    break;
                }
            }
        }
        $pick ??= $found[0];
        [$loader, $side, $info] = $pick;

        $version = $info['version'] ?? null;
        if ($version !== null && str_contains($version, '${')) {
            $manifest = $this->entry($zip, 'META-INF/MANIFEST.MF');
            if ($manifest !== null && preg_match('/^Implementation-Version:\s*(.+)$/m', $manifest, $m)) {
                $version = trim($m[1]);
            }
        }

        return [
            'loader' => $loader,
            'loaders' => array_map(fn ($f) => $f[0], $found),
            'side' => $side,
            'modId' => $info['modId'] ?? null,
            'name' => $info['name'] ?? null,
            'version' => $version,
        ];
    }

    /**
     * True when a jar built for another loader is put on this server (the warning on adopt/upload).
     *
     * @param  array{loader: ?string, loaders: list<string>}  $info
     */
    public static function wrongLoader(array $info, string $serverLoader): bool
    {
        $l = $info['loader'] ?? null;
        if ($l === null || $l === $serverLoader || in_array($serverLoader, $info['loaders'] ?? [], true)) {
            return false;
        }

        return ! (($serverLoader === 'neoforge' && $l === 'forge') || ($serverLoader === 'quilt' && $l === 'fabric'));
    }

    /** One metadata entry as UTF-8 text, or null if missing or too big. */
    private function entry(ZipArchive $zip, string $name): ?string
    {
        $max = (int) config('modboard.jar.max_meta_bytes', 1024 * 1024);
        $stat = $zip->statName($name);
        if ($stat === false || ($stat['size'] ?? 0) > $max) {
            return null;
        }
        // Cap the decompressed length too, in case the header lies about the size.
        $data = @$zip->getFromName($name, $max + 1); // a bad CRC warns (the panel turns that into an exception) and returns false
        if ($data === false || strlen($data) > $max) {
            return null;
        }

        return mb_convert_encoding($data, 'UTF-8', 'UTF-8');
    }

    private static function envSide(string $env, string $file): array
    {
        $side = ['client' => 'client', 'server' => 'server'][$env] ?? 'both';

        return ['side' => $side, 'conf' => 'high',
            'ev' => (string) __('modboard::strings.side_ev.env', ['file' => $file, 'env' => $env])];
    }

    /** @return array{0: array, 1: array} [side guess, {modId, name, version}] */
    private static function forgeSide(string $text): array
    {
        try {
            $t = Toml::parse($text);
            $mods = $t['mods'] ?? [[]];
            $mod = is_array($mods) && array_is_list($mods) && isset($mods[0]) && is_array($mods[0]) ? $mods[0] : [];
            $clientOnly = ($t['clientSideOnly'] ?? null) === true;
            $display = self::str($mod['displayTest'] ?? $t['displayTest'] ?? null);
            $info = [
                'modId' => self::str($mod['modId'] ?? null),
                'name' => self::str($mod['displayName'] ?? null),
                'version' => self::str($mod['version'] ?? null),
            ];
        } catch (TomlException) {
            $grab = function (string $k) use ($text): ?string {
                return preg_match('/^\s*'.$k.'\s*=\s*"?([^"\n]*)"?/m', $text, $m) ? trim($m[1]) : null;
            };
            $clientOnly = strtolower($grab('clientSideOnly') ?? '') === 'true';
            $display = $grab('displayTest');
            $info = ['modId' => $grab('modId'), 'name' => $grab('displayName'), 'version' => $grab('version')];
        }

        $ev = fn (string $key) => (string) __('modboard::strings.side_ev.'.$key, ['value' => $display ?? 'default']);
        if ($clientOnly) {
            $side = ['side' => 'client', 'conf' => 'high', 'ev' => $ev('client_only')];
        } elseif ($display === 'IGNORE_ALL_VERSION') {
            $side = ['side' => 'client', 'conf' => 'medium', 'ev' => $ev('ignore_all')];
        } elseif ($display === 'IGNORE_SERVER_VERSION') {
            $side = ['side' => 'server', 'conf' => 'medium', 'ev' => $ev('ignore_server')];
        } else {
            $side = ['side' => 'both', 'conf' => 'low', 'ev' => $ev('display_test')];
        }

        return [$side, $info];
    }

    /** A "key": "value" pair found by pattern, for JSON that does not decode. */
    private static function grabJson(string $text, string $key): ?string
    {
        return preg_match('/"'.preg_quote($key, '/').'"\s*:\s*"([^"]*)"/', $text, $m) ? $m[1] : null;
    }

    private static function str(mixed $v): ?string
    {
        return is_string($v) || is_int($v) || is_float($v) ? (string) $v : null;
    }
}
