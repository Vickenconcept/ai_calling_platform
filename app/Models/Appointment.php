<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A day, and often a time, that someone agreed to on a call. */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BelongsToTenant, HasFactory;

    public const STATUSES = ['booked', 'done', 'missed', 'cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['length_minutes' => 'integer', 'starts_at' => 'datetime', 'has_time' => 'boolean', 'is_test' => 'boolean', 'reminded_at' => 'datetime', 'requested_starts_at' => 'datetime'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Call::class);
    }

    /** Who on the team booked it by hand; nobody when it came from a call. */
    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    /** When it is over. One with no time said lasts its whole day. */
    public function endsAt(): CarbonImmutable
    {
        $start = CarbonImmutable::parse($this->starts_at);

        return $this->has_time ? $start->addMinutes($this->length_minutes) : $start->addDay();
    }
}
