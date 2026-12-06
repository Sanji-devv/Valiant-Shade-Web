<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_profiles', function (Blueprint $table): void {
            $table->dropUnique(['character_name']);
        });
        DB::statement('CREATE UNIQUE INDEX character_profiles_active_name_unique ON character_profiles (character_name) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        $duplicates = DB::table('character_profiles')->select('character_name')
            ->groupBy('character_name')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Duplicate archived profiles must be resolved before rolling back this migration.');
        }
        DB::statement('DROP INDEX character_profiles_active_name_unique');
        Schema::table('character_profiles', function (Blueprint $table): void {
            $table->unique('character_name');
        });
    }
};
