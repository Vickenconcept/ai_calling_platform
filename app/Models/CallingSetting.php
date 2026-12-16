<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallingSetting extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['appointment_reminders_enabled' => 'boolean', 'weekly_report_enabled' => 'boolean', 'urgent_alerts_enabled' => 'boolean', 'analysis_enabled' => 'boolean', 'kill_switch' => 'boolean', 'recording_enabled' => 'boolean', 'allowed_countries' => 'array', 'blocked_countries' => 'array', 'test_number_confirmed_at' => 'datetime'];
    }

    public static function forTeam(int $teamId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(['team_id' => $teamId]);
    }
}
