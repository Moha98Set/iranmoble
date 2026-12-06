<?php

namespace App\Filament\Resources\Reservations\Schemas;

use App\Filament\Resources\Incomes\IncomeResource;
use App\Models\Income;
use App\Models\Reservation;
use App\Support\Jalali;
use App\Support\StayPricing;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The reservation report: read-only. The calendar and the occupancy report
 * link here. Editing lives on the edit page of «مدیریت رزروها».
 */
class ReservationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('متقاضی')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('applicant_name')
                            ->label('نام')
                            ->state(fn (Reservation $record): string => $record->applicantLabel())
                            ->weight('bold'),

                        TextEntry::make('applicant_mobile')
                            ->label('موبایل')
                            ->url(fn (?string $state): ?string => $state ? 'tel:'.$state : null)
                            ->placeholder('—'),

                        TextEntry::make('applicant_national_code')
                            ->label('کد ملی')
                            ->placeholder('—'),

                        TextEntry::make('guests_count')
                            ->label('تعداد نفرات')
                            ->suffix(' نفر')
                            ->helperText(fn (Reservation $record): ?string => $record->unit?->capacity && $record->guests_count > $record->unit->capacity
                                ? 'بیشتر از ظرفیت واحد ('.$record->unit->capacity.' نفر)'
                                : null)
                            ->placeholder('—'),

                        TextEntry::make('notes')
                            ->label('یادداشت')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),

                Section::make('واحد و اقامت')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('unit.unit_number')
                            ->label('واحد')
                            ->state(fn (Reservation $record): ?string => $record->unit?->full_title)
                            ->columnSpan(2),

                        TextEntry::make('status')
                            ->label('وضعیت')
                            ->state(fn (Reservation $record): string => Reservation::STATUSES[$record->status()]['label'])
                            ->color(fn (Reservation $record): string => Reservation::STATUSES[$record->status()]['color'])
                            ->badge(),

                        IconEntry::make('may_extend')
                            ->label('امکان تمدید')
                            ->boolean(),

                        TextEntry::make('check_in')
                            ->label('تاریخ ورود')
                            ->jalaliDate(),

                        TextEntry::make('check_out')
                            ->label('تاریخ خروج')
                            ->jalaliDate()
                            ->placeholder('نامشخص')
                            ->helperText(fn (Reservation $record): ?string => $record->isOpenEnded() && $record->occupiedUntil()
                                ? 'تخمین با کف قیمت: '.Jalali::format($record->occupiedUntil())
                                : null),

                        TextEntry::make('nights')
                            ->label('تعداد شب')
                            ->state(fn (Reservation $record): ?string => match (true) {
                                $record->nights() !== null => $record->nights().' شب',
                                (bool) $record->nightsCovered() => 'حدود '.$record->nightsCovered().' شب (با کف قیمت)',
                                default => null,
                            })
                            ->placeholder('—'),

                        TextEntry::make('creator.name')
                            ->label('ثبت‌کننده')
                            ->helperText(fn (Reservation $record): ?string => Jalali::format($record->created_at, Jalali::DATETIME_FORMAT))
                            ->placeholder('—'),
                    ]),

                Section::make('مالی')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('paid_total')
                            ->label('جمع پرداخت‌ها')
                            ->state(fn (Reservation $record): string => StayPricing::toman($record->paidTotal()))
                            ->weight('bold')
                            ->color('success'),

                        TextEntry::make('per_night')
                            ->label('هر شب')
                            ->state(fn (Reservation $record): ?string => $record->perNightAmount() !== null
                                ? StayPricing::toman($record->perNightAmount())
                                : null)
                            ->placeholder('—'),

                        TextEntry::make('unit.base_price')
                            ->label('کف قیمت واحد')
                            ->formatStateUsing(fn ($state): string => StayPricing::toman((int) $state).' هر شب')
                            ->placeholder('تعیین نشده'),

                        TextEntry::make('floor_check')
                            ->label('مقایسه با کف قیمت')
                            ->state(fn (Reservation $record): ?string => match (true) {
                                ! $record->unit?->base_price => null,
                                $record->isBelowFloor() => 'کمتر از کف (حداقل '
                                    .StayPricing::toman(StayPricing::floorTotal($record->unit, $record->nights())).')',
                                default => 'برابر یا بیشتر از کف',
                            })
                            ->badge()
                            ->color(fn (Reservation $record): string => $record->isBelowFloor() ? 'danger' : 'success')
                            ->placeholder('—'),
                    ]),

                Section::make('پرداخت‌ها')
                    ->schema([
                        RepeatableEntry::make('payments')
                            ->hiddenLabel()
                            ->columns(4)
                            ->placeholder('پرداختی ثبت نشده است.')
                            ->schema([
                                TextEntry::make('occurred_at')
                                    ->label('زمان')
                                    ->jalaliDateTime(),

                                TextEntry::make('amount')
                                    ->label('مبلغ')
                                    ->formatStateUsing(fn ($state): string => StayPricing::toman((int) $state))
                                    ->url(fn (Income $record): ?string => IncomeResource::canView($record)
                                        ? IncomeResource::getUrl('view', ['record' => $record])
                                        : null)
                                    ->color('primary'),

                                TextEntry::make('bankAccount.title')
                                    ->label('حساب')
                                    ->placeholder('—'),

                                IconEntry::make('receipt_path')
                                    ->label('فیش')
                                    ->state(fn (Income $record): bool => $record->hasReceipt())
                                    ->boolean(),
                            ]),
                    ]),
            ]);
    }
}
