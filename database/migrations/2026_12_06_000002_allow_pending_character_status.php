<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE characters DROP CONSTRAINT IF EXISTS characters_status_check');
        DB::statement("ALTER TABLE characters ADD CONSTRAINT characters_status_check CHECK (status IN ('PENDING', 'ACTIVE', 'INACTIVE', 'TRAVELER', 'KIA', 'MIA'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        if (DB::table('characters')->where('status', 'PENDING')->exists()) {
            throw new RuntimeException('Pending characters must be resolved before rolling back this migration.');
        }

        DB::statement('ALTER TABLE characters DROP CONSTRAINT IF EXISTS characters_status_check');
        DB::statement("ALTER TABLE characters ADD CONSTRAINT characters_status_check CHECK (status IN ('ACTIVE', 'INACTIVE', 'TRAVELER', 'KIA', 'MIA'))");
    }
};
