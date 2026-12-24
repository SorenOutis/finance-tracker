<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    use Auditable;

    protected $fillable = [
        'key',
        'value',
        'group',
        'updated_by',
    ];
}
