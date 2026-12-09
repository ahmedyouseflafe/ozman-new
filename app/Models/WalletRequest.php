<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A top-up or a withdrawal waiting for the admin (or a payment provider) to confirm. */
class WalletRequest extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    protected $fillable = ['user_id', 'type', 'amount', 'method', 'reference', 'gateway_ref', 'details', 'status', 'handled_by', 'handled_at', 'admin_note'];

    protected $casts = ['amount' => 'decimal:2', 'handled_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return $this->type === 'topup' ? __('شحن') : __('سحب');
    }

    public function statusLabel(): string
    {
        return [self::PENDING => __('بانتظار التأكيد'), self::APPROVED => $this->type === 'topup' ? __('انضاف لرصيدك') : __('انبعتلك'),
            self::REJECTED => __('مرفوض'), self::CANCELLED => __('ملغي')][$this->status] ?? $this->status;
    }
}
