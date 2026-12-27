<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * Builds the packwiz files of a server's mod list: pack.toml, index.toml and mods/<slug>.pw.toml.
 * With $clientOnly (the public player link) server-only mods are left out too.
 * Disabled mods are left out. Own jars (local:) go in only with a download link: the one the owner set, or one from
 * $jarUrls (mod key => url, the GitHub push hosts the jar itself); the rest are reported.
 */
class PackwizExporter
{
    /**
     * @param  iterable<Mod>  $mods
     * @param  array<string, string>  $jarUrls  own jar key => download url, for jars without a saved link
     * @return array{files: array<string, string>, count: int, skipped: list<string>, own: list<string>, mods: array<string, string>}  mods: key => hash of its .pw.toml
     */
    public function build(ServerSettings $server, string $packName, iterable $mods, bool $clientOnly = false, array $jarUrls = []): array
    {
        $mods = is_array($mods) ? array_values($mods) : iterator_to_array($mods, false);
        $sides = SideResolver::forMods($mods);
        usort($mods, fn (Mod $a, Mod $b) => $a->key <=> $b->key);

        $files = [];
        $skipped = [];
        $own = []; // own jars given a URL through $jarUrls
        $included = [];
        $taken = []; // lower-cased file names in use: sanitising can make two slugs the same
        foreach ($mods as $m) {
            if ($m->disabled) {
                continue;
            }
            $side = $sides[$m->key][0] ?? 'both';
            if ($clientOnly && $side === 'server') {
                continue;
            }
            $url = $m->src === 'local' && ! $m->file_url ? ($jarUrls[$m->key] ?? null) : null;
            $toml = $this->modToml($m, $side, $url);
            if ($url !== null && $toml !== null) {
                $own[] = $m->key;
            }
            if ($toml === null) {
                $skipped[] = $m->title;

                continue;
            }
            $base = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) ($m->slug ?: $m->remote_id)) ?: 'mod';
            for ($name = $base, $n = 2; isset($taken[strtolower($name)]); $n++) {
                $name = $base.'-'.$n; // sorted by key, so the same mod always gets the same name
            }
            $taken[strtolower($name)] = true;
            $files['mods/'.$name.'.pw.toml'] = $toml;
            $included[$m->key] = hash('sha256', $toml);
        }

        $index = "hash-format = \"sha256\"\n";
        foreach ($files as $path => $body) {
            $index .= "\n[[files]]\nfile = ".self::s($path)."\nhash = ".self::s(hash('sha256', $body))."\nmetafile = true\n";
        }

        $pack = 'name = '.self::s($packName)."\npack-format = \"packwiz:1.1.0\"\n\n[index]\nfile = \"index.toml\"\n"
            ."hash-format = \"sha256\"\nhash = ".self::s(hash('sha256', $index))."\n\n[versions]\n"
            .'minecraft = '.self::s((string) $server->mc)."\n";
        // Loader line (fabric = "0.16.10"): a saved version wins, else the egg variable or the loader's newest stable build.
        $loaderVersion = $server->loader_version ?: ($server->loader && $server->mc
            ? ServerQualifier::loaderVersion($server->server, (string) $server->loader, (string) $server->mc) : null);
        if ($server->loader && $loaderVersion) {
            $pack .= $server->loader.' = '.self::s((string) $loaderVersion)."\n";
        }

        return ['files' => ['pack.toml' => $pack, 'index.toml' => $index] + $files, 'count' => count($files), 'skipped' => $skipped, 'own' => $own, 'mods' => $included];
    }

    private function modToml(Mod $m, string $side, ?string $ownUrl = null): ?string
    {
        $out = 'name = '.self::s($m->title)."\nfilename = ".self::s($m->filename)."\nside = ".self::s($side)."\n\n[download]\n";
        if (($m->src === 'mr' || $m->src === 'local') && ($m->file_url || $ownUrl)) {
            $out .= 'url = '.self::s((string) ($m->file_url ?: $ownUrl))."\n";
        } elseif ($m->src === 'cf') {
            $out .= "mode = \"metadata:curseforge\"\n";
        } else {
            return null;
        }
        $out .= "hash-format = \"sha1\"\nhash = ".self::s($m->sha1)."\n";
        if ($m->src === 'local') {
            return $out; // no mod site to update from
        }

        return $out."\n".($m->src === 'mr'
            ? "[update.modrinth]\nmod-id = ".self::s($m->remote_id)."\nversion = ".self::s($m->version_id)."\n"
            : '[update.curseforge]'."\nfile-id = ".(int) $m->version_id."\nproject-id = ".(int) $m->remote_id."\n");
    }

    /** A TOML basic string. */
    private static function s(string $v): string
    {
        // json leaves DEL raw, TOML does not allow it; bad UTF-8 becomes U+FFFD instead of an exception.
        return str_replace("\x7f", '\u007f', json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
    }
}
