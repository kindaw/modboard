<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\Providers\ProviderRegistry;

/**
 * The saved loader and Minecraft version are the truth; the egg only suggests. When the egg says something
 * else, the page shows a notice (differs()), counts which mods have a file for the egg's loader and version
 * (check(), cached), and lets a user with mods.manage switch (switch()).
 *
 * Switching saves the new loader and version and flags the mods that have no file for it
 * (notes.nofile). It never changes a mod's file, version or entry, and never removes a mod: that stays a
 * normal change with an Apply preview.
 */
class LoaderSwitch
{
    /** How long a compatibility answer is kept (seconds). */
    public const TTL = 21600;

    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ModService $mods,
    ) {}

    /**
     * The loader and version the egg now says, if that differs from what is saved. Parts the egg does not
     * say are taken from the saved values.
     *
     * @param  array{loader?: ?string, mc?: ?string}  $detected  from ServerQualifier::detect()
     * @return ?array{loader: string, mc: string}
     */
    public static function differs(array $detected, ServerSettings $row): ?array
    {
        if (! in_array($row->loader, ServerSettings::LOADERS, true) || trim((string) $row->mc) === '') {
            return null; // nothing saved yet: that is the first visit, not a change
        }
        $loader = in_array($detected['loader'] ?? null, ServerSettings::LOADERS, true) ? (string) $detected['loader'] : (string) $row->loader;
        $mc = trim((string) ($detected['mc'] ?? '')) !== '' ? trim((string) $detected['mc']) : (string) $row->mc;
        if ($loader === $row->loader && $mc === (string) $row->mc) {
            return null;
        }

        return ['loader' => $loader, 'mc' => $mc];
    }

    /** @return array{has: list<string>, no: list<string>, unknown: list<string>, at: string}|null null = not checked yet */
    public function cached(ServerSettings $row, string $loader, string $mc): ?array
    {
        $r = Cache::get(self::cacheKey($row, $loader, $mc));

        return is_array($r) ? $r : null;
    }

    /**
     * Ask the mod sites which of the list's mods have a file for this loader and version, and keep the
     * answer. Own jars are left out. A mod the site could not answer for goes in "unknown", never in "no".
     *
     * @return array{has: list<string>, no: list<string>, unknown: list<string>, at: string}
     */
    public function check(ServerSettings $row, string $loader, string $mc): array
    {
        $out = ['has' => [], 'no' => [], 'unknown' => [], 'at' => now()->toIso8601String()];
        foreach (self::checkable($row) as $m) {
            try {
                $found = $this->providers->get($m->src)->versions($m->remote_id, $loader, $mc);
            } catch (ModboardException) {
                $out['unknown'][] = $m->key;

                continue;
            }
            $out[$found ? 'has' : 'no'][] = $m->key;
        }
        Cache::put(self::cacheKey($row, $loader, $mc), $out, self::TTL);

        return $out;
    }

    /**
     * Save the new loader and Minecraft version and mark the mods without a file. Uses the cached
     * answer when there is one, else asks the mod sites now. One history entry.
     *
     * @return array{has: int, no: int, unknown: int}
     *
     * @throws ModboardException
     */
    public function switch(ServerSettings $row, string $loader, string $mc, ?int $userId = null): array
    {
        $mc = trim($mc);
        if (! in_array($loader, ServerSettings::LOADERS, true) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,31}$/', $mc) !== 1) {
            throw new ModboardException('bad_target');
        }

        return $this->mods->locked($row, function () use ($row, $loader, $mc, $userId) {
            $compat = $this->cached($row, $loader, $mc) ?? $this->check($row, $loader, $mc);
            $list = ModList::load($row); // needs a saved loader: a switch is never a first setup
            $no = array_flip($compat['no']);
            $has = array_flip($compat['has']);
            $row->loader = $loader;
            $row->mc = $mc;
            foreach ($list->mods as $key => $m) {
                $notes = $m->notes ?? [];
                if (isset($no[$key])) {
                    $notes['nofile'] = ['loader' => $loader, 'mc' => $mc, 'at' => now()->toIso8601String()];
                } elseif (isset($has[$key])) {
                    unset($notes['nofile']);
                } else {
                    continue; // unknown or own jar: leave as it was
                }
                $m->notes = $notes ?: null;
            }
            DB::transaction(function () use ($row, $list, $loader, $mc, $userId) {
                $row->save();
                $this->mods->commit($list, (string) __('modboard::strings.history.switch', ['loader' => $loader, 'mc' => $mc]), $userId);
            });

            return ['has' => count($compat['has']), 'no' => count($compat['no']), 'unknown' => count($compat['unknown'])];
        });
    }

    /** @return list<Mod> the list's mods that come from a mod site */
    private static function checkable(ServerSettings $row): array
    {
        return Mod::query()->where('server_id', $row->server_id)->whereIn('src', ['mr', 'cf'])->orderBy('id')->get()->all();
    }

    /** The key changes with the target and with the set of mods, so an edited list is checked again. */
    private static function cacheKey(ServerSettings $row, string $loader, string $mc): string
    {
        $keys = Mod::query()->where('server_id', $row->server_id)->whereIn('src', ['mr', 'cf'])->orderBy('key')->pluck('key')->all();

        return 'modboard:compat:'.$row->server_id.':'.$loader.':'.$mc.':'.md5(implode('|', $keys));
    }

    /** The "already asked" flag of the queued check (so the page asks once, not on every render). */
    public static function pendingKey(int $serverId, string $loader, string $mc): string
    {
        return 'modboard:compat-pending:'.$serverId.':'.$loader.':'.$mc;
    }
}
