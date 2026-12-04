<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fulla learns from her own chats: moments worth learning from (signals) become lessons. Synonyms she found herself
 * apply on their own; rules and answers wait for Ozman's team. No customer is stored with a signal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulla_signals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // found_after_miss | thumbs_up | thumbs_down | correction | gap
            $table->string('text', 300);
            $table->string('detail', 600)->nullable();
            $table->foreignId('assistant_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('surface', 8)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['kind', 'created_at']);
            $table->index('processed_at');
        });

        Schema::create('fulla_lessons', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12); // synonym | rule | faq
            $table->string('trigger', 160)->nullable(); // synonym: the word that found nothing; faq: the question
            $table->string('body', 600)->nullable(); // synonym: the word that worked; rule: the rule; faq: the answer
            $table->string('status', 12)->default('proposed'); // proposed | active | rejected
            $table->string('source', 8)->default('auto'); // auto | ai | admin
            $table->unsignedInteger('seen')->default(1);
            $table->string('why', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'status']);
        });

        Schema::table('assistant_messages', function (Blueprint $table) {
            $table->tinyInteger('rating')->nullable(); // 1 👍, -1 👎, from the customer
        });
    }

    public function down(): void
    {
        Schema::table('assistant_messages', fn (Blueprint $table) => $table->dropColumn('rating'));
        Schema::dropIfExists('fulla_lessons');
        Schema::dropIfExists('fulla_signals');
    }
};
