<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'eo_id',
        'title',
        'slug',
        'category',
        'description',
        'lineup',
        'event_date',
        'start_time',
        'end_time',
        'open_gate',
        'venue_name',
        'venue_address',
        'banner_path',
        'poster',
        'status',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'lineup' => 'array',
            'event_date' => 'date',
        ];
    }

    public function getIsPastDueAttribute(): bool
    {
        if ($this->status === 'completed') {
            return true;
        }

        if (! $this->event_date) {
            return false;
        }

        $endTimeRaw = trim((string) ($this->end_time ?? '23:59'));
        preg_match('/(\d{1,2}[:.]\d{2})/', $endTimeRaw, $matches);
        $cleanTime = isset($matches[1]) ? str_replace('.', ':', $matches[1]) : '23:59';

        try {
            $endDateTime = Carbon::parse($this->event_date->format('Y-m-d') . ' ' . $cleanTime);
            return $endDateTime->lt(now());
        } catch (\Throwable $e) {
            return $this->event_date->endOfDay()->lt(now());
        }
    }

    public function getIsCancelledAttribute(): bool
    {
        return $this->status === 'cancelled';
    }

    public static function syncPastDueEvents(): void
    {
        static::where('status', 'published')
            ->whereDate('event_date', '<=', now()->toDateString())
            ->get()
            ->each(function (self $event) {
                if ($event->is_past_due) {
                    $event->update(['status' => 'completed']);
                }
            });
    }

    public function eo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'eo_id');
    }

    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class);
    }
}