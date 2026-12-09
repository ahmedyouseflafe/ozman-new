<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A member's wallet (money they charged in, which they can take back out) and auctions in "المتجر الحر":
     * to bid, a member puts a deposit on hold from their wallet; losers get it back when the auction ends.
     */
    public function up(): void
    {
        // One row per member: balance is their money with us; held is the part they can't use right now
        // (auction deposits and withdrawals waiting to be paid). Changed only inside a locked transaction.
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 12, 2)->default(0);
            $table->decimal('held', 12, 2)->default(0);
            $table->timestamps();
        });

        // Every change to a balance, for the member's history and the admin's audit.
        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2); // + in, - out
            $table->decimal('balance_after', 12, 2);
            // topup, withdrawal, deposit_forfeited (out), deposit_received (in, the seller), adjust (admin)
            $table->string('kind', 24);
            $table->string('description', 255)->nullable();
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        // Money in (top-up) or out (withdrawal) that waits for a person or a payment provider to confirm.
        Schema::create('wallet_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // topup | withdraw
            $table->decimal('amount', 12, 2);
            $table->string('method', 20); // bank_transfer | gateway | test
            // The transfer number the member typed, or the payment provider's transaction id (unique, so a
            // provider calling twice can't credit twice).
            $table->string('reference', 120)->nullable();
            $table->string('gateway_ref', 120)->nullable()->unique();
            $table->text('details')->nullable(); // where to send a withdrawal (IBAN, wallet number, name)
            $table->string('status', 12)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'type', 'id']);
            $table->index(['user_id', 'id']);
        });

        Schema::table('market_listings', function (Blueprint $table) {
            $table->string('sale_type', 10)->default('fixed')->after('price'); // fixed | auction
        });

        Schema::create('auctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('start_price', 12, 2);
            $table->decimal('min_increment', 12, 2);
            $table->decimal('deposit', 12, 2);
            $table->decimal('current_price', 12, 2)->nullable();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('bids_count')->default(0);
            $table->timestamp('ends_at');
            // live → ended (with or without a winner) | cancelled (by the seller before any bid, or the admin)
            $table->string('status', 10)->default('live');
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('final_price', 12, 2)->nullable();
            $table->foreignId('market_order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'ends_at']);
        });

        Schema::create('auction_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->nullable();
            $table->index(['auction_id', 'id']);
        });

        Schema::create('auction_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('deposit', 12, 2);
            // held: on hold from the wallet; released: back to the member; disputed: the seller says the winner
            // didn't pay, the admin decides; forfeited: given to the seller.
            $table->string('status', 10)->default('held');
            $table->timestamps();
            $table->unique(['auction_id', 'user_id']);
            $table->index(['status', 'auction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_participants');
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
        Schema::table('market_listings', fn (Blueprint $table) => $table->dropColumn('sale_type'));
        Schema::dropIfExists('wallet_requests');
        Schema::dropIfExists('wallet_entries');
        Schema::dropIfExists('wallets');
    }
};
