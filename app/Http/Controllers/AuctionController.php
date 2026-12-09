<?php

namespace App\Http\Controllers;

use App\Models\MarketListing;
use App\Services\AuctionService;
use Illuminate\Http\Request;

/** Joining, bidding on and leaving an auction in "المتجر الحر" (website). */
class AuctionController extends Controller
{
    public function __construct(private AuctionService $auctions) {}

    public function join(Request $request, MarketListing $listing)
    {
        $this->auctions->join($request->user(), $this->auction($listing));

        return back()->with('status', __('دخلت المزاد ✅ انحجز التأمين من رصيدك وبيرجعلك إذا ما ربحت.'));
    }

    public function bid(Request $request, MarketListing $listing)
    {
        $bid = $this->auctions->bid($request->user(), $this->auction($listing), $request->input('amount'));

        return back()->with('status', __('مزايدتك :amount هي الأعلى هلقيت 👑', ['amount' => \App\Models\Auction::money($bid->amount)]));
    }

    public function leave(Request $request, MarketListing $listing)
    {
        $this->auctions->leave($request->user(), $this->auction($listing));

        return back()->with('status', __('طلعت من المزاد والتأمين رجع لرصيدك.'));
    }

    public function cancel(Request $request, MarketListing $listing)
    {
        $this->auctions->cancel($request->user(), $this->auction($listing));

        return back()->with('status', __('انلغى المزاد وكل التأمينات رجعت لأصحابها.'));
    }

    private function auction(MarketListing $listing)
    {
        abort_unless($listing->isAuction() && $listing->auction, 404);
        $this->auctions->close($listing->auction); // time's up: close it before anything else

        return $listing->auction->fresh('listing.seller');
    }
}
