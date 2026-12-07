<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What is on the server: the last apply, the last scan of mods/, hand-added jars to remove or ignore.
 *
 * @property int $id
 * @property int $server_id
 * @property ?array $applied filename => {key, sha1, size, version, title}
 * @property ?array $scan list of {name, size, sha1}
 * @property ?\Illuminate\Support\Carbon $scanned_at
 * @property ?array $remove_on_apply
 * @property ?array $ignored
 * @property ?\Illuminate\Support\Carbon $applied_at
 * @property ?array $history
 */
class ServerState extends Model
{
    protected $table = 'mm_server_state';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'applied' => 'array',
            'scan' => 'array',
            'scanned_at' => 'datetime',
            'remove_on_apply' => 'array',
            'ignored' => 'array',
            'applied_at' => 'datetime',
            'history' => 'array',
        ];
    }

    /** @return BelongsTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo('App\\Models\\Server', 'server_id');
    }
}
