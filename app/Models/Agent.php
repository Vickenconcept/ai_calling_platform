<?php

namespace App\Models;

use App\Calling\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agent extends Model
{
    use BelongsToTenant, HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['knowledge' => 'array', 'qualification_questions' => 'array', 'provider_refs' => 'array', 'published_at' => 'datetime'];
    }

    /** Fills the placeholders an opening line may use. */
    public function fillNames(string $text): string
    {
        return strtr($text, ['{{agent_name}}' => $this->name, '{{business_name}}' => $this->business_name]);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class);
    }
}
