<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FrontOrder extends Model
{
    protected $fillable = [
        'shop_id',
        'user_id',
        'restaurant_table_id',
        'restaurant_driver_id',
        'distributor_id',
        'distributor_marketer_id',
        'marketing_source',
        'marketer_commission_rate',
        'marketer_commission_amount',
        'reward_wheel_id',
        'order_number',
        'customer_name',
        'customer_phone',
        'customer_whatsapp',
        'customer_address',
        'customer_notes',
        'latitude',
        'longitude',
        'map_link',
        'items',
        'subtotal',
        'discount',
        'total',
        'order_channel',
        'order_type',
        'estimated_preparation_minutes',
        'preparation_started_at',
        'ready_at',
        'customer_push_token',
        'driver_assigned_at',
        'estimated_delivery_at',
        'picked_up_at',
        'delivered_at',
        'payment_method',
        'payment_status',
        'status',
        'reward_label',
        'reward_discount_value',
        'reward_discount_type',
        'reward_gift_image',
        'reward_color',
        'reward_won_at',
        'shop_coupon_id',
        'coupon_code',
        'coupon_discount',
        'delivery_fee',
        'delivery_zone',
    ];

    protected $casts = [
        'items' => 'array',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'marketer_commission_rate' => 'decimal:2',
        'marketer_commission_amount' => 'decimal:2',
        'reward_discount_value' => 'decimal:2',
        'reward_won_at' => 'datetime',
        'coupon_discount' => 'float',
        'delivery_fee' => 'float',
        'estimated_preparation_minutes' => 'integer',
        'preparation_started_at' => 'datetime',
        'ready_at' => 'datetime',
        'driver_assigned_at' => 'datetime',
        'estimated_delivery_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    protected $hidden = ['customer_push_token', 'checkout_token_hash', 'checkout_payload_hash'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyPointEntry::class);
    }

    public function restaurantTable(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class);
    }

    public function restaurantDriver(): BelongsTo
    {
        return $this->belongsTo(RestaurantDriver::class);
    }

    public function deliveryOffers(): HasMany
    {
        return $this->hasMany(RestaurantDeliveryOffer::class, 'front_order_id');
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    public function distributorMarketer(): BelongsTo
    {
        return $this->belongsTo(DistributorMarketer::class);
    }

    public function rewardWheel(): BelongsTo
    {
        return $this->belongsTo(RewardWheel::class);
    }

    /** When the kitchen expects the order ready, for the dashboard countdown. */
    public function preparationDueAt(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'preparing' || ! $this->estimated_preparation_minutes) {
            return null;
        }

        return ($this->preparation_started_at ?? $this->updated_at)?->copy()->addMinutes($this->estimated_preparation_minutes);
    }

    public function statusLabel(): string
    {
        return self::statusOptions()[$this->status] ?? self::statusOptions()['new'];
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            'delivered' => 'green',
            'not_delivered' => 'yellow',
            default => '',
        };
    }

    public static function statusOptions(): array
    {
        return [
            'new' => __('جديد'),
            'preparing' => __('قيد التحضير'),
            'ready' => __('جاهز'),
            'completed' => __('مكتمل'),
            'out_for_delivery' => __('خرج للتوصيل'),
            'cancelled' => __('ملغي'),
            'not_delivered' => __('لم يتم التسليم'),
            'delivered' => __('تم التسليم'),
        ];
    }

    public function channelLabel(): string
    {
        return match ($this->order_channel) {
            'instant_payment' => 'دفع فوري',
            'app' => 'طلب من التطبيق',
            default => 'طلب واتساب',
        };
    }
}
