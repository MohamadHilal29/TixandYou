<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TicketCategory extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'event_id',
        'name',
        'price',
        'quota',
        'sold',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function getAvailableQuotaAttribute(): int
    {
        return max(0, $this->quota - $this->sold);
    }

    public function getRemainingQuotaAttribute(): int
    {
        return max(0, $this->quota - $this->sold);
    }
}