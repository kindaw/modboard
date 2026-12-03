<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A jar in the local cache (storage/app/modboard/cache/<sha1>.jar).
 *
 * @property string $sha1
 * @property int $size
 * @property string $path
 * @property ?string $source_url
 * @property ?\Illuminate\Support\Carbon $last_used_at
 */
class Jar extends Model
{
    protected $table = 'mm_jars';

    protected $primaryKey = 'sha1';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }
}
