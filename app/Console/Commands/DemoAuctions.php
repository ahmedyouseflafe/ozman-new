<?php

namespace App\Console\Commands;

use App\Models\{Auction, MarketListing, User};
use App\Services\{AuctionService, FreeMarket, WalletService};
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * Staging only: a few auctions by Ozman's demo creators (…@staging.ozman.test), so auctions can be tried in the app
 * and on the site. One closes in 15 minutes, to see the end; one already has a bid. Refuses to run on production.
 */
class DemoAuctions extends Command
{
    protected $signature = 'ozman:demo-auctions';

    protected $description = 'Staging: demo auctions by the demo creators';

    public function handle(FreeMarket $market, AuctionService $auctions, WalletService $wallets): int
    {
        if (app()->environment('production')) {
            $this->error('Not on production.');

            return self::FAILURE;
        }
        $seller = User::where('email', 'demo-creator-1@staging.ozman.test')->first();
        $bidder = User::where('email', 'demo-creator-2@staging.ozman.test')->first();
        if (! $seller || ! $bidder) {
            $this->error('Run php artisan ozman:demo-data first (the demo creators are missing).');

            return self::FAILURE;
        }
        $items = [
            ['جاكيت جلد أصلي (مزاد ديمو)', 120, 10, 'clothing', 'jacket-0.jpg', 3, false],
            ['قميص كتان صيفي (مزاد ديمو)', 40, 5, 'clothing', 'shirt-2.jpg', 1, true],
            ['حذاء رياضي مقاس 43 (مزاد ديمو)', 90, 5, 'clothing', 'shoe-1.jpg', 3, false],
        ];
        foreach ($items as [$title, $price, $step, $category, $photo, $days, $closesSoon]) {
            $existing = MarketListing::where('user_id', $seller->id)->where('title', $title)->whereHas('auction', fn ($q) => $q->where('status', Auction::LIVE))->first();
            if ($existing) {
                $this->line("Already live: {$title}");

                continue;
            }
            $path = resource_path('demo/clothes/'.$photo);
            $file = new UploadedFile($path, $photo, 'image/jpeg', null, true);
            $data = $market->validateListing(['title' => $title, 'description' => 'منتج تجريبي للمزاد على النسخة التجريبية.', 'price' => $price,
                'category' => $category, 'condition' => 'used', 'city' => 'رام الله', 'quantity' => 1, 'sale_type' => 'auction',
                'min_increment' => $step, 'duration_days' => $days, 'images' => [$file]], true);
            $listing = $market->createListing($seller, $data, [$file]);
            $auction = $listing->auction;
            if ($closesSoon) {
                $auction->update(['ends_at' => now()->addMinutes(15)]);
            } else {
                // One bid already, by the other demo creator.
                if ($wallets->wallet($bidder)->available() < (float) $auction->deposit) {
                    $wallets->testTopup($bidder, 200);
                }
                $auctions->join($bidder, $auction);
                $auctions->bid($bidder, $auction, $price);
            }
            $this->info("Live: {$title} → ".$listing->url());
        }

        return self::SUCCESS;
    }
}
