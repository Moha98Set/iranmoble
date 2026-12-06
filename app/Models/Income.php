<?php

namespace App\Models;

use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Income rows of the transactions table. The global scope keeps expenses out
 * of every query, and the creating hook stamps the type so no caller has to
 * remember it.
 */
class Income extends Transaction
{
    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('income', fn (Builder $query) => $query->where('transactions.type', TransactionType::Income));

        static::creating(function (self $income): void {
            $income->type = TransactionType::Income;

            // The income form has no date field: an income is dated the
            // moment it is recorded, down to the minute.
            $income->occurred_at ??= now();
        });

        /*
         * The income form has no "subject" field. The column is still filled
         * — it is the record's title in search, notifications and the
         * activity log — from the reservation, and kept in step with it.
         */
        static::saving(function (self $income): void {
            if ($income->reservation_id && ($income->isDirty('reservation_id') || blank($income->subject))) {
                $reservation = Reservation::withTrashed()->with('unit.building.branch')->find($income->reservation_id);

                if ($reservation) {
                    $income->subject = 'اجاره '.$reservation->unit?->full_title.' — '.$reservation->applicantLabel();
                }
            }

            $income->subject = filled($income->subject) ? $income->subject : 'درآمد';
        });
    }
}
