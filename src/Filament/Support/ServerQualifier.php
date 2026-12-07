<?php

namespace Kindaw\Modboard\Filament\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * Which servers get the Modboard page, and which loader and Minecraft version they run
 * (docs/design.md section 5, docs/spike.md item 6).
 *
 * Show when the egg has the tag "minecraft", not "proxy", and a loader is found from, in order:
 * (1) an egg tag, (2) a loader-version variable, (3) the egg name, (4) the per-server setup.
 * An admin can also switch the page on or off by hand (mm_server_settings.enabled).
 */
class ServerQualifier
{
    /** Longer names first: "neoforge" contains "forge". */
    public const LOADERS = ['neoforge', 'quilt', 'fabric', 'forge'];

    public const LOADER_VARIABLES = [
        'NEOFORGE_VERSION' => 'neoforge',
        'QUILT_VERSION' => 'quilt',
        'FABRIC_VERSION' => 'fabric',
        'FORGE_VERSION' => 'forge',
    ];

    public const MC_VARIABLES = ['MINECRAFT_VERSION', 'MC_VERSION'];

    /**
     * What the egg and the variables say, as plain data (no Pelican classes, so it can be tested).
     *
     * @param  list<string>  $tags  egg tags
     * @param  list<string>  $variableNames  env variable names the server has
     * @param  array<string, ?string>  $variableValues  env variable => value (only the MC version ones are read)
     * @return array{minecraft: bool, proxy: bool, loader: ?string, loaderFrom: ?string, mc: ?string, mcFrom: ?string, mcLatest: bool}
     */
    public static function inspect(array $tags, string $eggName, array $variableNames, array $variableValues = []): array
    {
        $tags = array_map(fn ($t) => strtolower(trim((string) $t)), $tags);
        $loader = $from = null;
        foreach (self::LOADERS as $l) {
            if (in_array($l, $tags, true)) {
                [$loader, $from] = [$l, 'tag'];
                break;
            }
        }
        if ($loader === null) {
            $names = array_map('strtoupper', $variableNames);
            foreach (self::LOADER_VARIABLES as $var => $l) {
                if (in_array($var, $names, true)) {
                    [$loader, $from] = [$l, 'variable'];
                    break;
                }
            }
        }
        if ($loader === null) {
            $name = strtolower($eggName);
            foreach (self::LOADERS as $l) {
                if (str_contains($name, $l)) {
                    [$loader, $from] = [$l, 'name'];
                    break;
                }
            }
        }
        $mc = $mcFrom = null;
        $latest = false;
        foreach (self::MC_VARIABLES as $var) {
            if (! array_key_exists($var, $variableValues)) {
                continue;
            }
            $value = trim((string) $variableValues[$var]);
            if ($value === '' || strtolower($value) === 'latest') {
                $latest = true;
                $mcFrom = $var;

                continue;
            }
            [$mc, $mcFrom, $latest] = [$value, $var, false];
            break;
        }

        return [
            'minecraft' => in_array('minecraft', $tags, true),
            'proxy' => in_array('proxy', $tags, true),
            'loader' => $loader, 'loaderFrom' => $from,
            'mc' => $mc, 'mcFrom' => $mcFrom, 'mcLatest' => $latest,
        ];
    }

    /**
     * Same, read from a Pelican server (egg tags, egg name, variables). "latest" is resolved to a real version.
     *
     * @return array{minecraft: bool, proxy: bool, loader: ?string, loaderFrom: ?string, mc: ?string, mcFrom: ?string, mcLatest: bool}
     */
    public static function detect(object $server, bool $resolveLatest = true): array
    {
        $egg = $server->egg ?? null;
        $tags = (array) ($egg->tags ?? []);
        $names = [];
        $values = [];
        foreach ($server->variables()->get() as $v) {
            $env = (string) $v->env_variable;
            $names[] = $env;
            if (in_array($env, self::MC_VARIABLES, true)) {
                $values[$env] = $v->server_value ?? $v->default_value ?? null;
            }
        }
        $info = self::inspect($tags, (string) ($egg->name ?? ''), $names, $values);
        if ($resolveLatest && $info['mc'] === null && $info['mcLatest']) {
            $info['mc'] = self::latestRelease();
        }

        return $info;
    }

    /**
     * Does this server get the page? $autoShow is the plugin-wide "show on qualifying servers" switch.
     * The per-server override (enabled true or false) wins over everything else.
     */
    public static function shows(array $info, ?ServerSettings $row, bool $autoShow = true): bool
    {
        if ($row?->enabled !== null) {
            return (bool) $row->enabled;
        }
        if (! $autoShow || ! $info['minecraft'] || $info['proxy']) {
            return false;
        }

        return $info['loader'] !== null || in_array($row?->loader, ServerSettings::LOADERS, true);
    }

    /** Full check for a Pelican server (reads the DB). */
    public static function qualifies(object $server): bool
    {
        $row = ServerSettings::query()->where('server_id', $server->id)->first();

        return self::shows(self::detect($server, false), $row, UiSettings::showOnQualifying());
    }

    /** The newest Minecraft release known to Modrinth; cached for an hour. Null if it can't be found. */
    public static function latestRelease(): ?string
    {
        return Cache::remember('modboard:latest-mc', 3600, function () {
            try {
                $res = Http::acceptJson()
                    ->withUserAgent((string) config('modboard.http.user_agent', 'Modboard'))
                    ->timeout((int) config('modboard.http.timeout', 30))
                    ->get(rtrim((string) config('modboard.modrinth.base_url'), '/').'/tag/game_version');
            } catch (\Throwable) {
                return null;
            }
            if (! $res->successful()) {
                return null;
            }
            $best = null;
            $bestDate = '';
            foreach ((array) $res->json() as $v) {
                if (($v['version_type'] ?? '') === 'release' && ($v['date'] ?? '') > $bestDate) {
                    [$best, $bestDate] = [(string) $v['version'], (string) $v['date']];
                }
            }

            return $best;
        });
    }
}
