<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProviderSetting extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'options' => 'array', 'enabled' => 'boolean', 'is_default' => 'boolean'];
    }
}
