<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\Providers\ModrinthProvider;
use Kindaw\Modboard\Services\Providers\ProjectInfo;
use Kindaw\Modboard\Services\Providers\ProviderRegistry;
use Kindaw\Modboard\Services\Providers\VersionInfo;
use Kindaw\Modboard\Services\Providers\VersionSelector;
use Kindaw\Modboard\Support\Slug;

/**
 * What the buttons do to a server's mod list: add, remove, version, pin, disable, side, update.
 * Every change is saved together with a snapshot. Server files change only on Apply.
 */
class ModService
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly DependencyPlanner $planner,
        private readonly Snapshots $snapshots,
    ) {}

    /**
     * Add a mod and its missing required dependencies.
     *
     * @param  list<string>  $skip  required dependency keys not to install
     * @param  list<string>  $optional  optional dependency keys to install too
     * @return array{added: list<string>, warn: list<string>, nofile: list<string>}
     */
    public function add(ServerSettings $server, string $src, string $id, ?string $versionId = null, ?bool $pinned = null,
        array $skip = [], array $optional = [], ?int $userId = null): array
    {
        return $this->locked($server, function () use ($server, $src, $id, $versionId, $pinned, $skip, $optional, $userId) {
            $list = ModList::load($server);
            $report = self::emptyReport();
            $seen = [];
            $key = $this->install($list, $src, $id, $versionId, false, $pinned ?? ($versionId !== null), $seen, $report, $skip);
            $list->get($key)?->setAttribute('is_dep', false);
            foreach ($optional as $ok) {
                [$osrc, $oid] = array_pad(explode(':', (string) $ok, 2), 2, '');
                if (! in_array($osrc, ['mr', 'cf'], true) || $oid === '' || $list->has((string) $ok)) {
                    continue;
                }
                try {
                    $seenOpt = [];
                    $this->install($list, $osrc, $oid, null, false, false, $seenOpt, $report, $skip);
                } catch (ModboardException $e) {
                    $report['warn'][] = $e->getMessage();
                }
            }
            $first = $report['added'][0] ?? $key;
            $extra = count($report['added']) - 1;
            $msg = $extra > 0
                ? __('modboard::strings.history.add_with_deps', ['title' => $first, 'count' => $extra])
                : __('modboard::strings.history.add', ['title' => $first]);
            $this->commit($list, (string) $msg, $userId);

            return $report;
        });
    }

    /** @return array{removed: list<string>} */
    public function remove(ServerSettings $server, string $key, ?int $userId = null): array
    {
        return $this->locked($server, function () use ($server, $key, $userId) {
            $list = ModList::load($server);
            $m = $list->find($key);
            $list->remove($key);
            $gone = $list->dropOrphans();
            $msg = $gone
                ? __('modboard::strings.history.remove_with_libs', ['title' => $m->title, 'count' => count($gone)])
                : __('modboard::strings.history.remove', ['title' => $m->title]);
            $this->commit($list, (string) $msg, $userId);

            return ['removed' => [$m->title, ...$gone]];
        });
    }

    /**
     * Change a mod to another version (and pin it unless told otherwise). Dependencies follow.
     *
     * @return array{added: list<string>, warn: list<string>, nofile: list<string>, removed: list<string>}
     */
    public function setVersion(ServerSettings $server, string $key, string $versionId, bool $pinned = true, ?int $userId = null): array
    {
        return $this->locked($server, function () use ($server, $key, $versionId, $pinned, $userId) {
            $list = ModList::load($server);
            $m = $list->find($key);
            if ($m->src === 'local') {
                throw new ModboardException('local_version');
            }
            $old = $m->version;
            $wasDep = (bool) $m->is_dep;
            $report = self::emptyReport();
            $seen = [];
            $this->install($list, $m->src, $m->remote_id, $versionId, $wasDep, $pinned, $seen, $report);
            $new = $list->find($key);
            $new->is_dep = $wasDep;
            array_shift($report['added']); // the mod itself
            $report['removed'] = $list->dropOrphans();
            if ($report['added'] || $report['removed'] || $report['nofile']) {
                $notes = $new->notes ?? [];
                $notes['dep'] = [
                    'added' => $report['added'], 'removed' => $report['removed'], 'nofile' => $report['nofile'],
                    'from' => $old, 'to' => $new->version, 'at' => now()->toIso8601String(),
                ];
                $new->notes = $notes;
            }
            $msg = __($pinned ? 'modboard::strings.history.version_pinned' : 'modboard::strings.history.version',
                ['title' => $m->title, 'from' => $old, 'to' => $new->version]);
            $this->commit($list, (string) $msg, $userId);

            return $report;
        });
    }

    /** Move one mod to its newest fitting file (not pinned afterwards). */
    public function update(ServerSettings $server, string $key, ?int $userId = null): array
    {
        $list = ModList::load($server);
        $m = $list->find($key);
        if ($m->src === 'local') {
            throw new ModboardException('local_version');
        }
        $v = $this->providers->best($m->src, $m->remote_id, $list->loader(), $list->mc(), self::current($m));
        if ($v === null) {
            throw new ModboardException('already_newest', ['title' => $m->title, 'type' => $m->type ?: 'release',
                'loader' => $list->loader(), 'mc' => $list->mc()]);
        }

        return $this->setVersion($server, $key, $v->versionId, false, $userId);
    }

    /**
     * Which mods have a newer fitting file. Pinned mods are listed too (with pinned = true).
     *
     * @return array<string, array{versionId: string, version: string, type: string, pinned: bool}>
     */
    public function checkUpdates(ServerSettings $server): array
    {
        $list = ModList::load($server);
        $mods = array_filter($list->mods, fn (Mod $m) => in_array($m->src, ['mr', 'cf'], true));
        $mr = array_filter($mods, fn (Mod $m) => $m->src === 'mr');
        /** @var ModrinthProvider $modrinth */
        $modrinth = $this->providers->get('mr');
        $latest = $mr ? $modrinth->latestBySha1(array_values(array_map(fn (Mod $m) => $m->sha1, $mr)), $list->loader(), $list->mc()) : [];
        // One bulk request finds Modrinth mods with anything newer; only those get a closer look.
        $todo = array_filter($mr, fn (Mod $m) => isset($latest[$m->sha1]) && $latest[$m->sha1]->versionId !== $m->version_id);
        $todo += array_filter($mods, fn (Mod $m) => $m->src === 'cf');
        $found = [];
        foreach ($todo as $m) {
            try {
                $v = $this->providers->best($m->src, $m->remote_id, $list->loader(), $list->mc(), self::current($m));
            } catch (ModboardException) {
                continue;
            }
            if ($v !== null) {
                $found[$m->key] = ['versionId' => $v->versionId, 'version' => $v->version, 'type' => $v->type, 'pinned' => (bool) $m->pinned];
            }
        }

        return $found;
    }

    /**
     * Update every mod that has an update, except pinned ones.
     *
     * @param  ?array<string, array{versionId: string}>  $updates  from checkUpdates(); looked up when null
     * @return array{updated: list<string>, notes: list<string>, failed: list<string>}
     */
    public function updateAll(ServerSettings $server, ?array $updates = null, ?int $userId = null): array
    {
        $updates ??= $this->checkUpdates($server);
        $out = ['updated' => [], 'notes' => [], 'failed' => []];
        foreach ($updates as $key => $u) {
            $m = Mod::query()->where('server_id', $server->server_id)->where('key', $key)->first();
            if ($m === null || $m->pinned) {
                continue;
            }
            try {
                $r = $this->setVersion($server, $key, (string) $u['versionId'], false, $userId);
            } catch (ModboardException $e) {
                $out['failed'][] = $m->title.': '.$e->getMessage();

                continue;
            }
            $out['updated'][] = $m->title;
            if ($r['added'] || $r['removed'] || $r['nofile']) {
                $out['notes'][] = $m->title.': '.self::depChangeText($r);
            }
        }

        return $out;
    }

    public function setPinned(ServerSettings $server, string $key, bool $pinned, ?int $userId = null): void
    {
        $this->edit($server, $key, $userId, function (Mod $m) use ($pinned) {
            $m->pinned = $pinned;

            return __($pinned ? 'modboard::strings.history.pin' : 'modboard::strings.history.unpin',
                ['title' => $m->title, 'version' => $m->version]);
        });
    }

    public function setDisabled(ServerSettings $server, string $key, bool $disabled, ?int $userId = null): void
    {
        $this->edit($server, $key, $userId, function (Mod $m) use ($disabled) {
            $m->disabled = $disabled;

            return __($disabled ? 'modboard::strings.history.disable' : 'modboard::strings.history.enable', ['title' => $m->title]);
        });
    }

    /** Your own side choice; null or "" means automatic. */
    public function setSide(ServerSettings $server, string $key, ?string $side, ?int $userId = null): void
    {
        $side = $side === '' ? null : $side;
        if ($side !== null && ! in_array($side, SideResolver::SIDES, true)) {
            throw new ModboardException('bad_side');
        }
        $this->edit($server, $key, $userId, function (Mod $m) use ($side) {
            $m->side_override = $side;

            return __('modboard::strings.history.side', ['title' => $m->title, 'side' => $side ?? __('modboard::strings.side_auto')]);
        });
    }

    /** The user's own note on a mod (plain text, no HTML, at most 1000 characters). */
    public function setNote(ServerSettings $server, string $key, ?string $text, ?int $userId = null): void
    {
        $text = self::cleanNote($text);
        $this->edit($server, $key, $userId, function (Mod $m) use ($text) {
            $notes = $m->notes ?? [];
            if ($text === '') {
                unset($notes['text']);
            } else {
                $notes['text'] = $text;
            }
            $m->notes = $notes ?: null;

            return __('modboard::strings.history.note', ['title' => $m->title]);
        });
    }

    /** An own jar's public download link (players' packwiz fetches it from there). Empty clears it. */
    public function setFileUrl(ServerSettings $server, string $key, string $url, ?int $userId = null): void
    {
        $this->edit($server, $key, $userId, function (Mod $m) use ($url) {
            if ($m->src !== 'local') {
                throw new ModboardException('not_own_jar');
            }
            $m->file_url = $url !== '' ? $url : null;

            return __('modboard::strings.history.link', ['title' => $m->title]);
        });
    }

    public static function cleanNote(?string $text): string
    {
        $text = strip_tags((string) $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        return mb_substr(trim($text), 0, 1000);
    }

    /**
     * Put a mod (and its missing required dependencies, except those in $skip) into the list.
     * Returns the key it ended up under (a dependency may already be there from the other site).
     *
     * @param  array<string, true>  $seen
     * @param  array{added: list<string>, warn: list<string>, nofile: list<string>}  $report
     * @param  list<string>  $skip
     * @param  bool  $mustFit  refuse a given version id that is not for this loader and Minecraft version (CSV import)
     */
    public function install(ModList $list, string $src, string $pid, ?string $versionId, bool $isDep, bool $pinned,
        array &$seen, array &$report, array $skip = [], bool $mustFit = false): string
    {
        $key = $src.':'.$pid;
        if (isset($seen[$key])) {
            return $key;
        }
        $seen[$key] = true;
        $p = $this->providers->get($src);
        $meta = $p->project($pid);
        if ($meta === null) {
            throw new ModboardException('mod_not_found', ['key' => $key]);
        }
        $v = $versionId !== null && $versionId !== ''
            ? $p->version($pid, $versionId)
            : VersionSelector::best($p->versions($pid, $list->loader(), $list->mc()));
        if ($v !== null && $v->projectId !== $meta->id) {
            // A version id that belongs to another project: never trust the pairing.
            throw new ModboardException('version_not_found');
        }
        if ($v !== null && $mustFit && $versionId !== null && $versionId !== '' && ! self::fits($v, $list->loader(), $list->mc())) {
            throw new ModboardException('version_wrong_target', ['version' => $v->version, 'loader' => $list->loader(), 'mc' => $list->mc()]);
        }
        if ($v === null) {
            $params = ['loader' => $list->loader(), 'mc' => $list->mc(), 'title' => $meta->title];
            if ($isDep) {
                $report['warn'][] = (string) __('modboard::strings.errors.no_file_dep', $params);
                $report['nofile'][] = $meta->title;

                return $key;
            }
            throw new ModboardException('no_file', $params);
        }
        $this->planner->resolveDepIds($v);
        $key = $v->key();
        $dup = $this->planner->findDup($list, $key, $v, $meta);
        if ($dup !== null) {
            if ($isDep) {
                return $dup->key; // already there from the other site: counts as installed
            }
            throw new ModboardException('already_in_list', ['title' => $meta->title, 'other' => $dup->title,
                'where' => __('modboard::strings.source.'.$dup->src)]);
        }
        $m = $this->fromVersion($list, $v, $meta, $list->get($key), $isDep, $pinned);
        $list->put($m);
        $report['added'][] = $meta->title;
        foreach ($v->deps as $d) {
            $dk = $d['src'].':'.($d['id'] ?? '');
            if ($d['kind'] !== 'required' || ! $d['id'] || $list->has($dk) || in_array($dk, $skip, true)) {
                continue;
            }
            $got = $this->install($list, $d['src'], $d['id'], $d['versionId'], true, false, $seen, $report, $skip);
            if ($got !== $dk) { // satisfied by the same mod from the other site
                $m->deps = array_values(array_map(fn ($x) => $x === $dk ? $got : $x, $m->deps ?? []));
            }
        }

        return $key;
    }

    /** Fill a mod row from a mod site file; keeps what belongs to the user from the previous row. */
    private function fromVersion(ModList $list, VersionInfo $v, ProjectInfo $meta, ?Mod $prev, bool $isDep, bool $pinned): Mod
    {
        if (! $v->sha1) {
            throw new ModboardException('no_sha1', ['title' => $meta->title]);
        }
        ServerFiles::name($v->filename); // the name Apply will write to mods/: refuse a bad one now, not at Apply
        $key = $v->key();
        $keepJar = $prev !== null && $prev->sha1 === $v->sha1 ? $prev->side_jar : null;
        $m = $prev ?? new Mod(['key' => $key]);
        $m->fill([
            'src' => $v->src,
            'remote_id' => $v->projectId,
            'slug' => $prev?->slug ?: Slug::unique($meta->slug ?: $meta->title, $list->slugs($key)),
            'title' => $meta->title,
            'icon' => $meta->icon,
            'url' => $meta->url,
            'version_id' => $v->versionId,
            'version' => $v->version,
            'filename' => $v->filename,
            'file_url' => $v->fileUrl,
            'sha1' => strtolower($v->sha1),
            'size' => $v->size,
            'type' => $v->type ?: 'release',
            'released_at' => $v->date,
            'manual' => $v->manual,
            'deps' => array_values(array_map(fn ($d) => $d['src'].':'.$d['id'],
                array_filter($v->deps, fn ($d) => $d['kind'] === 'required' && $d['id']))),
            'opt_deps' => array_values(array_map(fn ($d) => $d['src'].':'.$d['id'],
                array_filter($v->deps, fn ($d) => $d['kind'] === 'optional' && $d['id']))),
            'is_dep' => $prev !== null ? ($prev->is_dep && $isDep) : $isDep,
            'pinned' => $pinned,
            'disabled' => $prev !== null && $prev->disabled,
            'side_provider' => $v->sideHint ?? $meta->sideHint,
            'side_jar' => $keepJar,
            'side_override' => $prev?->side_override,
        ]);
        // A file was found for this loader and version: the "no file" flag from a loader switch is out of date.
        if (isset(($m->notes ?? [])['nofile'])) {
            $notes = $m->notes;
            unset($notes['nofile']);
            $m->notes = $notes ?: null;
        }

        return $m;
    }

    /** Is this file for the server's loader and Minecraft version? Unknown metadata counts as a fit. */
    public static function fits(VersionInfo $v, string $loader, string $mc): bool
    {
        if ($v->src === 'mr') {
            $okMc = ! $v->gameVersions || in_array($mc, $v->gameVersions, true);
            $okLoader = ! $v->loaders || array_intersect(ModrinthProvider::loaders($loader), $v->loaders);

            return $okMc && (bool) $okLoader;
        }
        if (! $v->gameVersions) {
            return true;
        }
        $names = ['fabric' => ['Fabric'], 'quilt' => ['Quilt', 'Fabric'], 'forge' => ['Forge'], 'neoforge' => ['NeoForge']][$loader] ?? [];

        return in_array($mc, $v->gameVersions, true) && array_intersect($names, $v->gameVersions);
    }

    /** @return array{versionId: string, type: string, date: ?string} */
    private static function current(Mod $m): array
    {
        return ['versionId' => $m->version_id, 'type' => $m->type ?: 'release', 'date' => $m->released_at?->toIso8601String()];
    }

    public static function depChangeText(array $r): string
    {
        $parts = [];
        if ($r['added'] ?? []) {
            $parts[] = __('modboard::strings.dep_note.added', ['list' => implode(', ', $r['added'])]);
        }
        if ($r['nofile'] ?? []) {
            $parts[] = __('modboard::strings.dep_note.nofile', ['list' => implode(', ', $r['nofile'])]);
        }
        if ($r['removed'] ?? []) {
            $parts[] = __('modboard::strings.dep_note.removed', ['list' => implode(', ', $r['removed'])]);
        }

        return implode(' · ', $parts);
    }

    /** @return array{added: list<string>, warn: list<string>, nofile: list<string>} */
    public static function emptyReport(): array
    {
        return ['added' => [], 'warn' => [], 'nofile' => []];
    }

    /** Save the list and record a snapshot, in one transaction. */
    public function commit(ModList $list, string $message, ?int $userId): void
    {
        DB::transaction(function () use ($list, $message, $userId) {
            $list->save();
            $this->snapshots->record($list->serverId(), $message, $userId);
        });
    }

    /**
     * One list change at a time per server.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function locked(ServerSettings $server, callable $fn): mixed
    {
        return Cache::lock('modboard:list:'.$server->server_id, 120)->block(30, $fn);
    }

    /** @param callable(Mod): string $change returns the history message */
    private function edit(ServerSettings $server, string $key, ?int $userId, callable $change): void
    {
        $this->locked($server, function () use ($server, $key, $userId, $change) {
            $list = ModList::load($server);
            $msg = $change($list->find($key));
            $this->commit($list, (string) $msg, $userId);
        });
    }
}
