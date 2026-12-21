<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Read and write through App\Support\Settings, which also knows the defaults. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'json'];
}
