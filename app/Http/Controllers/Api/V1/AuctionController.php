<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{Auction, MarketListing};
use App\Services\AuctionService;
use Illuminate\Http\{JsonResponse, Request};

/** Auctions in the app, on the same rules as the website (App\Services\AuctionService). */
class AuctionController extends Controller
{
    public function __construct(private AuctionService $auctions) {}

    public function show(Request $request, MarketListing $listing): JsonResponse
    {
        return response()->json(['auction' => $this->auctions->present($this->auction($listing), $request->user())]);
    }

    public function join(Request $request, MarketListing $listing): JsonResponse
    {
        $auction = $this->auction($listing);
        $this->auctions->join($request->user(), $auction);

        return $this->answer($request, $auction, __('دخلت المزاد ✅ انحجز التأمين من رصيدك وبيرجعلك إذا ما ربحت.'));
    }

    public function bid(Request $request, MarketListing $listing): JsonResponse
    {
        $auction = $this->auction($listing);
        $bid = $this->auctions->bid($request->user(), $auction, $request->input('amount'));

        return $this->answer($request, $auction, __('مزايدتك :amount هي الأعلى هلقيت 👑', ['amount' => Auction::money($bid->amount)]));
    }

    public function leave(Request $request, MarketListing $listing): JsonResponse
    {
        $auction = $this->auction($listing);
        $this->auctions->leave($request->user(), $auction);

        return $this->answer($request, $auction, __('طلعت من المزاد والتأمين رجع لرصيدك.'));
    }

    public function cancel(Request $request, MarketListing $listing): JsonResponse
    {
        $auction = $this->auction($listing);
        $this->auctions->cancel($request->user(), $auction);

        return $this->answer($request, $auction, __('انلغى المزاد وكل التأمينات رجعت لأصحابها.'));
    }

    private function answer(Request $request, Auction $auction, string $message): JsonResponse
    {
        return response()->json(['auction' => $this->auctions->present($auction->fresh(), $request->user()), 'message' => $message]);
    }

    private function auction(MarketListing $listing): Auction
    {
        abort_unless($listing->isAuction() && $listing->auction, 404);
        $this->auctions->close($listing->auction);

        return $listing->auction->fresh('listing.seller');
    }
}
