<?php

namespace App\Console\Commands;

use App\Services\AuctionService;
use Illuminate\Console\Command;

/** Ends auctions whose time is up: the winner gets an order, everyone else's deposit comes back. */
class CloseAuctions extends Command
{
    protected $signature = 'auctions:close';

    protected $description = 'Close free-market auctions whose time is up';

    public function handle(AuctionService $auctions): int
    {
        $closed = $auctions->closeDue();
        if ($closed) {
            $this->info("Closed {$closed} auction(s).");
        }

        return self::SUCCESS;
    }
}
