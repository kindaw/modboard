<?php

namespace Kindaw\Modboard\Services\Providers;

/**
 * Picks which file to install.
 */
class VersionSelector
{
    private const TYPE_RANK = ['release' => 0, 'beta' => 1, 'alpha' => 2];

    /**
     * New mods ($current null): newest release, else newest of any kind.
     * Updates: newest file that is newer than $current and no less stable than it
     * (a beta may move to a newer beta or a release, a release only to releases).
     *
     * @param  list<VersionInfo>  $versions
     * @param  ?array{versionId: string, type?: ?string, date?: ?string}  $current
     */
    public static function best(array $versions, ?array $current = null): ?VersionInfo
    {
        $vs = self::sorted($versions);
        if ($current === null) {
            foreach ($vs as $v) {
                if ($v->type === 'release') {
                    return $v;
                }
            }

            return $vs[0] ?? null;
        }
        $allowed = self::TYPE_RANK[$current['type'] ?? 'release'] ?? 0;
        $curTime = VersionInfo::toTimestamp($current['date'] ?? null);
        foreach ($vs as $v) {
            if ($curTime > 0 && $v->timestamp() <= $curTime) {
                return null;
            }
            if ((self::TYPE_RANK[$v->type] ?? 2) <= $allowed) {
                return $v->versionId !== (string) $current['versionId'] ? $v : null;
            }
        }

        return null;
    }

    /**
     * The newest beta/alpha when it is newer than the default release.
     *
     * @param  list<VersionInfo>  $versions
     */
    public static function newerThan(array $versions, VersionInfo $default): ?VersionInfo
    {
        $top = self::sorted($versions)[0] ?? null;
        if ($top === null || $top->versionId === $default->versionId || $top->timestamp() <= $default->timestamp()) {
            return null;
        }

        return $top;
    }

    /**
     * Newest first; stable for equal dates.
     *
     * @param  list<VersionInfo>  $versions
     * @return list<VersionInfo>
     */
    public static function sorted(array $versions): array
    {
        $vs = array_values($versions);
        usort($vs, fn (VersionInfo $a, VersionInfo $b) => $b->timestamp() <=> $a->timestamp());

        return $vs;
    }
}
