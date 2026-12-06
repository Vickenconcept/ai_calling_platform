<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UsageEntry extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];
}
