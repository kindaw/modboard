<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\Providers\ProjectInfo;
use Kindaw\Modboard\Services\Providers\ProviderRegistry;
use Kindaw\Modboard\Services\Providers\VersionInfo;
use Kindaw\Modboard\Services\Providers\VersionSelector;
use Kindaw\Modboard\Support\Slug;

/**
 * What adding a mod would bring in, without changing anything: the versions to pick from and the
 * dependency tree (deps of deps, already there, no file, optional ones).
 */
class DependencyPlanner
{
    private const ALL_TTL = 300;

    public function __construct(private readonly ProviderRegistry $providers) {}

    /**
     * @return array{key: string, src: string, id: string, title: string, icon: string, url: string, desc: string,
     *     inList: bool, versions: list<array{versionId: string, version: string, type: string, date: string, size: ?int, gameVersions: list<string>, fits: bool}>,
     *     versionId: string, version: string, defaultVersionId: string, newer: ?array, filePage: string,
     *     required: list<array>, have: list<string>, nofile: list<array>, optional: list<array>}
     */
    public function plan(ServerSettings $server, string $src, string $id, ?string $versionId = null): array
    {
        $list = ModList::load($server);
        $p = $this->providers->get($src);
        $meta = $p->project($id) ?? throw new ModboardException('mod_not_found', ['key' => "$src:$id"]);
        $vs = $p->versions($id, $list->loader(), $list->mc());
        if (! $vs) {
            throw new ModboardException('no_file', ['loader' => $list->loader(), 'mc' => $list->mc(), 'title' => $meta->title]);
        }
        $default = VersionSelector::best($vs);
        $v = $default;
        if ($versionId !== null) {
            $v = null;
            foreach ($vs as $x) {
                if ($x->versionId === $versionId) {
                    $v = $x;
                    break;
                }
            }
            if ($v === null) {
                $v = $p->version($id, $versionId);
                if ($v === null || $v->projectId !== $meta->id) {
                    throw new ModboardException('version_not_found');
                }
                array_unshift($vs, $v);
            }
        }
        $this->resolveDepIds($v);
        $key = $v->key();
        $out = [
            'key' => $key, 'src' => $src, 'id' => $id, 'title' => $meta->title, 'icon' => $meta->icon,
            'url' => $meta->url, 'desc' => $meta->description, 'inList' => $list->has($key),
            'versions' => array_map(fn (VersionInfo $x) => self::entry($x, $list->loader(), $list->mc()), $vs),
            'versionId' => $v->versionId, 'version' => $v->version, 'defaultVersionId' => $default->versionId,
            'newer' => ($n = VersionSelector::newerThan($vs, $default)) ? ['versionId' => $n->versionId, 'version' => $n->version, 'type' => $n->type] : null,
            'filePage' => self::filePage($meta, $v),
            'required' => [], 'have' => [], 'nofile' => [], 'optional' => [],
        ];

        $seen = [$key => true];
        $queue = [];
        foreach ($v->deps as $d) {
            if ($d['kind'] === 'required' && $d['id']) {
                $queue[] = [$d, $meta->title];
            }
        }
        while ($queue) { // breadth first, like ModService::install
            [$d, $parent] = array_shift($queue);
            $dk = $d['src'].':'.$d['id'];
            if (isset($seen[$dk])) {
                continue;
            }
            $seen[$dk] = true;
            if ($list->has($dk)) {
                $out['have'][] = $list->get($dk)->title;

                continue;
            }
            [$dmeta, $dv] = $this->lookup($d, $list);
            $title = $dmeta?->title ?? $dk;
            if ($dmeta === null || $dv === null) {
                $out['nofile'][] = ['key' => $dk, 'title' => $title, 'via' => $parent];

                continue;
            }
            $this->resolveDepIds($dv);
            if ($dup = $this->findDup($list, $dv->key(), $dv, $dmeta)) {
                $out['have'][] = $dup->title;

                continue;
            }
            $out['required'][] = [
                'key' => $dk, 'src' => $d['src'], 'id' => $d['id'], 'title' => $title, 'icon' => $dmeta->icon,
                'url' => $dmeta->url, 'desc' => $dmeta->description, 'version' => $dv->version,
                'via' => $parent !== $meta->title ? $parent : null,
            ];
            foreach ($dv->deps as $x) {
                if ($x['kind'] === 'required' && $x['id']) {
                    $queue[] = [$x, $title];
                }
            }
        }

        foreach ($v->deps as $d) {
            $dk = $d['src'].':'.($d['id'] ?? '');
            if ($d['kind'] !== 'optional' || ! $d['id'] || isset($seen[$dk]) || $list->has($dk)) {
                continue;
            }
            $seen[$dk] = true;
            [$dmeta, $dv] = $this->lookup(['src' => $d['src'], 'id' => $d['id'], 'versionId' => null], $list);
            if ($dmeta !== null && $dv !== null && ! $this->findDup($list, $dv->key(), $dv, $dmeta)) {
                $out['optional'][] = [
                    'key' => $dk, 'src' => $d['src'], 'id' => $d['id'], 'title' => $dmeta->title, 'icon' => $dmeta->icon,
                    'url' => $dmeta->url, 'desc' => $dmeta->description, 'version' => $dv->version,
                ];
            }
        }

        return $out;
    }

