<?php

namespace Kindaw\Modboard\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A plugin-wide setting. The value is encrypted with the panel's APP_KEY.
 *
 * @property string $key
 * @property ?string $value
 */
class Setting extends Model
{
    protected $table = 'mm_settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }
}
