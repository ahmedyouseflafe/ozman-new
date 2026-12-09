<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A member who joined an auction, and what happened to their deposit. */
class AuctionParticipant extends Model
{
    public const HELD = 'held';
    public const RELEASED = 'released';
    public const DISPUTED = 'disputed';
    public const FORFEITED = 'forfeited';

    protected $fillable = ['auction_id', 'user_id', 'deposit', 'status'];

    protected $casts = ['deposit' => 'decimal:2'];

    public function auction()
    {
        return $this->belongsTo(Auction::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
