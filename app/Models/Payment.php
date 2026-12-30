<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One attempt to pay for a plan or for extra credit through a payment gateway. */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'charge_minor' => 'integer', 'paid_at' => 'datetime'];
    }
}
