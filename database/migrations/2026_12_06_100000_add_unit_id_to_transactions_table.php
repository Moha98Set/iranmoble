<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ties a transaction to the unit it belongs to. Only the unit is stored:
 * building and branch follow from it, so they can never disagree.
 *
 * Nullable because expenses are not always about one unit, and incomes
 * recorded before this column existed have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('unit_id')
                ->nullable()
                ->after('bank_account_id')
                ->constrained()
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            // Per-unit income reports filter on unit, then type and date.
            $table->index(['unit_id', 'type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['unit_id']);
            $table->dropIndex(['unit_id', 'type', 'occurred_at']);
            $table->dropColumn('unit_id');
        });
    }
};
