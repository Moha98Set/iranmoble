<?php

namespace App\Filament\Resources\Reservations\Schemas;

use App\Filament\Forms\PaymentAmountField;
use App\Filament\Forms\UnitPicker;
use App\Filament\Resources\Transactions\TransactionSchema;
use App\Models\Reservation;
use App\Rules\IranianMobile;
use App\Rules\NationalCode;
use App\Support\Digits;
use App\Support\Jalali;
use App\Support\StayPricing;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReservationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                UnitPicker::section('رزرو برای کدام واحد است.'),

                self::staySection(),

                self::applicantSection(),

                self::firstPaymentSection(),
            ]);
    }

    /**
     * Check-in is required, check-out optional. Overlap with another live
     * reservation of the same unit is shown as a warning, not blocked: open
     * stays only have an estimated end, and staff may be fixing a mistake.
     */
    protected static function staySection(): Section
    {
        return Section::make('اقامت')
            ->columns(2)
            ->schema([
                DatePicker::make('check_in')
                    ->label('تاریخ ورود')
                    ->required()
                    ->jalali()
                    ->live(),

                DatePicker::make('check_out')
                    ->label('تاریخ خروج')
                    ->jalali()
                    ->live()
                    ->after('check_in')
                    ->validationMessages([
                        'after' => 'تاریخ خروج باید بعد از تاریخ ورود باشد.',
                    ])
                    ->helperText(fn (Get $get): string => ($nights = StayPricing::nights($get('check_in'), $get('check_out')))
                        ? $nights.' شب'
                        : 'اختیاری. اگر هنوز معلوم نیست، خالی بگذارید.'),

                Toggle::make('may_extend')
                    ->label('امکان تمدید رزرو')
                    ->helperText('مهمان ممکن است اقامتش را بیشتر از این ادامه دهد.')
                    ->default(false),

                Callout::make('این واحد در این تاریخ‌ها رزرو دیگری دارد')
                    ->danger()
                    ->visible(fn (Get $get, ?Model $record): bool => self::overlaps($get, $record)->isNotEmpty())
                    ->description(fn (Get $get, ?Model $record): string => self::overlaps($get, $record)
                        ->map(fn (Reservation $r): string => $r->applicantLabel().' ('.Jalali::format($r->check_in).' تا '.Jalali::format($r->occupiedUntil()).')')
                        ->implode('، ').'. ثبت مجاز است، ولی تاریخ‌ها را بررسی کنید.')
                    ->columnSpanFull(),
            ]);
    }

    protected static function applicantSection(): Section
    {
        return Section::make('متقاضی')
            ->columns(2)
            ->schema([
                TextInput::make('applicant_name')
                    ->label('نام و نام خانوادگی')
                    ->required()
                    ->maxLength(255),

                TextInput::make('applicant_mobile')
                    ->label('موبایل')
                    ->required()
                    ->tel()
                    ->rule(new IranianMobile)
                    ->dehydrateStateUsing(fn (?string $state): ?string => IranianMobile::normalise($state))
                    ->placeholder('09123456789')
                    ->extraInputAttributes(['dir' => 'ltr']),

                TextInput::make('applicant_national_code')
                    ->label('کد ملی')
                    ->rule(new NationalCode)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Digits::onlyNumbers($state) : null)
                    ->extraInputAttributes(['dir' => 'ltr']),

                TextInput::make('guests_count')
                    ->label('تعداد نفرات')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(50)
                    ->suffix('نفر')
                    ->live(onBlur: true)
                    // Over capacity is allowed (an extra bed, a child) but flagged.
                    ->hint(function (Get $get): ?string {
                        $capacity = UnitPicker::find($get('unit_id'))?->capacity;

                        if (! $capacity) {
                            return null;
                        }

                        return (int) $get('guests_count') > $capacity
                            ? 'بیشتر از ظرفیت واحد ('.$capacity.' نفر)!'
                            : 'ظرفیت واحد: '.$capacity.' نفر';
                    })
                    ->hintColor(fn (Get $get): string => ($capacity = UnitPicker::find($get('unit_id'))?->capacity) && (int) $get('guests_count') > $capacity
                        ? 'danger'
                        : 'gray'),

                Textarea::make('notes')
                    ->label('یادداشت')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Only when creating: the first payment, saved as an income linked to
     * the new reservation. Later payments are added from the reservation's
     * edit page (payments list) or from the incomes resource.
     */
    protected static function firstPaymentSection(): Group
    {
        return Group::make()
            ->statePath('payment')
            ->visibleOn('create')
            ->schema([
                Section::make('پرداخت')
                    ->columns(2)
                    ->schema([
                        Toggle::make('record_payment')
                            ->label('ثبت پرداخت همراه با رزرو')
                            ->default(true)
                            ->live()
                            ->columnSpanFull(),

                        PaymentAmountField::make('مبلغ پرداخت', fn (Get $get): array => [
                            'unit' => UnitPicker::find($get('../unit_id')),
                            'nights' => StayPricing::nights($get('../check_in'), $get('../check_out')),
                            'paid' => 0,
                            'check_in' => $get('../check_in'),
                        ])
                            ->required(fn (Get $get): bool => (bool) $get('record_payment'))
                            ->visible(fn (Get $get): bool => (bool) $get('record_payment')),

                        TransactionSchema::bankAccountField()
                            ->required(fn (Get $get): bool => (bool) $get('record_payment'))
                            ->visible(fn (Get $get): bool => (bool) $get('record_payment')),
                    ]),

                TransactionSchema::receiptSection()
                    ->visible(fn (Get $get): bool => (bool) $get('record_payment')),
            ]);
    }

    /**
     * @return Collection<int, Reservation>
     */
    protected static function overlaps(Get $get, ?Model $record): Collection
    {
        if (blank($get('unit_id')) || blank($get('check_in'))) {
            return collect();
        }

        try {
            $checkIn = Carbon::parse($get('check_in'))->startOfDay();
            $checkOut = filled($get('check_out')) ? Carbon::parse($get('check_out'))->startOfDay() : null;
        } catch (\Throwable) {
            return collect();
        }

        return Reservation::overlapping((int) $get('unit_id'), $checkIn, $checkOut, $record?->getKey());
    }
}
