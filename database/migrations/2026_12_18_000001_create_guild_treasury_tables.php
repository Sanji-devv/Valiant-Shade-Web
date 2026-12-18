<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lonca kasa defteri ("Muhasebe Track" sayfasının sitedeki karşılığı).
 *
 * - guild_treasury_entries: görevler (amount_sp = gelir, expense_sp = gider), lonca geliri, lonca gideri,
 *   kahraman cashout'ları; notes = sheet'teki hücre notları ya da sitede eklenen not.
 * - guild_treasury_upkeep_periods: sheet'teki "Günlük" gider; her gün kasadan düşen tutar. Satırlarda
 *   "ranks" varsa adet Player XP Tracker'daki rütbelerden sayılır (sheet'teki COUNTIF gibi).
 *   Oranlar değiştiğinde eski dönem kapanır, yenisi açılır; böylece geçmiş yeniden hesaplanmaz.
 * - guild_treasury_dues: sheet'teki "Kayıtsız" listesi (yapılacak ödemeler).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guild_treasury_entries', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7);
            $table->date('entry_date')->nullable();
            $table->string('kind', 32);
            $table->decimal('amount_sp', 16, 2);
            $table->decimal('expense_sp', 16, 2)->default(0);
            $table->string('description', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('quest_id')->nullable()->constrained('quests')->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->boolean('is_paid')->default(true);
            $table->string('source', 32)->default('manual');
            $table->string('source_ref', 64)->nullable()->unique();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['period', 'kind']);
            $table->index('kind');
        });

        Schema::create('guild_treasury_upkeep_periods', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('multiplier', 6, 3)->default(0.8);
            $table->json('lines');
            $table->decimal('daily_sp', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('starts_on');
        });

        Schema::create('guild_treasury_dues', function (Blueprint $table) {
            $table->id();
            $table->string('character_name');
            $table->string('player_name')->nullable();
            $table->decimal('amount_sp', 12, 2)->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->string('source', 32)->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_treasury_dues');
        Schema::dropIfExists('guild_treasury_upkeep_periods');
        Schema::dropIfExists('guild_treasury_entries');
    }
};
