<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the customer pays for delivery on this order (part of its total), and whether it goes in or out of the shop's town. */
    public function up(): void
    {
        Schema::table('front_orders', function (Blueprint $table) {
            $table->decimal('delivery_fee', 8, 2)->default(0);
            $table->string('delivery_zone', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('front_orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_fee', 'delivery_zone']);
        });
    }
};
