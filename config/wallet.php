<?php

// The member's wallet: money charged in to take part in auctions, and taken back out on request.
return [
    'min_topup' => 10,
    'max_topup' => 10000,
    'min_withdrawal' => 10,
    // Where members transfer money to charge their wallet (shown on the wallet page). Set it in .env.
    'bank_details' => env('WALLET_BANK_DETAILS', ''),
    // Off production, a "test top-up" button adds pretend money at once. Never on production.
    'test_topups' => env('WALLET_TEST_TOPUPS', true),
];
