<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Services\Providers\CurseForgeProvider;
use Kindaw\Modboard\Services\Providers\ModrinthProvider;
use Kindaw\Modboard\Services\Providers\ProjectInfo;
use Kindaw\Modboard\Services\Providers\VersionInfo;

/**
 * Finds out what a jar is: Modrinth by sha1, then CurseForge by fingerprint, else an own ("local") jar.
 */
class Identifier
{
    public function __construct(
        private readonly ModrinthProvider $modrinth,
        private readonly CurseForgeProvider $curseforge,
        private readonly JarInspector $inspector,
    ) {}

    /**
     * @param  list<array{name: string, sha1: string, path: string}>  $files  jars on local disk
     * @return array<string, array{kind: string, version?: VersionInfo, meta?: ProjectInfo, info: array}> by sha1
     */
    public function identify(array $files, string $loader): array
    {
        $out = [];
        $mr = $this->modrinth->bySha1(array_values(array_unique(array_column($files, 'sha1'))));

        $fps = []; // fingerprint => sha1
        foreach ($files as $f) {
            if (! isset($mr[$f['sha1']])) {
                $fps[CfFingerprint::ofFile($f['path'])] = $f['sha1'];
            }
        }
        $cf = $fps ? $this->curseforge->byFingerprint(array_keys($fps)) : [];
        $byShaCf = [];
        foreach ($fps as $fp => $sha1) {
            if (isset($cf[$fp])) {
                $byShaCf[$sha1] = $cf[$fp];
            }
        }

        $metas = $this->modrinth->projects(array_values(array_unique(array_map(fn (VersionInfo $v) => $v->projectId, $mr))));

        foreach ($files as $f) {
            $sha1 = $f['sha1'];
            try {
                $info = $this->inspector->inspect($f['path'], $loader);
            } catch (\Kindaw\Modboard\Exceptions\ModboardException) {
                $info = ['loader' => null, 'loaders' => [], 'side' => null, 'modId' => null, 'name' => null, 'version' => null];
            }
            $v = $mr[$sha1] ?? null;
            if ($v !== null && isset($metas[$v->projectId])) {
                $out[$sha1] = ['kind' => 'mr', 'version' => $v, 'meta' => $metas[$v->projectId], 'info' => $info];

                continue;
            }
            $cv = $byShaCf[$sha1] ?? null;
            // A fingerprint can collide; only trust it when the sha1 matches too.
            if ($cv !== null && $cv->sha1 !== null && strtolower($cv->sha1) === strtolower($sha1)) {
                $meta = $this->curseforge->project($cv->projectId);
                if ($meta !== null) {
                    $out[$sha1] = ['kind' => 'cf', 'version' => $cv, 'meta' => $meta, 'info' => $info];

                    continue;
                }
            }
            $out[$sha1] = ['kind' => 'local', 'info' => $info];
        }

        return $out;
    }
}
