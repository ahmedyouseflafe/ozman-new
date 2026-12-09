<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A member's money with Ozman: balance, of which `held` is on hold (auction deposits, withdrawals waiting). */
class Wallet extends Model
{
    protected $fillable = ['user_id', 'balance', 'held'];

    protected $casts = ['balance' => 'decimal:2', 'held' => 'decimal:2'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function available(): float
    {
        return round((float) $this->balance - (float) $this->held, 2);
    }
}
