<?php

namespace App\Services;

use App\Models\{Auction, AuctionBid, AuctionParticipant, MarketListing, MarketOrder, PushDevice, User};
use App\Notifications\AuctionUpdate;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Auctions in "المتجر الحر", for the website and the app alike.
 *
 * The seller sets a start price, the smallest raise and how many days. To bid, a member joins: a deposit goes on
 * hold from their wallet (it's a guarantee, not a payment). Each bid must be at least the current price plus the
 * smallest raise; a bid in the last minutes moves the end. When the time is up the highest bidder wins and an order
 * opens with the seller; everyone else's deposit comes back at once. The winner's deposit comes back when the seller
 * marks the sale done. If the seller says the winner never paid, the deposit stays on hold and the admin decides.
 * Every change to money or to the auction happens inside a transaction with the rows locked.
 */
class AuctionService
{
    public function __construct(private WalletService $wallet) {}

    public static function depositFor(float $startPrice): float
    {
        $c = config('market.auction');

        return (float) max($c['deposit_min'], min($c['deposit_max'], ceil($startPrice * $c['deposit_percent'] / 100)));
    }

    /** The auction part of a new listing (the start price is the listing's price). */
    public function validate(array $input): array
    {
        return Validator::make($input, [
            'min_increment' => ['required', 'numeric', 'min:1', 'max:100000'],
            'duration_days' => ['required', 'integer', Rule::in(config('market.auction.durations'))],
        ], ['min_increment.required' => __('حدد أقل زيادة مسموحة على السعر.'), 'min_increment.min' => __('أقل زيادة لازم تكون شيكل أو أكثر.')])->validate();
    }

    /** Called inside the transaction that creates the listing. */
    public function start(MarketListing $listing, array $data): Auction
    {
        return Auction::create([
            'market_listing_id' => $listing->id, 'seller_id' => $listing->user_id,
            'start_price' => $listing->price, 'min_increment' => round((float) $data['min_increment'], 2),
            'deposit' => self::depositFor((float) $listing->price),
            'ends_at' => now()->addDays((int) $data['duration_days']), 'status' => Auction::LIVE,
        ]);
    }

    /** Join: the deposit goes on hold from the wallet. */
    public function join(User $user, Auction $auction): AuctionParticipant
    {
        $this->mayTakePart($user, $auction);

        return DB::transaction(function () use ($user, $auction) {
            $auction = Auction::query()->lockForUpdate()->findOrFail($auction->id);
            $this->mustBeOpen($auction);
            $existing = AuctionParticipant::query()->where('auction_id', $auction->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($existing?->status === AuctionParticipant::HELD) {
                return $existing;
            }
            $this->wallet->hold($user->id, (float) $auction->deposit);
            if ($existing) {
                $existing->update(['deposit' => $auction->deposit, 'status' => AuctionParticipant::HELD]);

                return $existing;
            }

            return AuctionParticipant::create(['auction_id' => $auction->id, 'user_id' => $user->id, 'deposit' => $auction->deposit, 'status' => AuctionParticipant::HELD]);
        });
    }

    public function bid(User $user, Auction $auction, mixed $amountInput): AuctionBid
    {
        $this->mayTakePart($user, $auction);
        $amount = Validator::make(['amount' => $amountInput], ['amount' => ['required', 'numeric', 'min:0.5', 'max:1000000', 'decimal:0,2']],
            ['amount.required' => __('اكتب المبلغ اللي بدك تزايد فيه.')])->validate()['amount'];
        $amount = round((float) $amount, 2);
        $previousLeader = null;

        $bid = DB::transaction(function () use ($user, $auction, $amount, &$previousLeader) {
            $auction = Auction::query()->lockForUpdate()->findOrFail($auction->id);
            $this->mustBeOpen($auction);
            $joined = AuctionParticipant::query()->where('auction_id', $auction->id)->where('user_id', $user->id)
                ->where('status', AuctionParticipant::HELD)->exists();
            if (! $joined) {
                throw ValidationException::withMessages(['amount' => __('ادخل المزاد أول (بينحجز مبلغ التأمين من رصيدك).')]);
            }
            if ((int) $auction->leader_id === (int) $user->id) {
                throw ValidationException::withMessages(['amount' => __('إنت صاحب أعلى سعر هلقيت 👑 استنى حدا يزايد عليك.')]);
            }
            $minimum = $auction->nextMinimum();
            if ($amount + 0.0001 < $minimum) {
                throw ValidationException::withMessages(['amount' => __('أقل مبلغ بتقدر تزايد فيه هلقيت :min.', ['min' => Auction::money($minimum)])]);
            }
            $previousLeader = $auction->leader_id;
            $endsAt = $auction->ends_at;
            $extend = (int) config('market.auction.extend_minutes', 2);
            if ($extend > 0 && $endsAt->diffInSeconds(now(), true) < $extend * 60) {
                $endsAt = now()->addMinutes($extend);
            }
            $auction->update(['current_price' => $amount, 'leader_id' => $user->id, 'bids_count' => $auction->bids_count + 1, 'ends_at' => $endsAt]);

            return AuctionBid::create(['auction_id' => $auction->id, 'user_id' => $user->id, 'amount' => $amount]);
        });
        if ($previousLeader && (int) $previousLeader !== (int) $user->id) {
            $this->notify(User::find($previousLeader), $auction->fresh('listing'), 'outbid');
        }

        return $bid;
    }

    /** Leave before the end and get the deposit back; the highest bidder can't. */
    public function leave(User $user, Auction $auction): void
    {
        $error = DB::transaction(function () use ($user, $auction) {
            $auction = Auction::query()->lockForUpdate()->findOrFail($auction->id);
            $participant = AuctionParticipant::query()->where('auction_id', $auction->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($participant?->status !== AuctionParticipant::HELD) {
                return __('إنت مش داخل بهالمزاد.');
            }
            if ($auction->status === Auction::LIVE && (int) $auction->leader_id === (int) $user->id) {
                return __('إنت صاحب أعلى سعر، ما بتقدر تطلع من المزاد هلقيت.');
            }
            if ((int) $auction->winner_id === (int) $user->id) {
                return __('ربحت المزاد: التأمين برجعلك لما البائع يأكد إنه البيع تم.');
            }
            $participant->update(['status' => AuctionParticipant::RELEASED]);
            $this->wallet->release($user->id, (float) $participant->deposit);

            return null;
        });
        if ($error) {
            throw ValidationException::withMessages(['auction' => $error]);
        }
    }

    /** The seller before anyone bids, or the admin at any time: everyone's deposit comes back. */
    public function cancel(User $by, Auction $auction): void
    {
        $admin = $by->isSuperAdmin();
        abort_unless($admin || (int) $auction->seller_id === (int) $by->id, 403);
        $released = [];
        $error = DB::transaction(function () use ($auction, $admin, &$released) {
            $auction = Auction::query()->lockForUpdate()->findOrFail($auction->id);
            if ($auction->status !== Auction::LIVE) {
                return __('المزاد انتهى.');
            }
            if (! $admin && $auction->bids_count > 0) {
                return __('في مزايدات على المنتج، ما بتقدر تلغي المزاد. تواصل مع الإدارة إذا في مشكلة.');
            }
            $released = $this->releaseAll($auction);
            $auction->update(['status' => Auction::CANCELLED]);
            MarketListing::query()->whereKey($auction->market_listing_id)->where('status', MarketListing::ACTIVE)->update(['status' => MarketListing::HIDDEN]);

            return null;
        });
        if ($error) {
            throw ValidationException::withMessages(['auction' => $error]);
        }
        $auction->refresh()->load('listing');
        foreach (User::whereIn('id', $released)->get() as $user) {
            $this->notify($user, $auction, 'cancelled');
        }
    }

    /** Closes every auction whose time is up. Returns how many. */
    public function closeDue(): int
    {
        $count = 0;
        Auction::query()->where('status', Auction::LIVE)->where('ends_at', '<=', now())->orderBy('ends_at')->limit(200)->pluck('id')
            ->each(function ($id) use (&$count) {
                $count += $this->close(Auction::find($id)) ? 1 : 0;
            });

        return $count;
    }

    /** Ends one auction if its time is up: the winner gets an order with the seller; the others get their deposit back. */
    public function close(?Auction $auction): bool
    {
        if (! $auction) {
            return false;
        }
        $released = [];
        $closed = DB::transaction(function () use ($auction, &$released) {
            $auction = Auction::query()->lockForUpdate()->find($auction->id);
            if (! $auction || $auction->status !== Auction::LIVE || $auction->ends_at->isFuture()) {
                return false;
            }
            $listing = MarketListing::query()->lockForUpdate()->find($auction->market_listing_id);
            $winner = $auction->leader_id ? User::find($auction->leader_id) : null;
            if ($winner && $listing) {
                $order = MarketOrder::create([
                    'order_number' => 'A'.now()->format('ymd').strtoupper(Str::random(5)),
                    'market_listing_id' => $listing->id, 'seller_id' => $auction->seller_id, 'buyer_id' => $winner->id,
                    'listing_title' => $listing->title, 'unit_price' => $auction->current_price, 'quantity' => 1, 'total' => $auction->current_price,
                    'buyer_name' => Str::limit((string) $winner->name, 100, ''), 'buyer_phone' => (string) ($winner->phone ?: '—'),
                    'city' => $listing->city, 'address' => __('بيتفق عليه مع البائع'), 'note' => __('ربح المزاد'),
                    'status' => MarketOrder::ACCEPTED, 'stock_taken' => true,
                ]);
                $listing->update(['quantity' => 0, 'status' => MarketListing::SOLD]);
                $auction->update(['status' => Auction::ENDED, 'winner_id' => $winner->id, 'final_price' => $auction->current_price, 'market_order_id' => $order->id]);
                $released = $this->releaseAll($auction, except: $winner->id);
            } else {
                $released = $this->releaseAll($auction);
                $auction->update(['status' => Auction::ENDED]);
                $listing?->status === MarketListing::ACTIVE && $listing->update(['status' => MarketListing::HIDDEN]);
            }

            return true;
        });
        if ($closed) {
            $auction->refresh()->load(['listing', 'winner', 'seller']);
            if ($auction->winner) {
                $this->notify($auction->winner, $auction, 'won');
                $this->notify($auction->seller, $auction, 'sold');
            } else {
                $this->notify($auction->seller, $auction, 'unsold');
            }
            foreach (User::whereIn('id', $released)->get() as $user) {
                $this->notify($user, $auction, 'lost');
            }
        }

        return $closed;
    }

    /** The seller marked the auction's order done: the winner gets the deposit back. */
    public function orderCompleted(MarketOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $auction = Auction::query()->where('market_order_id', $order->id)->lockForUpdate()->first();
            $winner = $auction ? AuctionParticipant::query()->where('auction_id', $auction->id)->where('user_id', $auction->winner_id)->lockForUpdate()->first() : null;
            if ($winner && in_array($winner->status, [AuctionParticipant::HELD, AuctionParticipant::DISPUTED], true)) {
                $winner->update(['status' => AuctionParticipant::RELEASED]);
                $this->wallet->release($winner->user_id, (float) $winner->deposit);
            }
        });
    }

    /** The seller cancelled the auction's order (the winner didn't pay or didn't show): the admin decides about the deposit. */
    public function orderCancelled(MarketOrder $order): void
    {
        $changed = DB::transaction(function () use ($order) {
            $auction = Auction::query()->where('market_order_id', $order->id)->lockForUpdate()->first();

            return $auction ? AuctionParticipant::query()->where('auction_id', $auction->id)->where('user_id', $auction->winner_id)
                ->where('status', AuctionParticipant::HELD)->update(['status' => AuctionParticipant::DISPUTED]) : 0;
        });
        if ($changed && ($auction = Auction::with('listing', 'winner')->where('market_order_id', $order->id)->first())) {
            $this->notify($auction->winner, $auction, 'disputed');
        }
    }

    /** The admin decides a disputed deposit: to the seller (the winner didn't pay) or back to the winner. */
    public function resolve(User $admin, AuctionParticipant $participant, string $to): void
    {
        abort_unless($admin->isSuperAdmin(), 403);
        abort_unless(in_array($to, ['seller', 'buyer'], true), 422);
        $error = DB::transaction(function () use ($admin, $participant, $to) {
            $participant = AuctionParticipant::query()->lockForUpdate()->findOrFail($participant->id);
            if ($participant->status !== AuctionParticipant::DISPUTED) {
                return __('هالتأمين انحسم من قبل.');
            }
            $auction = Auction::with('listing')->findOrFail($participant->auction_id);
            $amount = (float) $participant->deposit;
            if ($to === 'seller') {
                $title = $auction->listing?->title ?? '';
                $this->wallet->takeHeld($participant->user_id, $amount, 'deposit_forfeited', __('تأمين مزاد ":title" راح للبائع', ['title' => $title]), 'auction', $auction->id, $admin->id);
                $this->wallet->credit($auction->seller_id, $amount, 'deposit_received', __('تأمين مزاد ":title" (المشتري ما كمّل)', ['title' => $title]), 'auction', $auction->id, $admin->id);
                $participant->update(['status' => AuctionParticipant::FORFEITED]);
            } else {
                $this->wallet->release($participant->user_id, $amount);
                $participant->update(['status' => AuctionParticipant::RELEASED]);
            }

            return null;
        });
        if ($error) {
            throw ValidationException::withMessages(['participant' => $error]);
        }
    }

    /** A listing with an auction can be deleted only when no deposit is still waiting. */
    public function blocksDeletion(MarketListing $listing): ?string
    {
        $auction = $listing->auction;
        if (! $auction) {
            return null;
        }
        if ($auction->participants()->whereIn('status', [AuctionParticipant::HELD, AuctionParticipant::DISPUTED])->exists()) {
            return $auction->status === Auction::LIVE ? __('المزاد شغّال وفي ناس داخلين. ألغِ المزاد أول.') : __('في تأمين مزاد لسا ما انحسم.');
        }

        return null;
    }

    /** Everything the page or the app shows about the auction, for this viewer. */
    public function present(Auction $auction, ?User $viewer): array
    {
        $auction->loadMissing(['bids' => fn ($q) => $q->with('user:id,name')->limit(10)]);
        $mine = $viewer ? AuctionParticipant::where('auction_id', $auction->id)->where('user_id', $viewer->id)->first() : null;
        $seller = $viewer && (int) $viewer->id === (int) $auction->seller_id;
        $open = $auction->isOpen();
        $joined = $mine?->status === AuctionParticipant::HELD;
        $wallet = $viewer ? $this->wallet->wallet($viewer) : null;

        return [
            'id' => $auction->id,
            'status' => $auction->status, 'status_label' => $auction->statusLabel(), 'open' => $open,
            'start_price' => (float) $auction->start_price, 'min_increment' => (float) $auction->min_increment,
            'deposit' => (float) $auction->deposit, 'current_price' => $auction->current_price !== null ? (float) $auction->current_price : null,
            'next_minimum' => $auction->nextMinimum(), 'bids_count' => (int) $auction->bids_count,
            'ends_at' => $auction->ends_at->toIso8601String(), 'seconds_left' => $open ? (int) now()->diffInSeconds($auction->ends_at, true) : 0,
            'final_price' => $auction->final_price !== null ? (float) $auction->final_price : null,
            'mine' => [
                'seller' => $seller,
                'joined' => $joined,
                'deposit_status' => $mine?->status,
                'leading' => $viewer && (int) $auction->leader_id === (int) $viewer->id,
                'won' => $viewer && (int) $auction->winner_id === (int) $viewer->id,
                'available' => $wallet?->available(),
                'can_join' => $open && $viewer && ! $seller && ! $joined && app(FreeMarket::class)->isMember($viewer),
                'can_bid' => $open && $joined && (int) $auction->leader_id !== (int) $viewer?->id,
                'can_leave' => $joined && $open && (int) $auction->leader_id !== (int) $viewer?->id,
                'can_cancel' => $seller && $auction->status === Auction::LIVE && $auction->bids_count === 0,
            ],
            'bids' => $auction->bids->map(fn (AuctionBid $bid) => [
                'amount' => (float) $bid->amount, 'at' => $bid->created_at?->toIso8601String(),
                'mine' => $viewer && (int) $bid->user_id === (int) $viewer->id,
                // Bidders stay private: the first letter of the first name only.
                'name' => $viewer && (int) $bid->user_id === (int) $viewer->id ? __('إنت') : mb_substr(trim((string) $bid->user?->name), 0, 1).'***',
            ])->values(),
        ];
    }

    private function mayTakePart(User $user, Auction $auction): void
    {
        abort_unless(app(FreeMarket::class)->isMember($user), 403, __('المزاد لحسابات العملاء والمروّجين.'));
        abort_if((int) $auction->seller_id === (int) $user->id, 403, __('ما بتقدر تزايد على منتجك.'));
        abort_unless($auction->listing?->status === MarketListing::ACTIVE && $auction->listing->seller?->is_active, 404);
    }

    private function mustBeOpen(Auction $auction): void
    {
        if (! $auction->isOpen()) {
            throw ValidationException::withMessages(['amount' => __('المزاد سكّر.')]);
        }
    }

    /** @return int[] who got their deposit back */
    private function releaseAll(Auction $auction, ?int $except = null): array
    {
        $released = [];
        $participants = AuctionParticipant::query()->where('auction_id', $auction->id)->where('status', AuctionParticipant::HELD)
            ->when($except, fn ($q) => $q->where('user_id', '!=', $except))->lockForUpdate()->get();
        foreach ($participants as $participant) {
            $this->wallet->release($participant->user_id, (float) $participant->deposit);
            $participant->update(['status' => AuctionParticipant::RELEASED]);
            $released[] = $participant->user_id;
        }

        return $released;
    }

    /** An email, plus a phone notification when the person has the app. Never undoes the auction step. */
    private function notify(?User $user, Auction $auction, string $event): void
    {
        if (! $user?->is_active) {
            return;
        }
        try {
            $user->notify(new AuctionUpdate($auction, $event));
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            $tokens = PushDevice::where('user_id', $user->id)->pluck('token');
            if ($tokens->isNotEmpty()) {
                [$title, $body] = AuctionUpdate::short($auction, $event);
                app(FirebaseMessagingService::class)->sendToTokens($tokens, $title, $body, $auction->listing?->url() ?? route('market.index'),
                    ['type' => 'market_auction', 'market_listing_id' => $auction->market_listing_id]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
