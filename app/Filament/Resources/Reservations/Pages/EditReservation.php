<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Concerns\WarnsBelowFloorPrice;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Reservation;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditReservation extends EditRecord
{
    use WarnsBelowFloorPrice;

    protected static string $resource = ReservationResource::class;

    protected function afterSave(): void
    {
        $this->warnIfBelowFloorPrice($this->getRecord()->refresh());
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('گزارش')->color('gray'),
            DeleteAction::make()->label('حذف'),
            // A reservation with payments is kept for the books; the database
            // refuses to remove it for good anyway.
            ForceDeleteAction::make()
                ->visible(fn (Reservation $record): bool => $record->trashed() && ! $record->payments()->exists()),
            RestoreAction::make()->label('بازگردانی'),
        ];
    }
}