    /**
     * Modrinth sometimes gives only a dependency's version id: look up its project.
     */
    public function resolveDepIds(VersionInfo $v): void
    {
        foreach ($v->deps as $i => $d) {
            if ($d['src'] === 'mr' && ! $d['id'] && $d['versionId']) {
                $dv = $this->providers->get('mr')->version(null, $d['versionId']);
                if ($dv !== null) {
                    $v->deps[$i]['id'] = $dv->projectId;
                }
            }
        }
    }

    /**
     * The mod already in the list that is this file or project under another key (other site, own jar).
     */
    public function findDup(ModList $list, string $key, VersionInfo $v, ProjectInfo $meta): ?Mod
    {
        foreach ($list->mods as $k => $o) {
            if ($k === $key) {
                continue;
            }
            if (($v->sha1 && $o->sha1 === $v->sha1) || $o->filename === $v->filename) {
                return $o;
            }
            if ($o->src === $v->src) {
                continue; // different projects on the same site
            }
            $norm = Slug::norm($meta->title);
            if (($norm !== '' && Slug::norm($o->title) === $norm) || $o->slug === Slug::slugify($meta->slug ?: $meta->title)) {
                return $o;
            }
        }

        return null;
    }

    /**
     * One row of the version picker. "fits" is false for a file that is not built for this server's
     * Minecraft version (or loader); gameVersions holds only Minecraft versions (CurseForge mixes in loader names).
     *
     * @return array{versionId: string, version: string, type: string, date: string, size: ?int, gameVersions: list<string>, fits: bool}
     */
    public static function entry(VersionInfo $x, string $loader, string $mc): array
    {
        return [
            'versionId' => $x->versionId, 'version' => $x->version, 'type' => $x->type,
            'date' => (string) $x->date, 'size' => $x->size,
            'gameVersions' => array_values(array_filter($x->gameVersions, fn ($g) => preg_match('/^\d/', $g) === 1)),
            'fits' => ModService::fits($x, $loader, $mc),
        ];
    }

    /**
     * Every file of the mod for the server's loader on any Minecraft version, newest first, for the
     * "show versions for other Minecraft versions" row. One provider request, cached briefly. Files the
     * server already gets in the normal list are left out.
     *
     * @return list<array{versionId: string, version: string, type: string, date: string, size: ?int, gameVersions: list<string>, fits: bool}>
     */
    public function otherVersions(ServerSettings $server, string $src, string $id): array
    {
        $list = ModList::load($server);
        $loader = $list->loader();
        $mc = $list->mc();
        $all = Cache::remember('modboard:allversions:'.$src.':'.$id.':'.$loader, self::ALL_TTL, function () use ($src, $id, $loader) {
            $vs = $this->providers->get($src)->versions($id, $loader, null);
            usort($vs, fn (VersionInfo $a, VersionInfo $b) => $b->timestamp() <=> $a->timestamp());

            return $vs;
        });
        $out = [];
        foreach ($all as $x) {
            $e = self::entry($x, $loader, $mc);
            if (! $e['fits']) {
                $out[] = $e;
            }
        }

        return $out;
    }

    public static function filePage(ProjectInfo $meta, VersionInfo $v): string
    {
        if ($meta->url === '') {
            return '';
        }

        return $meta->url.($v->src === 'mr' ? '/version/' : '/files/').rawurlencode($v->versionId);
    }

    /** @return array{0: ?ProjectInfo, 1: ?VersionInfo} */
    private function lookup(array $d, ModList $list): array
    {
        try {
            $p = $this->providers->get($d['src']);
            $dmeta = $p->project($d['id']);
            if ($dmeta === null) {
                return [null, null];
            }
            $dv = ! empty($d['versionId'])
                ? $p->version($d['id'], $d['versionId'])
                : VersionSelector::best($p->versions($d['id'], $list->loader(), $list->mc()));

            return [$dmeta, $dv];
        } catch (ModboardException) {
            return [null, null];
        }
    }
}
