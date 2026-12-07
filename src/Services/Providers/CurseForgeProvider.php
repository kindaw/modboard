<?php

namespace Kindaw\Modboard\Services\Providers;

use Illuminate\Http\Client\PendingRequest;
use Kindaw\Modboard\Services\PluginSettings;

/**
 * CurseForge API v1. Needs the panel-wide API key from the plugin settings.
 */
class CurseForgeProvider extends HttpProvider
{
    public const LOADER_TYPES = ['forge' => 1, 'fabric' => 4, 'quilt' => 5, 'neoforge' => 6];

    private const RELEASE_TYPES = [1 => 'release', 2 => 'beta', 3 => 'alpha'];

    private const PAGE_SIZE = 50;

    private const MAX_INDEX = 500;

    public function __construct(private readonly PluginSettings $settings) {}

    public function id(): string
    {
        return 'cf';
    }

    public function name(): string
    {
        return 'CurseForge';
    }

    public function available(): bool
    {
        return $this->settings->hasCurseForgeKey();
    }

    protected function baseUrl(): string
    {
        return (string) config('modboard.curseforge.base_url');
    }

    protected function request(): PendingRequest
    {
        $key = $this->settings->curseForgeKey();
        if ($key === null) {
            throw new ProviderException('curseforge_no_key');
        }

        return parent::request()->withHeaders(['x-api-key' => $key]);
    }

    public function versions(string $projectId, string $loader, ?string $mc): array
    {
        $type = self::LOADER_TYPES[$loader] ?? null;
        if ($type === null) {
            return [];
        }
        $out = [];
        for ($index = 0; $index < self::MAX_INDEX; $index += self::PAGE_SIZE) {
            $query = ['modLoaderType' => $type, 'pageSize' => self::PAGE_SIZE, 'index' => $index];
            if ($mc !== null) { // null = every Minecraft version
                $query['gameVersion'] = $mc;
            }
            $r = $this->get('mods/'.self::seg($projectId).'/files', $query);
            $data = is_array($r['data'] ?? null) ? $r['data'] : [];
            foreach ($data as $f) {
                if (is_array($f)) {
                    $out[] = self::toVersion($f);
                }
            }
            if (count($data) < self::PAGE_SIZE) {
                break;
            }
        }
        usort($out, fn (VersionInfo $a, VersionInfo $b) => $b->timestamp() <=> $a->timestamp());

        return $out;
    }

    public function version(?string $projectId, string $versionId): ?VersionInfo
    {
        if ($projectId === null || $projectId === '') {
            return null;
        }
        $r = $this->get('mods/'.self::seg($projectId).'/files/'.self::seg($versionId));

        return is_array($r['data'] ?? null) ? self::toVersion($r['data']) : null;
    }

    public function project(string $projectId): ?ProjectInfo
    {
        $r = $this->get('mods/'.self::seg($projectId));

        return is_array($r['data'] ?? null) ? self::toProject($r['data']) : null;
    }

    public function projects(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids || ! $this->available()) {
            return [];
        }
        $out = [];
        $r = $this->post('mods', ['modIds' => $ids]) ?? [];
        foreach ($r['data'] ?? [] as $m) {
            if (is_array($m) && isset($m['id'])) {
                $out[(string) $m['id']] = self::toProject($m);
            }
        }

        return $out;
    }

    /**
     * Files CurseForge knows, by fingerprint (see CfFingerprint).
     *
     * @param  list<int>  $fingerprints
     * @return array<int, VersionInfo>
     */
    public function byFingerprint(array $fingerprints): array
    {
        if (! $fingerprints || ! $this->available()) {
            return [];
        }
        $gameId = (int) config('modboard.curseforge.game_id', 432);
        $r = $this->post('fingerprints/'.$gameId, ['fingerprints' => array_values(array_map('intval', $fingerprints))]) ?? [];
        $out = [];
        foreach ($r['data']['exactMatches'] ?? [] as $m) {
            $f = $m['file'] ?? null;
            if (is_array($f) && isset($f['fileFingerprint'])) {
                $out[(int) $f['fileFingerprint']] = self::toVersion($f);
            }
        }

        return $out;
    }

    /** Side from the file's "Client" / "Server" game version tags. */
    public static function sideHint(array $gameVersions): ?array
    {
        $c = in_array('Client', $gameVersions, true);
        $s = in_array('Server', $gameVersions, true);
        if (! $c && ! $s) {
            return null;
        }
        $side = $c && $s ? 'both' : ($c ? 'client' : 'server');
        $tags = implode(' + ', array_keys(array_filter(['Client' => $c, 'Server' => $s])));

        return ['side' => $side, 'conf' => 'medium', 'ev' => (string) __('modboard::strings.side_ev.curseforge', ['tags' => $tags])];
    }

    public static function toVersion(array $f): VersionInfo
    {
        $deps = [];
        foreach ($f['dependencies'] ?? [] as $d) {
            $rel = $d['relationType'] ?? null;
            if (($rel === 2 || $rel === 3) && isset($d['modId'])) {
                $deps[] = ['src' => 'cf', 'id' => (string) $d['modId'], 'versionId' => null,
                    'kind' => $rel === 3 ? 'required' : 'optional'];
            }
        }
        $sha1 = null;
        foreach ($f['hashes'] ?? [] as $h) {
            if (($h['algo'] ?? null) === 1) {
                $sha1 = (string) $h['value'];
                break;
            }
        }
        $gv = array_values(array_filter($f['gameVersions'] ?? [], 'is_string'));

        return new VersionInfo(
            src: 'cf',
            projectId: (string) $f['modId'],
            versionId: (string) $f['id'],
            version: (string) (($f['displayName'] ?? '') !== '' ? $f['displayName'] : $f['fileName']),
            filename: (string) $f['fileName'],
            fileUrl: ($f['downloadUrl'] ?? null) ?: null,
            sha1: $sha1,
            size: isset($f['fileLength']) ? (int) $f['fileLength'] : null,
            type: self::RELEASE_TYPES[$f['releaseType'] ?? 1] ?? 'release',
            date: $f['fileDate'] ?? null,
            deps: $deps,
            manual: empty($f['downloadUrl']),
            sideHint: self::sideHint($gv),
            fingerprint: isset($f['fileFingerprint']) ? (int) $f['fileFingerprint'] : null,
            gameVersions: $gv,
        );
    }

    public static function toProject(array $m): ProjectInfo
    {
        return new ProjectInfo(
            src: 'cf',
            id: (string) $m['id'],
            title: (string) ($m['name'] ?? $m['id']),
            slug: (string) ($m['slug'] ?? $m['id']),
            icon: (string) ($m['logo']['thumbnailUrl'] ?? ''),
            url: (string) ($m['links']['websiteUrl'] ?? ''),
            description: (string) ($m['summary'] ?? ''),
            sideHint: null,
            manual: ($m['allowModDistribution'] ?? null) === false,
        );
    }
}
