<?php

namespace Tests\Feature;

use App\Models\{ApiToken, Auction, AuctionParticipant, MarketListing, MarketOrder, User, Wallet, WalletRequest};
use App\Services\{AuctionService, WalletService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Notification, Storage};
use Tests\TestCase;

class AuctionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function member(array $extra = []): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true, ...$extra]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    private function auctionListing(User $seller, float $start = 100, float $increment = 10): MarketListing
    {
        $this->actingAs($seller)->post(route('market.store'), [
            'title' => 'ساعة قديمة', 'price' => $start, 'category' => 'other', 'condition' => 'used', 'city' => 'نابلس', 'quantity' => 5,
            'sale_type' => 'auction', 'min_increment' => $increment, 'duration_days' => 3,
            'images' => [UploadedFile::fake()->image('a.jpg', 600, 600)],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        return MarketListing::with('auction')->latest('id')->firstOrFail();
    }

    private function fund(User $user, float $amount): void
    {
        app(WalletService::class)->testTopup($user, $amount);
    }

    private function wallet(User $user): Wallet
    {
        return app(WalletService::class)->wallet($user)->fresh();
    }

    public function test_a_seller_lists_an_auction_with_a_start_price_and_smallest_raise(): void
    {
        $listing = $this->auctionListing($seller = $this->member(), 150, 5);

        $this->assertSame('auction', $listing->sale_type);
        $this->assertSame(1, $listing->quantity); // one piece per auction
        $auction = $listing->auction;
        $this->assertEquals(150, $auction->start_price);
        $this->assertEquals(5, $auction->min_increment);
        $this->assertEquals(20, $auction->deposit); // 10% is 15, the minimum is 20
        $this->assertTrue($auction->ends_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));
        $this->assertEquals(100, AuctionService::depositFor(1000));
        $this->assertEquals(1000, AuctionService::depositFor(50000));

        $this->get(route('market.show', $listing))->assertOk()->assertSee('سعر البداية')->assertSee('150 ₪')->assertDontSee('اطلب المنتج');
        $this->get(route('market.index', ['type' => 'auction']))->assertOk()->assertSee('ساعة قديمة');
        // An auction is bid on, never ordered at a fixed price.
        $this->actingAs($this->member())->post(route('market.order', $listing), ['quantity' => 1, 'buyer_name' => 'x', 'buyer_phone' => '0599000000', 'city' => 'x', 'address' => 'xxx'])
            ->assertStatus(422);
    }

    public function test_joining_needs_a_charged_wallet_and_holds_the_deposit(): void
    {
        $listing = $this->auctionListing($this->member());
        $bidder = $this->member();

        $this->actingAs($bidder)->post(route('market.auction.join', $listing))->assertSessionHasErrors('wallet');
        $this->assertSame(0, AuctionParticipant::count());

        $this->fund($bidder, 50);
        $this->actingAs($bidder)->post(route('market.auction.join', $listing))->assertSessionHasNoErrors();
        $wallet = $this->wallet($bidder);
        $this->assertEquals(50, $wallet->balance);
        $this->assertEquals(20, $wallet->held);
        $this->assertEquals(30, $wallet->available());
        // Joining twice holds once.
        $this->actingAs($bidder)->post(route('market.auction.join', $listing));
        $this->assertEquals(20, $this->wallet($bidder)->held);
        // The held deposit can't be withdrawn.
        $this->actingAs($bidder)->post(route('market.wallet.withdraw'), ['amount' => 40, 'details' => 'IBAN PS00 0000'])->assertSessionHasErrors('wallet');
    }

    public function test_bids_follow_the_start_price_and_the_smallest_raise(): void
    {
        $listing = $this->auctionListing($seller = $this->member(), 100, 10);
        [$a, $b, $outsider] = [$this->member(), $this->member(), $this->member()];
        foreach ([$a, $b] as $user) {
            $this->fund($user, 100);
            $this->actingAs($user)->post(route('market.auction.join', $listing));
        }

        $this->actingAs($outsider)->post(route('market.auction.bid', $listing), ['amount' => 120])->assertSessionHasErrors('amount'); // didn't join
        $this->actingAs($seller)->post(route('market.auction.bid', $listing), ['amount' => 120])->assertForbidden();
        $this->actingAs($a)->post(route('market.auction.bid', $listing), ['amount' => 99])->assertSessionHasErrors('amount');
        $this->actingAs($a)->post(route('market.auction.bid', $listing), ['amount' => 100])->assertSessionHasNoErrors();
        $this->actingAs($a)->post(route('market.auction.bid', $listing), ['amount' => 150])->assertSessionHasErrors('amount'); // already leading
        $this->actingAs($b)->post(route('market.auction.bid', $listing), ['amount' => 105])->assertSessionHasErrors('amount'); // +10 at least
        $this->actingAs($b)->post(route('market.auction.bid', $listing), ['amount' => 110])->assertSessionHasNoErrors();

        $auction = $listing->auction->fresh();
        $this->assertEquals(110, $auction->current_price);
        $this->assertSame($b->id, $auction->leader_id);
        $this->assertSame(2, $auction->bids_count);
        $this->assertEquals(120, $auction->nextMinimum());
        Notification::assertSentTo($a, \App\Notifications\AuctionUpdate::class, fn ($n) => $n->event === 'outbid');

        // The page hides bidders' names.
        $this->actingAs($outsider)->get(route('market.show', $listing))->assertOk()->assertSee('110 ₪')->assertDontSee($b->name);
    }

    public function test_opening_an_auction_whose_time_is_up_closes_it_and_shows_fresh_data(): void
    {
        $listing = $this->auctionListing($this->member(), 100, 10);
        $bidder = $this->member();
        $this->fund($bidder, 50);
        $this->actingAs($bidder)->post(route('market.auction.join', $listing));
        $this->actingAs($bidder)->post(route('market.auction.bid', $listing), ['amount' => 100]);
        $this->travel(4)->days();
        auth()->logout();

        $this->getJson('/api/v1/market/'.$listing->id)->assertOk()
            ->assertJsonPath('listing.status', 'sold')->assertJsonPath('listing.auction.status', 'ended')->assertJsonPath('listing.auction.final_price', 100);
    }

    public function test_a_bid_in_the_last_minutes_moves_the_end(): void
    {
        $listing = $this->auctionListing($this->member());
        $listing->auction->update(['ends_at' => now()->addSeconds(30)]);
        $bidder = $this->member();
        $this->fund($bidder, 50);
        $this->actingAs($bidder)->post(route('market.auction.join', $listing));
        $this->actingAs($bidder)->post(route('market.auction.bid', $listing), ['amount' => 100])->assertSessionHasNoErrors();

        $this->assertTrue($listing->auction->fresh()->ends_at->greaterThan(now()->addMinute()));
    }

    public function test_when_time_is_up_the_winner_gets_an_order_and_the_others_their_deposit(): void
    {
        $listing = $this->auctionListing($seller = $this->member(), 100, 10);
        [$a, $b] = [$this->member(['phone' => '0599111111']), $this->member()];
        foreach ([$a, $b] as $user) {
            $this->fund($user, 100);
            $this->actingAs($user)->post(route('market.auction.join', $listing));
        }
        $this->actingAs($b)->post(route('market.auction.bid', $listing), ['amount' => 100]);
        $this->actingAs($a)->post(route('market.auction.bid', $listing), ['amount' => 130]);
        $this->travel(4)->days();

        $this->artisan('auctions:close')->assertSuccessful();

        $auction = $listing->auction->fresh();
        $this->assertSame(Auction::ENDED, $auction->status);
        $this->assertSame($a->id, $auction->winner_id);
        $this->assertEquals(130, $auction->final_price);
        $order = MarketOrder::findOrFail($auction->market_order_id);
        $this->assertSame([MarketOrder::ACCEPTED, $a->id, $seller->id], [$order->status, $order->buyer_id, $order->seller_id]);
        $this->assertEquals(130, $order->total);
        $this->assertSame('0599111111', $order->buyer_phone);
        $this->assertSame(MarketListing::SOLD, $listing->fresh()->status);
        $this->assertEquals(0, $this->wallet($b)->held);   // loser: back at once
        $this->assertEquals(20, $this->wallet($a)->held);  // winner: until the sale is done
        Notification::assertSentTo($a, \App\Notifications\AuctionUpdate::class, fn ($n) => $n->event === 'won');
        Notification::assertSentTo($seller, \App\Notifications\AuctionUpdate::class, fn ($n) => $n->event === 'sold');
        // Closing again does nothing.
        $this->assertSame(0, app(AuctionService::class)->closeDue());
        // The ended auction leaves the market's lists, but its page (and photo) still shows the result.
        auth()->logout();
        $this->get(route('market.index', ['type' => 'auction']))->assertDontSee('ساعة قديمة');
        $this->get(route('market.show', $listing))->assertOk()->assertSee('130 ₪')->assertSee('انتهى المزاد وانباع');
        $this->get(route('market.image', $listing->images()->first()))->assertOk();
        $this->getJson('/api/v1/market/'.$listing->id)->assertOk()->assertJsonPath('listing.status', 'sold')->assertJsonPath('listing.auction.status', 'ended');

        // The seller marks the sale done: the winner's deposit comes back.
        $this->actingAs($seller)->patch(route('market.orders.update', $order), ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->wallet($a)->held);
        $this->assertEquals(100, $this->wallet($a)->balance);
    }

    public function test_a_winner_who_does_not_pay_loses_the_deposit_only_when_the_admin_decides(): void
    {
        $listing = $this->auctionListing($seller = $this->member(), 100, 10);
        $winner = $this->member();
        $this->fund($winner, 100);
        $this->actingAs($winner)->post(route('market.auction.join', $listing));
        $this->actingAs($winner)->post(route('market.auction.bid', $listing), ['amount' => 100]);
        $this->travel(4)->days();
        app(AuctionService::class)->closeDue();
        $order = MarketOrder::sole();

        $this->actingAs($seller)->patch(route('market.orders.update', $order), ['action' => 'cancel'])->assertSessionHasNoErrors();
        $participant = AuctionParticipant::where('user_id', $winner->id)->sole();
        $this->assertSame(AuctionParticipant::DISPUTED, $participant->status);
        $this->assertEquals(20, $this->wallet($winner)->held); // still on hold, not taken
        $this->assertNotSame(MarketListing::ACTIVE, $listing->fresh()->status);

        $this->actingAs($seller)->patch(route('market.admin.wallets.resolve', $participant), ['to' => 'seller'])->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('market.admin.wallets'))->assertOk()->assertSee('ساعة قديمة');
        $this->actingAs($admin)->patch(route('market.admin.wallets.resolve', $participant), ['to' => 'seller'])->assertSessionHasNoErrors();

        $this->assertEquals(80, $this->wallet($winner)->balance);
        $this->assertEquals(0, $this->wallet($winner)->held);
        $this->assertEquals(20, $this->wallet($seller)->balance);
        $this->assertSame(AuctionParticipant::FORFEITED, $participant->fresh()->status);
        // Deciding twice does nothing more.
        $this->actingAs($admin)->patch(route('market.admin.wallets.resolve', $participant), ['to' => 'seller'])->assertSessionHasErrors('participant');
        $this->assertEquals(20, $this->wallet($seller)->balance);
    }

    public function test_leaving_and_cancelling_give_deposits_back(): void
    {
        $listing = $this->auctionListing($seller = $this->member(), 100, 10);
        [$a, $b] = [$this->member(), $this->member()];
        foreach ([$a, $b] as $user) {
            $this->fund($user, 100);
            $this->actingAs($user)->post(route('market.auction.join', $listing));
        }
        // Nobody bid yet: B leaves and gets the deposit back.
        $this->actingAs($b)->post(route('market.auction.leave', $listing))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->wallet($b)->held);
        // Hiding or deleting while someone is in is refused.
        $this->actingAs($seller)->patch(route('market.toggle', $listing))->assertStatus(422);
        $this->actingAs($seller)->delete(route('market.destroy', $listing))->assertStatus(422);
        // The seller cancels before any bid: A gets the deposit back.
        $this->actingAs($seller)->post(route('market.auction.cancel', $listing))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->wallet($a)->held);
        $this->assertSame(Auction::CANCELLED, $listing->auction->fresh()->status);
        $this->actingAs($seller)->delete(route('market.destroy', $listing))->assertRedirect();

        // With bids, the seller can't cancel and the leader can't leave.
        $other = $this->auctionListing($seller, 50, 5);
        $this->actingAs($a)->post(route('market.auction.join', $other));
        $this->actingAs($a)->post(route('market.auction.bid', $other), ['amount' => 50]);
        $this->actingAs($a)->post(route('market.auction.leave', $other))->assertSessionHasErrors('auction');
        $this->actingAs($seller)->post(route('market.auction.cancel', $other))->assertSessionHasErrors('auction');
        $this->actingAs($this->admin())->post(route('market.auction.cancel', $other))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->wallet($a)->held);
    }

    public function test_top_ups_and_withdrawals_wait_for_the_admin(): void
    {
        $member = $this->member();
        $admin = $this->admin();

        $this->actingAs($member)->post(route('market.wallet.topup'), ['amount' => 5, 'reference' => 'abc'])->assertSessionHasErrors('amount');
        $this->actingAs($member)->post(route('market.wallet.topup'), ['amount' => 150, 'reference' => 'حوالة 7781'])->assertSessionHasNoErrors();
        $request = WalletRequest::sole();
        $this->assertEquals(0, $this->wallet($member)->balance); // not before the admin sees the money
        $this->actingAs($member)->patch(route('market.admin.wallets.decide', $request), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($admin)->patch(route('market.admin.wallets.decide', $request), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(150, $this->wallet($member)->balance);
        $this->actingAs($admin)->patch(route('market.admin.wallets.decide', $request), ['action' => 'approve'])->assertSessionHasErrors('request');
        $this->assertEquals(150, $this->wallet($member)->balance); // approved once only

        $this->actingAs($member)->post(route('market.wallet.withdraw'), ['amount' => 200, 'details' => 'IBAN PS12 3456'])->assertSessionHasErrors('wallet');
        $this->actingAs($member)->post(route('market.wallet.withdraw'), ['amount' => 100, 'details' => 'IBAN PS12 3456'])->assertSessionHasNoErrors();
        $withdrawal = WalletRequest::where('type', 'withdraw')->sole();
        $this->assertEquals(100, $this->wallet($member)->held);
        $this->actingAs($admin)->patch(route('market.admin.wallets.decide', $withdrawal), ['action' => 'reject', 'note' => 'رقم الحساب ناقص'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->wallet($member)->held);
        $this->assertEquals(150, $this->wallet($member)->balance);

        $this->actingAs($member)->post(route('market.wallet.withdraw'), ['amount' => 100, 'details' => 'IBAN PS12 3456 7'])->assertRedirect()->assertSessionHasNoErrors();
        $second = WalletRequest::where('type', 'withdraw')->where('status', 'pending')->sole();
        $this->actingAs($admin)->patch(route('market.admin.wallets.decide', $second), ['action' => 'approve']);
        $wallet = $this->wallet($member);
        $this->assertEquals([50.0, 0.0], [(float) $wallet->balance, (float) $wallet->held]);

        $this->actingAs($member)->get(route('market.wallet'))->assertOk()->assertSee('50 ₪')->assertSee('رقم الحساب ناقص');
    }

    public function test_a_payment_provider_reporting_twice_credits_once_and_test_money_is_never_on_production(): void
    {
        $member = $this->member();
        $wallets = app(WalletService::class);
        $wallets->gatewayTopup($member, 75, 'txn_123');
        $wallets->gatewayTopup($member, 75, 'txn_123');
        $this->assertEquals(75, $this->wallet($member)->balance);

        $this->app['env'] = 'production';
        $this->assertFalse(WalletService::testTopupsAllowed());
        try {
            $wallets->testTopup($member, 200);
            $this->fail('A test top-up went through on production.');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
        }
        $this->assertEquals(75, $this->wallet($member)->balance);
    }

    public function test_the_app_shows_the_auction_and_bids_through_the_api(): void
    {
        $listing = $this->auctionListing($this->member(), 100, 10);
        $bidder = $this->member();
        [, $plain] = ApiToken::issue($bidder);
        $headers = ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'];

        $this->getJson('/api/v1/market?type=auction', $headers)->assertOk()->assertJsonPath('data.0.sale_type', 'auction')->assertJsonPath('data.0.auction_open', true);
        $this->getJson('/api/v1/market/'.$listing->id, $headers)->assertOk()
            ->assertJsonPath('listing.can_order', false)->assertJsonPath('listing.auction.deposit', 20)->assertJsonPath('listing.auction.mine.can_join', true);
        $this->postJson('/api/v1/market/'.$listing->id.'/auction/join', [], $headers)->assertStatus(422);
        $this->postJson('/api/v1/me/wallet/test-topup', ['amount' => 100], $headers)->assertCreated()->assertJsonPath('wallet.available', 100);
        $this->postJson('/api/v1/market/'.$listing->id.'/auction/join', [], $headers)->assertOk()->assertJsonPath('auction.mine.joined', true);
        $this->postJson('/api/v1/market/'.$listing->id.'/auction/bids', ['amount' => 90], $headers)->assertStatus(422);
        $this->postJson('/api/v1/market/'.$listing->id.'/auction/bids', ['amount' => 100], $headers)->assertOk()
            ->assertJsonPath('auction.current_price', 100)->assertJsonPath('auction.mine.leading', true)->assertJsonPath('auction.bids.0.name', 'إنت');
        $this->getJson('/api/v1/me/wallet', $headers)->assertOk()->assertJsonPath('held', 20)->assertJsonPath('deposits.0.amount', 20);
    }

    public function test_the_closing_soon_list_puts_the_auction_ending_first_on_top(): void
    {
        $seller = $this->member();
        $later = $this->auctionListing($seller);
        $sooner = $this->auctionListing($seller);
        $done = $this->auctionListing($seller);
        $sooner->auction->update(['ends_at' => now()->addHour()]);
        $later->auction->update(['ends_at' => now()->addDays(2)]);
        $done->auction->update(['ends_at' => now()->subMinute()]);

        $ids = collect($this->getJson('/api/v1/market?sort=ending')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$sooner->id, $later->id], $ids);
    }

    public function test_wallet_requests_reject_bad_amounts_and_other_peoples_requests(): void
    {
        $member = $this->member();
        $other = $this->member();
        $this->fund($member, 100);

        foreach ([-50, 0, 'abc', 10001] as $amount) {
            $this->actingAs($member)->post(route('market.wallet.topup'), ['amount' => $amount, 'reference' => 'ref 1'])->assertSessionHasErrors('amount');
        }
        $this->actingAs($member)->post(route('market.wallet.withdraw'), ['amount' => -20, 'details' => 'IBAN PS12 3456'])->assertSessionHasErrors('amount');
        $this->actingAs($member)->post(route('market.wallet.withdraw'), ['amount' => 30, 'details' => 'IBAN PS12 3456']);
        $request = WalletRequest::where('type', 'withdraw')->sole();
        // Someone else can't cancel it, approve it, or see it.
        $this->actingAs($other)->patch(route('market.wallet.cancel', $request))->assertForbidden();
        $this->actingAs($other)->patch(route('market.admin.wallets.decide', $request), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($other)->get(route('market.wallet'))->assertOk()->assertDontSee('IBAN PS12 3456');
        $this->actingAs($member)->patch(route('market.wallet.cancel', $request))->assertSessionHasNoErrors();
        $this->assertEquals([100.0, 0.0], [(float) $this->wallet($member)->balance, (float) $this->wallet($member)->held]);
        // A bid with too many decimals or a negative number is refused.
        $listing = $this->auctionListing($this->member(), 100, 10);
        $this->actingAs($member)->post(route('market.auction.join', $listing));
        $this->actingAs($member)->post(route('market.auction.bid', $listing), ['amount' => '100.555'])->assertSessionHasErrors('amount');
        $this->actingAs($member)->post(route('market.auction.bid', $listing), ['amount' => -5])->assertSessionHasErrors('amount');
        // Admins and staff don't have wallets.
        $this->actingAs($this->admin())->get(route('market.wallet'))->assertForbidden();
    }

    public function test_demo_auctions_are_made_off_production_only(): void
    {
        User::factory()->create(['email' => 'demo-creator-1@staging.ozman.test', 'role' => 'promoter', 'is_active' => true]);
        $bidder = User::factory()->create(['email' => 'demo-creator-2@staging.ozman.test', 'role' => 'promoter', 'is_active' => true]);

        $this->artisan('ozman:demo-auctions')->assertSuccessful();
        $this->assertSame(3, Auction::where('status', Auction::LIVE)->count());
        $this->assertSame(2, Auction::where('bids_count', 1)->where('leader_id', $bidder->id)->count());
        $this->assertTrue(Auction::where('ends_at', '<', now()->addHour())->exists());
        $this->artisan('ozman:demo-auctions')->assertSuccessful(); // again: nothing new
        $this->assertSame(3, Auction::count());

        $this->app['env'] = 'production';
        $this->artisan('ozman:demo-auctions')->assertFailed();
    }
}
