<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One change to a wallet's balance (never edited, only added). */
class WalletEntry extends Model
{
    protected $fillable = ['user_id', 'amount', 'balance_after', 'kind', 'description', 'reference_type', 'reference_id', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];

    public function kindLabel(): string
    {
        return [
            'topup' => __('شحن رصيد'), 'withdrawal' => __('سحب رصيد'), 'deposit_forfeited' => __('تأمين مزاد راح للبائع'),
            'deposit_received' => __('تأمين مزاد وصلك'), 'adjust' => __('تعديل من الإدارة'),
        ][$this->kind] ?? $this->kind;
    }
}
