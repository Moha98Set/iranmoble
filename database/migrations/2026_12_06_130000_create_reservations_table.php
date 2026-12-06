<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reservations become their own records: the applicant, the unit and the
 * stay. Incomes are the payments for a reservation and point to it, so one
 * stay can be paid in several parts (an extension paid later, say).
 *
 * The stay columns added to transactions earlier (unit_id, reserved_from,
 * reserved_until, may_extend) move here. Every income that had a stay gets a
 * reservation of its own, so no data is lost; those reservations have no
 * applicant details until someone fills them in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();

            // Applicant. Nullable at the database level only so reservations
            // carried over from older incomes fit; the form requires them.
            $table->string('applicant_name')->nullable();
            $table->string('applicant_mobile', 11)->nullable();
            $table->string('applicant_national_code', 10)->nullable();
            $table->unsignedTinyInteger('guests_count')->nullable();
            $table->text('notes')->nullable();

            // Stay. check_out is optional: an open stay runs as far as its
            // payments cover at the unit's floor price.
            $table->date('check_in');
            $table->date('check_out')->nullable();
            $table->boolean('may_extend')->default(false);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Occupancy lookups: which stays of a unit overlap some dates.
            $table->index(['unit_id', 'check_in', 'check_out']);
            $table->index('check_in');
            $table->index('applicant_mobile');
        });

        Schema::table('transactions', function (Blueprint $table) {
            // restrictOnDelete: a reservation with payments cannot be removed
            // from the database for good; soft deleting it is still allowed.
            $table->foreignId('reservation_id')
                ->nullable()
                ->after('bank_account_id')
                ->constrained()
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        $this->moveStaysToReservations();

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['unit_id']);
            $table->dropIndex(['unit_id', 'type', 'occurred_at']);
            $table->dropIndex(['unit_id', 'reserved_from', 'reserved_until']);
            $table->dropColumn(['unit_id', 'reserved_from', 'reserved_until', 'may_extend']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->after('bank_account_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->date('reserved_from')->nullable()->after('unit_id');
            $table->date('reserved_until')->nullable()->after('reserved_from');
            $table->boolean('may_extend')->default(false)->after('reserved_until');
            $table->index(['unit_id', 'type', 'occurred_at']);
            $table->index(['unit_id', 'reserved_from', 'reserved_until']);
        });

        // Each payment takes its reservation's stay back.
        DB::table('transactions')
            ->join('reservations', 'reservations.id', '=', 'transactions.reservation_id')
            ->update([
                'transactions.unit_id' => DB::raw('reservations.unit_id'),
                'transactions.reserved_from' => DB::raw('reservations.check_in'),
                'transactions.reserved_until' => DB::raw('reservations.check_out'),
                'transactions.may_extend' => DB::raw('reservations.may_extend'),
            ]);

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_id');
        });

        Schema::dropIfExists('reservations');
    }

    private function moveStaysToReservations(): void
    {
        DB::table('transactions')
            ->where('type', 'income')
            ->whereNotNull('unit_id')
            ->whereNotNull('reserved_from')
            ->orderBy('id')
            ->each(function (object $income): void {
                $reservationId = DB::table('reservations')->insertGetId([
                    'unit_id' => $income->unit_id,
                    'check_in' => $income->reserved_from,
                    'check_out' => $income->reserved_until,
                    'may_extend' => $income->may_extend,
                    'created_by' => $income->created_by,
                    'created_at' => $income->created_at,
                    'updated_at' => $income->updated_at,
                    'deleted_at' => $income->deleted_at,
                ]);

                DB::table('transactions')->where('id', $income->id)->update(['reservation_id' => $reservationId]);
            });
    }
};
