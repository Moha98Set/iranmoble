<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The stay an income pays for: check-in and check-out dates. The number of
 * nights and the per-night price are derived from these and the amount, so
 * they are not stored.
 *
 * Nullable because expenses have no stay, and incomes recorded before this
 * column existed have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->date('reserved_from')->nullable()->after('unit_id');
            $table->date('reserved_until')->nullable()->after('reserved_from');

            // Occupancy questions are "which stays of this unit overlap
            // these dates", so the unit leads the index.
            $table->index(['unit_id', 'reserved_from', 'reserved_until']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['unit_id', 'reserved_from', 'reserved_until']);
            $table->dropColumn(['reserved_from', 'reserved_until']);
        });
    }
};
