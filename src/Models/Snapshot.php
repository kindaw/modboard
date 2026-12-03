<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A copy of a server's mod list after a change. Rollback restores one.
 *
 * @property int $id
 * @property int $server_id
 * @property string $message
 * @property ?int $user_id
 * @property array $data list of Mod::toSnapshot() arrays
 * @property ?\Illuminate\Support\Carbon $created_at
 */
class Snapshot extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mm_snapshots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'user_id' => 'integer',
            'data' => 'array',
        ];
    }

    /** @return BelongsTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo('App\\Models\\Server', 'server_id');
    }
}
