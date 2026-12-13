<?php

namespace Kindaw\Modboard\Services\Providers;

use Kindaw\Modboard\Exceptions\ModboardException;

/** Finds the provider for a source id ("mr" or "cf"). */
class ProviderRegistry
{
    public function __construct(
        public readonly ModrinthProvider $modrinth,
        public readonly CurseForgeProvider $curseforge,
    ) {}

    public function get(string $src): ProviderInterface
    {
        return match ($src) {
            'mr' => $this->modrinth,
            'cf' => $this->curseforge,
            default => throw new ModboardException('unknown_source', ['src' => $src]),
        };
    }

    /** Latest file to install (see VersionSelector::best) for this loader and Minecraft version. */
    public function best(string $src, string $projectId, string $loader, string $mc, ?array $current = null): ?VersionInfo
    {
        // Update checks must see a version released a minute ago, so no reused lookups here.
        return VersionSelector::best(HttpProvider::fresh(fn () => $this->get($src)->versions($projectId, $loader, $mc)), $current);
    }
}
