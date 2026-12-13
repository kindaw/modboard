<?php

namespace Kindaw\Modboard\Filament\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\PluginSettings;
use Kindaw\Modboard\Services\Providers\CurseForgeProvider;
use Kindaw\Modboard\Services\Providers\ModrinthProvider;

/**
 * The search behind Browse. The core providers have no search (they only know projects and files),
 * so this thin wrapper calls the same two sites. Hosts come from config/modboard.php, the CurseForge
 * key from PluginSettings (it is sent to CurseForge only).
 *
 * The loader and Minecraft version are always the server's own, so every hit fits (that is the
 * compatibility badge). "Runs on" works on Modrinth only.
 */
class ModSearch
{
    public const SORTS = ['relevance', 'downloads', 'updated'];

    public const SIDES = ['any', 'server', 'both', 'client'];

    public const PER_PAGE = [20, 30, 50, 100];

    /** Modrinth category ids; the label is lang ui.browse.categories.<id>. */
    public const CATEGORIES = ['adventure', 'decoration', 'library', 'optimization', 'storage', 'technology', 'utility', 'worldgen'];

    private const MR_INDEX = ['relevance' => 'relevance', 'downloads' => 'downloads', 'updated' => 'updated'];

    private const CF_SORT = ['relevance' => 2, 'downloads' => 6, 'updated' => 3];

    private const CF_CLASS_MODS = 6;

    public function __construct(private readonly PluginSettings $settings) {}

    public function cfAvailable(): bool
    {
        return $this->settings->hasCurseForgeKey();
    }

    /**
     * @param  array{src?: string, q?: string, sort?: string, side?: string, category?: string, page?: int, per?: int}  $f
     * @return array{hits: list<array>, total: int, page: int, per: int, pages: int}
     *
     * @throws ModboardException
     */
    public function search(ServerSettings $server, array $f): array
    {
        $src = ($f['src'] ?? 'mr') === 'cf' ? 'cf' : 'mr';
        $q = mb_substr(trim((string) ($f['q'] ?? '')), 0, 100);
        $sort = in_array($f['sort'] ?? '', self::SORTS, true) ? $f['sort'] : 'relevance';
        $perIn = (int) ($f['per'] ?? 20);
        $per = in_array($perIn, self::PER_PAGE, true) ? $perIn : 20;
        if ($src === 'cf') {
            $per = min($per, 50); // CurseForge's largest page
        }
        $page = max(1, (int) ($f['page'] ?? 1));
        $side = in_array($f['side'] ?? '', self::SIDES, true) ? $f['side'] : 'any';
        $category = in_array($f['category'] ?? '', self::CATEGORIES, true) ? $f['category'] : '';

        $r = $src === 'cf'
            ? $this->curseforge($server, $q, $sort, $per, $page)
            : $this->modrinth($server, $q, $sort, $side, $category, $per, $page);

        return $r + ['page' => $page, 'per' => $per, 'pages' => max(1, (int) ceil($r['total'] / $per))];
    }

    /** @return array{hits: list<array>, total: int} */
    private function modrinth(ServerSettings $server, string $q, string $sort, string $side, string $category, int $per, int $page): array
    {
        $facets = [['project_type:mod'], ['versions:'.$server->mc]];
        $facets[] = array_map(fn ($l) => 'categories:'.$l, ModrinthProvider::loaders((string) $server->loader));
        $ok = ['required', 'optional'];
        if ($side === 'server') {
            $facets[] = array_map(fn ($v) => 'server_side:'.$v, $ok);
        } elseif ($side === 'both') {
            $facets[] = array_map(fn ($v) => 'client_side:'.$v, $ok);
            $facets[] = array_map(fn ($v) => 'server_side:'.$v, $ok);
        } elseif ($side === 'client') {
            $facets[] = ['server_side:unsupported'];
        }
        if ($category !== '') {
            $facets[] = ['categories:'.$category];
        }
        $json = $this->get($this->base('modrinth').'/search', Http::acceptJson(), [
            'query' => $q, 'facets' => json_encode($facets), 'index' => self::MR_INDEX[$sort],
            'offset' => ($page - 1) * $per, 'limit' => $per,
        ], 'Modrinth');
        $site = rtrim((string) config('modboard.modrinth.site_url'), '/');
        $hits = [];
        foreach ((array) ($json['hits'] ?? []) as $h) {
            if (! is_array($h) || empty($h['project_id'])) {
                continue;
            }
            $slug = (string) ($h['slug'] ?? $h['project_id']);
            $hint = ModrinthProvider::sideHint($h);
            $hits[] = [
                'key' => 'mr:'.$h['project_id'], 'src' => 'mr', 'id' => (string) $h['project_id'],
                'title' => (string) ($h['title'] ?? $slug), 'author' => (string) ($h['author'] ?? ''),
                'desc' => (string) ($h['description'] ?? ''), 'icon' => (string) ($h['icon_url'] ?? ''),
                'side' => $hint['side'] ?? null, 'downloads' => (int) ($h['downloads'] ?? 0), 'follows' => (int) ($h['follows'] ?? 0),
                'updated' => (string) ($h['date_modified'] ?? ''), 'url' => $site.'/mod/'.rawurlencode($slug),
                'categories' => array_values(array_map('strval', (array) ($h['display_categories'] ?? $h['categories'] ?? []))),
            ];
        }

        return ['hits' => $hits, 'total' => (int) ($json['total_hits'] ?? count($hits))];
    }

