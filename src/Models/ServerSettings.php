<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-server Modboard settings: admin override, loader and Minecraft version, pack token.
 *
 * @property int $id
 * @property int $server_id
 * @property ?bool $enabled
 * @property ?string $loader
 * @property ?string $mc
 * @property ?string $loader_version
 * @property ?string $pack_token
 * @property ?string $github_repo
 * @property ?string $github_branch
 * @property ?string $github_token
 * @property ?\Illuminate\Support\Carbon $github_pushed_at
 * @property ?string $github_pushed_sha
 * @property ?array<string, array{0: string, 1: string}> $github_manifest  key => [title, hash] of the last push
 */
class ServerSettings extends Model
{
    public const LOADERS = ['fabric', 'quilt', 'forge', 'neoforge'];

    protected $table = 'mm_server_settings';

    protected $guarded = ['id'];

    protected $hidden = ['pack_token', 'github_token'];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'enabled' => 'boolean',
            'github_token' => 'encrypted',
            'github_pushed_at' => 'datetime',
            'github_manifest' => 'array',
        ];
    }

    /** @return BelongsTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo('App\\Models\\Server', 'server_id');
    }
}
