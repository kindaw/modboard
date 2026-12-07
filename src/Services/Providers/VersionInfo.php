<?php

namespace Kindaw\Modboard\Services\Providers;

/**
 * One file of a project on Modrinth or CurseForge, in one shape for both sites.
 */
class VersionInfo
{
    /**
     * @param  list<array{src: string, id: ?string, versionId: ?string, kind: string}>  $deps  kind is required|optional
     * @param  ?array{side: string, conf: string, ev: string}  $sideHint
     * @param  list<string>  $gameVersions
     * @param  list<string>  $loaders
     */
    public function __construct(
        public string $src,
        public string $projectId,
        public string $versionId,
        public string $version,
        public string $filename,
        public ?string $fileUrl,
        public ?string $sha1,
        public ?int $size,
        public string $type = 'release',
        public ?string $date = null,
        public array $deps = [],
        public bool $manual = false,
        public ?array $sideHint = null,
        public ?int $fingerprint = null,
        public array $gameVersions = [],
        public array $loaders = [],
    ) {}

    public function key(): string
    {
        return $this->src.':'.$this->projectId;
    }

    /** Release date as a Unix timestamp (0 when unknown), for ordering. */
    public function timestamp(): int
    {
        return self::toTimestamp($this->date);
    }

    public static function toTimestamp(?string $date): int
    {
        if ($date === null || $date === '') {
            return 0;
        }
        $t = strtotime($date);

        return $t === false ? 0 : $t;
    }
}
