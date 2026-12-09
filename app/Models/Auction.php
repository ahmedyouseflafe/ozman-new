<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An auction on a free-market listing: a start price, the smallest raise allowed, and a deposit to join. */
class Auction extends Model
{
    public const LIVE = 'live';
    public const ENDED = 'ended';
    public const CANCELLED = 'cancelled';

    protected $fillable = ['market_listing_id', 'seller_id', 'start_price', 'min_increment', 'deposit', 'current_price', 'leader_id',
        'bids_count', 'ends_at', 'status', 'winner_id', 'final_price', 'market_order_id'];

    protected $casts = ['start_price' => 'decimal:2', 'min_increment' => 'decimal:2', 'deposit' => 'decimal:2', 'current_price' => 'decimal:2',
        'final_price' => 'decimal:2', 'bids_count' => 'integer', 'ends_at' => 'datetime'];

    public function listing()
    {
        return $this->belongsTo(MarketListing::class, 'market_listing_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function leader()
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function winner()
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    public function bids()
    {
        return $this->hasMany(AuctionBid::class)->latest('id');
    }

    public function participants()
    {
        return $this->hasMany(AuctionParticipant::class);
    }

    public function order()
    {
        return $this->belongsTo(MarketOrder::class, 'market_order_id');
    }

    /** Taking bids right now. */
    public function isOpen(): bool
    {
        return $this->status === self::LIVE && $this->ends_at->isFuture();
    }

    /** The smallest bid that would be accepted now. */
    public function nextMinimum(): float
    {
        return $this->current_price === null
            ? round((float) $this->start_price, 2)
            : round((float) $this->current_price + (float) $this->min_increment, 2);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === self::CANCELLED => __('المزاد ملغي'),
            $this->status === self::ENDED && $this->winner_id => __('انتهى المزاد وانباع'),
            $this->status === self::ENDED => __('انتهى المزاد بدون مزايدات'),
            ! $this->ends_at->isFuture() => __('المزاد عم يسكّر…'),
            default => __('المزاد شغّال'),
        };
    }

    public static function money(float|string|null $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.').' ₪';
    }
}
