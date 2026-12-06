<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * The reservation report: read-only, no header actions. Editing is on the
 * edit page, reached from the reservations list.
 */
class ViewReservation extends ViewRecord
{
    protected static string $resource = ReservationResource::class;

    public function getTitle(): string
    {
        return 'گزارش رزرو';
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->title();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
