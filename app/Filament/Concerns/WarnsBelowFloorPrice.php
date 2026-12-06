<?php

namespace App\Filament\Concerns;

use App\Models\Reservation;
use App\Support\StayPricing;
use Filament\Notifications\Notification;

/**
 * A reservation paid below its unit's floor price is saved anyway —
 * sometimes a discount is deliberate — but the operator gets a warning that
 * stays on screen until dismissed. Judged on the total of all its payments.
 */
trait WarnsBelowFloorPrice
{
    protected function warnIfBelowFloorPrice(?Reservation $reservation): void
    {
        if (! $reservation) {
            return;
        }

        $reservation->loadMissing('unit');

        if (! $reservation->isBelowFloor()) {
            return;
        }

        $nights = $reservation->nights();
        $paid = $reservation->paidTotal();
        $floorPerNight = StayPricing::toman($reservation->unit->base_price).' هر شب';

        $body = $nights
            ? sprintf(
                'جمع پرداخت‌های این رزرو %s برای %d شب است (هر شب %s). کف قیمت این واحد %s است، یعنی حداقل %s.',
                StayPricing::toman($paid),
                $nights,
                StayPricing::toman($reservation->perNightAmount()),
                $floorPerNight,
                StayPricing::toman(StayPricing::floorTotal($reservation->unit, $nights)),
            )
            : sprintf(
                'جمع پرداخت‌های این رزرو %s است و حتی یک شب را پوشش نمی‌دهد. کف قیمت این واحد %s است.',
                StayPricing::toman($paid),
                $floorPerNight,
            );

        Notification::make()
            ->warning()
            ->title('مبلغ رزرو کمتر از کف قیمت واحد است')
            ->body($body)
            ->persistent()
            ->send();
    }
}
