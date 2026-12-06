<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->foreignId('inheritance_predecessor_id')->nullable()->unique()
                ->constrained('characters')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('characters')->whereNotNull('inheritance_predecessor_id')->exists()) {
            throw new RuntimeException('Remove inheritance links before rolling back this migration.');
        }
        Schema::table('characters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inheritance_predecessor_id');
        });
    }
};
