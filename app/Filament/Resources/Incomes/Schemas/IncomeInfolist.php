<?php

namespace App\Filament\Resources\Incomes\Schemas;

use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Income;
use App\Support\Jalali;
use App\Support\StayPricing;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Read-only view of one payment and the reservation it was for.
 */
class IncomeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('رزرو')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('reservation.applicant_name')
                            ->label('متقاضی')
                            ->state(fn (Income $record): ?string => $record->reservation?->applicantLabel())
                            ->url(fn (Income $record): ?string => $record->reservation && ReservationResource::canView($record->reservation)
                                ? ReservationResource::getUrl('view', ['record' => $record->reservation])
                                : null)
                            ->color('primary')
                            ->placeholder('—'),

                        TextEntry::make('reservation.unit.unit_number')
                            ->label('واحد')
                            ->formatStateUsing(fn ($state, Income $record): string => $record->reservation?->unit?->full_title ?? '—')
                            ->placeholder('—'),

                        TextEntry::make('stay')
                            ->label('اقامت')
                            ->state(fn (Income $record): ?string => ($r = $record->reservation)
                                ? ($r->check_out
                                    ? Jalali::format($r->check_in).' تا '.Jalali::format($r->check_out).' ('.$r->nights().' شب)'
                                    : 'از '.Jalali::format($r->check_in).' (خروج نامشخص)')
                                : null)
                            ->placeholder('—'),
                    ]),

                Section::make('پرداخت')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('amount')
                            ->label('مبلغ')
                            ->formatStateUsing(fn ($state): string => StayPricing::toman((int) $state))
                            ->weight('bold')
                            ->color('success'),

                        TextEntry::make('occurred_at')
                            ->label('زمان ثبت')
                            ->jalaliDateTime(),

                        TextEntry::make('creator.name')
                            ->label('ثبت‌کننده')
                            ->placeholder('—'),

                        TextEntry::make('bankAccount.title')
                            ->label('حساب بانکی')
                            ->formatStateUsing(fn ($state, Income $record): string => $state
                                .($record->bankAccount?->bank_name ? ' — '.$record->bankAccount->bank_name : ''))
                            ->placeholder('—'),

                        IconEntry::make('receipt_path')
                            ->label('فیش')
                            ->state(fn (Income $record): bool => $record->hasReceipt())
                            ->boolean(),

                        TextEntry::make('description')
                            ->label('توضیحات')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
