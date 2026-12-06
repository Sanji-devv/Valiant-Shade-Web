<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['characters', 'player_xps'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->integer('xp_rounding_adjustment')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['characters', 'player_xps'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('xp_rounding_adjustment');
            });
        }
    }
};
