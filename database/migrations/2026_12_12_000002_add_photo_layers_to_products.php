<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A meal's photo cut into its parts (one picture each), so a shop look can put the real meal together on screen. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('photo_layers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('photo_layers');
        });
    }
};
