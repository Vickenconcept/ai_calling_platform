<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PhoneNumber extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