    /** @return array{hits: list<array>, total: int} */
    private function curseforge(ServerSettings $server, string $q, string $sort, int $per, int $page): array
    {
        $key = $this->settings->curseForgeKey();
        if ($key === null) {
            throw new ModboardException('curseforge_no_key');
        }
        $type = CurseForgeProvider::LOADER_TYPES[$server->loader] ?? null;
        $json = $this->get($this->base('curseforge').'/mods/search', Http::acceptJson()->withHeaders(['x-api-key' => $key]), array_filter([
            'gameId' => config('modboard.curseforge.game_id', 432), 'classId' => self::CF_CLASS_MODS,
            'gameVersion' => $server->mc, 'modLoaderType' => $type, 'searchFilter' => $q !== '' ? $q : null,
            'sortField' => self::CF_SORT[$sort], 'sortOrder' => 'desc', 'pageSize' => $per, 'index' => ($page - 1) * $per,
        ], fn ($v) => $v !== null), 'CurseForge');
        $hits = [];
        foreach ((array) ($json['data'] ?? []) as $m) {
            if (! is_array($m) || ! isset($m['id'])) {
                continue;
            }
            $hits[] = [
                'key' => 'cf:'.$m['id'], 'src' => 'cf', 'id' => (string) $m['id'],
                'title' => (string) ($m['name'] ?? $m['id']), 'author' => (string) ($m['authors'][0]['name'] ?? ''),
                'desc' => (string) ($m['summary'] ?? ''), 'icon' => (string) ($m['logo']['thumbnailUrl'] ?? ''),
                'side' => null, 'downloads' => (int) ($m['downloadCount'] ?? 0), 'follows' => (int) ($m['thumbsUpCount'] ?? 0),
                'updated' => (string) ($m['dateModified'] ?? ''), 'url' => (string) ($m['links']['websiteUrl'] ?? ''),
                'categories' => array_values(array_map(fn ($c) => (string) ($c['name'] ?? ''), (array) ($m['categories'] ?? []))),
            ];
        }

        return ['hits' => $hits, 'total' => (int) ($json['pagination']['totalCount'] ?? count($hits))];
    }

    private function base(string $site): string
    {
        return rtrim((string) config("modboard.$site.base_url"), '/');
    }

    /**
     * Modrinth's search takes 2-4 s from here, so a result is kept for 10 minutes: going back to Browse,
     * or to a page seen before, is instant. Errors are not kept (they throw before anything is stored).
     *
     * @return array<mixed>
     */
    private function get(string $url, PendingRequest $req, array $query, string $site): array
    {
        return Cache::remember('modboard:search:'.sha1($url.'?'.http_build_query($query)), 600,
            fn () => $this->fetch($url, $req, $query, $site));
    }

    /** @return array<mixed> */
    private function fetch(string $url, PendingRequest $req, array $query, string $site): array
    {
        try {
            $res = $req->withUserAgent((string) config('modboard.http.user_agent', 'Modboard'))
                ->timeout((int) config('modboard.http.timeout', 30))
                ->get($url, $query);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new ModboardException('provider_unreachable', ['site' => $site]);
        }
        if (! $res->successful()) {
            throw new ModboardException('provider_error', ['site' => $site, 'status' => $res->status()]);
        }
        $json = $res->json();

        return is_array($json) ? $json : [];
    }
}
