<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\WeeklyReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WeeklyReport extends Model
{
    /** @use HasFactory<WeeklyReportFactory> */
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['week_start' => 'date:Y-m-d', 'data' => 'array'];
    }
}
