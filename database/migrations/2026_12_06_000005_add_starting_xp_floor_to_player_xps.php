<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('player_xps', function (Blueprint $table) {
            $table->unsignedBigInteger('starting_xp_floor')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('player_xps')->where('starting_xp_floor', '>', 0)->exists()) {
            throw new RuntimeException('Starting XP floors must be preserved before rolling back.');
        }
        Schema::table('player_xps', function (Blueprint $table) {
            $table->dropColumn('starting_xp_floor');
        });
    }
};
