<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PhoneNumber extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['shared' => 'boolean', 'answering_paused' => 'boolean', 'rent_paid_until' => 'datetime', 'rent_overdue_since' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
