<?php

namespace Kindaw\Modboard\Services\Providers;

interface ProviderInterface
{
    /** Short source id used in mod keys: "mr" or "cf". */
    public function id(): string;

    /** False when the site can't be used (CurseForge without an API key). */
    public function available(): bool;

    /**
     * Every file of a project that fits this loader and Minecraft version, newest first. A null $mc means any Minecraft version.
     *
     * @return list<VersionInfo>
     *
     * @throws ProviderException
     */
    public function versions(string $projectId, string $loader, ?string $mc): array;

    /** @throws ProviderException */
    public function version(?string $projectId, string $versionId): ?VersionInfo;

    /** @throws ProviderException */
    public function project(string $projectId): ?ProjectInfo;

    /**
     * @param  list<string>  $ids
     * @return array<string, ProjectInfo> by project id
     *
     * @throws ProviderException
     */
    public function projects(array $ids): array;
}
