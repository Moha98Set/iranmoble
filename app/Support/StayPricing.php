<?php

namespace App\Support;

use App\Models\Unit;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Arithmetic for a paid stay: nights between check-in and check-out, the
 * per-night price, and the unit's floor price for that many nights.
 *
 * Shared by the income form (live hints), the save-time warning and the
 * incomes table, so all three always agree.
 */
class StayPricing
{
    /**
     * Nights between check-in and check-out: the 1st to the 3rd is 2 nights.
     * Null while either date is missing or the range is not forward.
     */
    public static function nights(CarbonInterface|string|null $from, CarbonInterface|string|null $until): ?int
    {
        if (blank($from) || blank($until)) {
            return null;
        }

        $nights = (int) Carbon::parse($from)->startOfDay()->diffInDays(Carbon::parse($until)->startOfDay(), false);

        return $nights > 0 ? $nights : null;
    }

    /**
     * Amount typed into a form field, which may hold Persian digits or
     * thousands separators. Null when nothing usable was entered.
     */
    public static function amount(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $digits = Digits::onlyNumbers((string) $value);

        return $digits === '' ? null : (int) $digits;
    }

    /**
     * Rounded down to the whole Toman, like every other money value here.
     */
    public static function perNight(?int $amount, ?int $nights): ?int
    {
        if ($amount === null || ! $nights) {
            return null;
        }

        return intdiv($amount, $nights);
    }

    /**
     * The least the stay should cost: the unit's base (per-night) price times
     * the nights. With no dates yet, one night's floor.
     */
    public static function floorTotal(?Unit $unit, ?int $nights): ?int
    {
        if (! $unit?->base_price) {
            return null;
        }

        return $unit->base_price * max(1, (int) $nights);
    }

    /**
     * True when the amount is under the floor. With no check-out date yet the
     * stay is at least one night, so the amount is checked against one
     * night's floor. Below the floor is allowed — this only drives warnings.
     */
    public static function isBelowFloor(?int $amount, ?Unit $unit, ?int $nights): bool
    {
        $floor = self::floorTotal($unit, $nights);

        return $amount !== null && $floor !== null && $amount < $floor;
    }

    /**
     * For an open stay (no check-out date): whole nights the amount pays for
     * at the unit's floor price. Null when that cannot be worked out.
     */
    public static function nightsCovered(?int $amount, ?Unit $unit): ?int
    {
        if ($amount === null || ! $unit?->base_price) {
            return null;
        }

        return intdiv($amount, $unit->base_price);
    }

    public static function toman(?int $value): string
    {
        return number_format((int) $value).' تومان';
    }
}
