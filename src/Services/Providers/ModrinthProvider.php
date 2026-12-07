<?php

namespace Kindaw\Modboard\Services\Providers;

/**
 * Modrinth API v2. No key needed.
 */
class ModrinthProvider extends HttpProvider
{
    public function id(): string
    {
        return 'mr';
    }

    public function name(): string
    {
        return 'Modrinth';
    }

    public function available(): bool
    {
        return true;
    }

    protected function baseUrl(): string
    {
        return (string) config('modboard.modrinth.base_url');
    }

    /** Quilt runs Fabric mods too. @return list<string> */
    public static function loaders(string $loader): array
    {
        return $loader === 'quilt' ? ['quilt', 'fabric'] : [$loader];
    }

    public function versions(string $projectId, string $loader, ?string $mc): array
    {
        $query = ['loaders' => json_encode(self::loaders($loader))];
        if ($mc !== null) { // null = every Minecraft version
            $query['game_versions'] = json_encode([$mc]);
        }
        $vs = $this->get('project/'.self::seg($projectId).'/version', $query) ?? [];
        $out = [];
        foreach ($vs as $v) {
            if (is_array($v) && ! empty($v['files'])) {
                $out[] = self::toVersion($v);
            }
        }

        return $out;
    }

    public function version(?string $projectId, string $versionId): ?VersionInfo
    {
        $v = $this->get('version/'.self::seg($versionId));

        return $v && ! empty($v['files']) ? self::toVersion($v) : null;
    }

    public function project(string $projectId): ?ProjectInfo
    {
        $p = $this->get('project/'.self::seg($projectId));

        return $p ? self::toProject($p) : null;
    }

    public function projects(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        if (! $ids) {
            return [];
        }
        $out = [];
        foreach ($this->get('projects', ['ids' => json_encode($ids)]) ?? [] as $p) {
            if (is_array($p) && isset($p['id'])) {
                $out[(string) $p['id']] = self::toProject($p);
            }
        }

        return $out;
    }

    /**
     * Files Modrinth knows, by sha1.
     *
     * @param  list<string>  $hashes
     * @return array<string, VersionInfo>
     */
    public function bySha1(array $hashes): array
    {
        if (! $hashes) {
            return [];
        }
        $r = $this->post('version_files', ['hashes' => array_values($hashes), 'algorithm' => 'sha1']) ?? [];

        return $this->mapByHash($r);
    }

    /**
     * The newest compatible version for each sha1, in one request.
     *
     * @param  list<string>  $hashes
     * @return array<string, VersionInfo>
     */
    public function latestBySha1(array $hashes, string $loader, string $mc): array
    {
        if (! $hashes) {
            return [];
        }
        $r = $this->post('version_files/update', [
            'hashes' => array_values($hashes), 'algorithm' => 'sha1',
            'loaders' => self::loaders($loader), 'game_versions' => [$mc],
        ]) ?? [];

        return $this->mapByHash($r);
    }

    /** @return array<string, VersionInfo> */
    private function mapByHash(array $r): array
    {
        $out = [];
        foreach ($r as $hash => $v) {
            if (is_array($v) && ! empty($v['files'])) {
                $out[(string) $hash] = self::toVersion($v);
            }
        }

        return $out;
    }

    /** Side from the project's client_side / server_side. */
    public static function sideHint(array $p): ?array
    {
        $c = $p['client_side'] ?? null;
        if (! $c) {
            return null;
        }
        $s = $p['server_side'] ?? null;
        $side = 'both';
        if ($s === 'unsupported') {
            $side = 'client';
        } elseif ($c === 'unsupported') {
            $side = 'server';
        } elseif ($c === 'optional' && $s === 'required') {
            $side = 'server';
        }

        return ['side' => $side, 'conf' => 'medium',
            'ev' => (string) __('modboard::strings.side_ev.modrinth', ['client' => $c, 'server' => (string) $s])];
    }

    public static function toVersion(array $v): VersionInfo
    {
        $files = $v['files'];
        $f = null;
        foreach ($files as $file) {
            if (! empty($file['primary'])) {
                $f = $file;
                break;
            }
        }
        $f ??= $files[0];
        $deps = [];
        foreach ($v['dependencies'] ?? [] as $d) {
            $kind = $d['dependency_type'] ?? null;
            if ($kind === 'required' || $kind === 'optional') {
                $deps[] = [
                    'src' => 'mr',
                    'id' => isset($d['project_id']) ? (string) $d['project_id'] : null,
                    'versionId' => isset($d['version_id']) ? (string) $d['version_id'] : null,
                    'kind' => $kind,
                ];
            }
        }

        return new VersionInfo(
            src: 'mr',
            projectId: (string) $v['project_id'],
            versionId: (string) $v['id'],
            version: (string) ($v['version_number'] ?? $v['id']),
            filename: (string) $f['filename'],
            fileUrl: $f['url'] ?? null,
            sha1: $f['hashes']['sha1'] ?? null,
            size: isset($f['size']) ? (int) $f['size'] : null,
            type: (string) ($v['version_type'] ?? 'release'),
            date: $v['date_published'] ?? null,
            deps: $deps,
            manual: false,
            sideHint: null,
            gameVersions: array_values($v['game_versions'] ?? []),
            loaders: array_values($v['loaders'] ?? []),
        );
    }

    public static function toProject(array $p): ProjectInfo
    {
        $slug = (string) ($p['slug'] ?? $p['id']);

        return new ProjectInfo(
            src: 'mr',
            id: (string) $p['id'],
            title: (string) ($p['title'] ?? $slug),
            slug: $slug,
            icon: (string) ($p['icon_url'] ?? ''),
            url: rtrim((string) config('modboard.modrinth.site_url'), '/').'/mod/'.rawurlencode($slug),
            description: (string) ($p['description'] ?? ''),
            sideHint: self::sideHint($p),
        );
    }
}
