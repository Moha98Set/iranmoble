<?php

namespace App\Filament\Forms;

use App\Models\Unit;
use App\Support\Jalali;
use App\Support\StayPricing;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A payment amount with the unit's floor price beside it.
 *
 * The stay is judged on its total: what was already paid towards the
 * reservation plus this amount. The hint turns into a warning when that
 * total is under the floor (base price per night times the nights, or one
 * night when there is no check-out yet). Saving is still allowed; the pages
 * warn again afterwards.
 *
 * $context(Get, ?Model) returns:
 *   unit      the unit, or null while none is chosen
 *   nights    nights of the stay, or null with no check-out
 *   paid      already paid towards the reservation, excluding this payment
 *   check_in  Y-m-d, to say how far an open stay reaches
 */
class PaymentAmountField
{
    public static function make(string $label, Closure $context): TextInput
    {
        $state = function (Get $get, ?Model $record) use ($context): array {
            $ctx = $context($get, $record);
            $amount = StayPricing::amount($get('amount'));

            return [
                'unit' => $ctx['unit'] ?? null,
                'nights' => $ctx['nights'] ?? null,
                'paid' => (int) ($ctx['paid'] ?? 0),
                'check_in' => $ctx['check_in'] ?? null,
                'amount' => $amount,
                'total' => $amount === null ? null : (int) ($ctx['paid'] ?? 0) + $amount,
            ];
        };

        $below = function (Get $get, ?Model $record) use ($state): bool {
            $s = $state($get, $record);

            return StayPricing::isBelowFloor($s['total'], $s['unit'], $s['nights']);
        };

        return TextInput::make('amount')
            ->label($label)
            ->required()
            ->numeric()
            ->minValue(0)
            ->suffix('تومان')
            ->live(onBlur: true)
            ->hint(function (Get $get, ?Model $record) use ($state, $below): ?string {
                $s = $state($get, $record);
                /** @var Unit|null $unit */
                $unit = $s['unit'];

                if (! $unit?->base_price) {
                    return $unit ? 'کف قیمت برای این واحد تعیین نشده' : null;
                }

                $note = 'کف قیمت: '.StayPricing::toman($unit->base_price).' هر شب';

                if ($s['nights']) {
                    $note .= ' — حداقل برای '.$s['nights'].' شب: '.StayPricing::toman(StayPricing::floorTotal($unit, $s['nights']));
                }

                return $below($get, $record) ? 'کمتر از کف قیمت! '.$note : $note;
            })
            ->hintIcon(fn (Get $get, ?Model $record): string => $below($get, $record)
                ? 'heroicon-m-exclamation-triangle'
                : 'heroicon-m-information-circle')
            ->hintColor(fn (Get $get, ?Model $record): string => $below($get, $record) ? 'danger' : 'gray')
            ->helperText(function (Get $get, ?Model $record) use ($state): string {
                $s = $state($get, $record);
                $prefix = $s['paid'] > 0 ? 'پیش‌تر '.StayPricing::toman($s['paid']).' پرداخت شده. ' : '';

                if (($perNight = StayPricing::perNight($s['total'], $s['nights'])) !== null) {
                    return $prefix.'جمع '.$s['nights'].' شب × هر شب '.StayPricing::toman($perNight);
                }

                if (($covered = StayPricing::nightsCovered($s['total'], $s['unit'])) !== null && $covered > 0) {
                    $text = $prefix.'جمع پرداخت‌ها با کف قیمت، '.$covered.' شب را پوشش می‌دهد';

                    if (filled($s['check_in'])) {
                        $text .= ' (تا '.Jalali::format(Carbon::parse($s['check_in'])->addDays($covered)).')';
                    }

                    return $text.'.';
                }

                return $prefix ?: 'مبلغ این پرداخت.';
            });
    }
}
