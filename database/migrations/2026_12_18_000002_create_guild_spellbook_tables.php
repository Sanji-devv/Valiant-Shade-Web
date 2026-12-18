<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lonca Büyü Kitabı ("Lonca Spellbook" sayfası).
 *
 * guild_spells: kitaptaki büyüler; önerilen büyü onaylanana kadar "pending" kalır ve listede görünmez.
 * guild_spell_requests: ekleme önerileri ve öğrenme istekleri; adminler ve Bailiff'ler karar verir.
 * Öğrenme onayında yalnızca kayıt tutulur, kimsenin parası düşülmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guild_spells', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('level');
            $table->string('status', 16)->default('approved');
            $table->text('notes')->nullable();
            $table->string('source', 32)->default('manual');
            $table->foreignId('added_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'level']);
            $table->index('name');
        });

        Schema::create('guild_spell_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 8);
            $table->foreignId('guild_spell_id')->constrained('guild_spells')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->string('character_name')->nullable();
            $table->decimal('cost_gp', 10, 2)->default(0);
            $table->text('message')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_spell_requests');
        Schema::dropIfExists('guild_spells');
    }
};
