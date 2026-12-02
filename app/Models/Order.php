<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    use SoftDeletes;

    public const MAX_TICKETS_PER_ORDER = 5;
    public const PAYMENT_TIMEOUT_MINUTES = 15;

    protected $fillable = [
        'order_code',
        'user_id',
        'event_id',
        'buyer_name',
        'buyer_email',
        'buyer_phone',
        'total_amount',
        'platform_fee',
        'payment_method',
        'payment_status',
        'snap_token',
        'items_snapshot',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'items_snapshot' => 'array',
        ];
    }

    public function getExpiresAtAttribute(): Carbon
    {
        return ($this->created_at ?? now())->copy()->addMinutes(self::PAYMENT_TIMEOUT_MINUTES);
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->payment_status === 'expired'
            || ($this->payment_status === 'pending' && now()->gte($this->expires_at));
    }

    public function releaseQuotaAndMark(string $targetStatus = 'expired'): bool
    {
        return DB::transaction(function () use ($targetStatus) {
            $locked = self::where('id', $this->id)->lockForUpdate()->first();
            if (! $locked || $locked->payment_status !== 'pending') {
                return false;
            }

            $items = is_array($locked->items_snapshot) ? $locked->items_snapshot : [];
            if (! empty($items)) {
                foreach ($items as $item) {
                    $catId = $item['category_id'] ?? null;
                    $qty = (int) ($item['qty'] ?? 0);
                    if ($catId && $qty > 0) {
                        $cat = TicketCategory::where('id', $catId)->lockForUpdate()->first();
                        if ($cat) {
                            $cat->update(['sold' => max(0, (int) $cat->sold - $qty)]);
                        }
                    }
                }
            } else {
                $fallbackCat = TicketCategory::where('event_id', $locked->event_id)->lockForUpdate()->first();
                if ($fallbackCat && $fallbackCat->sold > 0) {
                    $fallbackCat->update(['sold' => max(0, (int) $fallbackCat->sold - 1)]);
                }
            }

            $locked->update(['payment_status' => $targetStatus]);
            $this->payment_status = $targetStatus;

            return true;
        });
    }

    public static function expireStaleOrders(?int $userId = null): int
    {
        $cutoff = now()->subMinutes(self::PAYMENT_TIMEOUT_MINUTES);
        $query = self::where('payment_status', 'pending')
            ->where('created_at', '<=', $cutoff);

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $expiredCount = 0;
        foreach ($query->get() as $order) {
            if ($order->releaseQuotaAndMark('expired')) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
