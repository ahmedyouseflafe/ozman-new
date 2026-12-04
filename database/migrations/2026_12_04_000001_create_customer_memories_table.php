<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What Fulla remembers about a customer (their sizes, tastes, what they avoid, their usual…), and their switch for it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('fact', 200);
            $table->timestamps();
            $table->index(['user_id', 'kind']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('fulla_memory')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_memories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('fulla_memory');
        });
    }
};
