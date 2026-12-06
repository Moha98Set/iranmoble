<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Concerns\WarnsBelowFloorPrice;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Reservation;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateReservation extends CreateRecord
{
    use WarnsBelowFloorPrice;

    protected static string $resource = ReservationResource::class;

    /**
     * The reservation and its first payment are saved together, or neither.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $payment = Arr::pull($data, 'payment', []);

        return DB::transaction(function () use ($data, $payment): Reservation {
            $reservation = Reservation::create($data);

            if (($payment['record_payment'] ?? false) && filled($payment['amount'] ?? null)) {
                $reservation->payments()->create(
                    Arr::only($payment, ['amount', 'bank_account_id', 'receipt_path', 'description'])
                );
            }

            return $reservation;
        });
    }

    protected function afterCreate(): void
    {
        $this->warnIfBelowFloorPrice($this->getRecord()->refresh());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
