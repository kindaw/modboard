<?php

namespace Kindaw\Modboard\Services\Providers;

/**
 * A project (mod) page on Modrinth or CurseForge.
 */
class ProjectInfo
{
    /** @param ?array{side: string, conf: string, ev: string} $sideHint */
    public function __construct(
        public string $src,
        public string $id,
        public string $title,
        public string $slug,
        public string $icon = '',
        public string $url = '',
        public string $description = '',
        public ?array $sideHint = null,
        public bool $manual = false,
    ) {}

    public function key(): string
    {
        return $this->src.':'.$this->id;
    }
}
