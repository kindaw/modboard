<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One mod in a server's list.
 *
 * @property int $id
 * @property int $server_id
 * @property string $key
 * @property string $src
 * @property string $remote_id
 * @property string $slug
 * @property string $title
 * @property ?string $icon
 * @property ?string $url
 * @property string $version_id
 * @property string $version
 * @property string $filename
 * @property ?string $file_url
 * @property string $sha1
 * @property ?int $size
 * @property string $type
 * @property ?\Illuminate\Support\Carbon $released_at
 * @property bool $manual
 * @property ?array $deps
 * @property ?array $opt_deps
 * @property bool $is_dep
 * @property bool $pinned
 * @property bool $disabled
 * @property ?array $side_provider
 * @property ?array $side_jar
 * @property ?string $side_override
 * @property ?array $notes {text?: string, dep?: array}
 */
class Mod extends Model
{
    protected $table = 'mm_mods';

    protected $guarded = ['id'];

    /** Columns kept in a snapshot (everything that describes the list, nothing internal). */
    public const SNAPSHOT_FIELDS = [
        'key', 'src', 'remote_id', 'slug', 'title', 'icon', 'url', 'version_id', 'version', 'filename',
        'file_url', 'sha1', 'size', 'type', 'released_at', 'manual', 'deps', 'opt_deps', 'is_dep', 'pinned',
        'disabled', 'side_provider', 'side_jar', 'side_override', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'size' => 'integer',
            'released_at' => 'datetime',
            'manual' => 'boolean',
            'deps' => 'array',
            'opt_deps' => 'array',
            'is_dep' => 'boolean',
            'pinned' => 'boolean',
            'disabled' => 'boolean',
            'side_provider' => 'array',
            'side_jar' => 'array',
            'notes' => 'array',
        ];
    }

    /** @return BelongsTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo('App\\Models\\Server', 'server_id');
    }

    /** The user's own note (free text), if any. */
    public function noteText(): string
    {
        return (string) (($this->notes ?? [])['text'] ?? '');
    }

    /** @return array<string, mixed> */
    public function toSnapshot(): array
    {
        $out = [];
        foreach (self::SNAPSHOT_FIELDS as $f) {
            $v = $this->getAttribute($f);
            $out[$f] = $v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v;
        }

        return $out;
    }
}
