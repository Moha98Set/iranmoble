<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - occurred_at keeps the time as well as the date. For incomes it is set
 *   automatically to the moment the reservation was recorded; expenses keep
 *   picking a date by hand (stored at 00:00). Existing values keep their day.
 * - may_extend marks a stay that is paid for now but may run on past its
 *   check-out date (or has no check-out date yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dateTime('occurred_at')->change();
            $table->boolean('may_extend')->default(false)->after('reserved_until');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('may_extend');
            $table->date('occurred_at')->change();
        });
    }
};
