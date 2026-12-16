<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A day, and often a time, that someone agreed to on a call. */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BelongsToTenant, HasFactory;

    public const STATUSES = ['booked', 'done', 'cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'has_time' => 'boolean', 'is_test' => 'boolean', 'reminded_at' => 'datetime'];
    }
}
