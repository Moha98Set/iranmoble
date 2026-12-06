<?php

namespace App\Filament\Resources\Transactions;

use App\Filament\Forms\PaymentAmountField;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Building;
use App\Models\Reservation;
use App\Support\Jalali;
use App\Support\StayPricing;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Income and expense use the same fields and the same columns, so the shape
 * lives here once. Each resource passes its own wording.
 *
 * An income is a payment towards a reservation: its form picks the
 * reservation (unit, dates and applicant live there) instead of a subject
 * and a date.
 */
class TransactionSchema
{
    public const RECEIPT_DISK = 'local';

    public const RECEIPT_DIRECTORY = 'receipts';

    public static function form(Schema $schema, string $amountLabel, string $subjectPlaceholder, bool $forIncome = false): Schema
    {
        return $schema
            ->components([
                ...($forIncome ? [self::reservationSection()] : []),

                Section::make('اطلاعات اصلی')
                    ->columns(2)
                    ->schema([
                        $forIncome
                            ? self::incomeAmountField($amountLabel)
                            : TextInput::make('amount')
                                ->label($amountLabel)
                                ->required()
                                ->numeric()
                                ->minValue(0)
                                ->suffix('تومان'),

                        /*
                         * Incomes have no date or subject field: the model
                         * stamps the time of recording and builds the subject
                         * from the reservation. Leaving the fields out (rather
                         * than hiding them) means a request cannot set them.
                         */
                        ...($forIncome ? [] : [
                            DatePicker::make('occurred_at')
                                ->label('تاریخ')
                                ->required()
                                ->default(now())
                                ->jalali(),
                        ]),

                        self::bankAccountField(),

                        ...($forIncome ? [] : [
                            TextInput::make('subject')
                                ->label('بابت')
                                ->required()
                                ->maxLength(255)
                                ->placeholder($subjectPlaceholder),
                        ]),
                    ]),

                self::receiptSection(),
            ]);
    }

    /**
     * Payment fields alone, for the payments list inside a reservation.
     *
     * @return array<Component>
     */
    public static function paymentComponents(\Closure $reservation): array
    {
        return [
            Section::make()
                ->columns(2)
                ->schema([
                    PaymentAmountField::make('مبلغ پرداخت', function (Get $get, ?Model $record) use ($reservation): array {
                        /** @var Reservation|null $res */
                        $res = $reservation();

                        return self::reservationContext($res, $record);
                    }),

                    self::bankAccountField(),
                ]),

            self::receiptSection(),
        ];
    }

    public static function bankAccountField(): Select
    {
        return Select::make('bank_account_id')
            ->label('حساب بانکی')
            ->required()
            ->searchable()
            ->preload()
            ->options(fn (): array => BankAccount::query()
                ->where('is_active', true)
                ->orderBy('title')
                ->get()
                ->mapWithKeys(fn (BankAccount $a): array => [
                    $a->getKey() => $a->title.' — '.$a->bank_name,
                ])
                ->all());
    }

    public static function receiptSection(): Section
    {
        return Section::make('فیش و توضیحات')
            ->schema([
                FileUpload::make('receipt_path')
                    ->label('فیش')
                    ->disk(self::RECEIPT_DISK)
                    ->directory(self::RECEIPT_DIRECTORY)
                    ->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->maxSize(5120)
                    ->helperText('اختیاری. تصویر یا PDF، حداکثر ۵ مگابایت.')
                    ->columnSpanFull(),

                Textarea::make('description')
                    ->label('توضیحات')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Floor-price context for a payment on $reservation: what was paid before
     * (leaving out $record itself when editing it).
     *
     * @return array{unit: mixed, nights: ?int, paid: int, check_in: ?string}
     */
    public static function reservationContext(?Reservation $reservation, ?Model $record): array
    {
        if (! $reservation) {
            return ['unit' => null, 'nights' => null, 'paid' => 0, 'check_in' => null];
        }

        $paid = $reservation->payments()
            ->when($record?->getKey(), fn (Builder $q, $id) => $q->whereKeyNot($id))
            ->sum('amount');

        return [
            'unit' => $reservation->unit,
            'nights' => $reservation->nights(),
            'paid' => (int) $paid,
            'check_in' => $reservation->check_in?->toDateString(),
        ];
    }

    protected static function reservationSection(): Section
    {
        return Section::make('رزرو')
            ->description('این پرداخت برای کدام رزرو است. رزرو جدید را از «مدیریت رزروها» ثبت کنید.')
            ->schema([
                Select::make('reservation_id')
                    ->label('رزرو')
                    ->required()
                    ->searchable()
                    // Recent reservations up front; search reaches the rest.
                    ->options(fn (?Model $record): array => self::reservationOptions(
                        Reservation::query()
                            ->where(fn (Builder $q) => $q
                                ->where('check_in', '>=', today()->subDays(60))
                                ->orWhereKey($record?->reservation_id))
                            ->latest('check_in')
                            ->limit(50)
                    ))
                    ->getSearchResultsUsing(fn (string $search): array => self::reservationOptions(
                        Reservation::query()
                            ->where(fn (Builder $q) => $q
                                ->where('applicant_name', 'like', "%{$search}%")
                                ->orWhere('applicant_mobile', 'like', "%{$search}%")
                                ->orWhereHas('unit', fn (Builder $u) => $u->where('unit_number', 'like', "%{$search}%"))
                                ->orWhereHas('unit.building', fn (Builder $b) => $b->where('name', 'like', "%{$search}%")))
                            ->latest('check_in')
                            ->limit(50)
                    ))
                    ->getOptionLabelUsing(fn ($value): ?string => Reservation::withTrashed()->with('unit.building')->find($value)?->title())
                    ->live()
                    ->helperText(function (Get $get): ?string {
                        $reservation = self::findReservation($get('reservation_id'));

                        if (! $reservation) {
                            return null;
                        }

                        $stay = $reservation->check_out
                            ? 'از '.Jalali::format($reservation->check_in).' تا '.Jalali::format($reservation->check_out).' ('.$reservation->nights().' شب)'
                            : 'از '.Jalali::format($reservation->check_in).' (خروج نامشخص)';

                        return $stay.' — تاکنون '.StayPricing::toman($reservation->paidTotal()).' پرداخت شده.';
                    }),
            ]);
    }

    protected static function incomeAmountField(string $label): TextInput
    {
        return PaymentAmountField::make($label, fn (Get $get, ?Model $record): array => self::reservationContext(
            self::findReservation($get('reservation_id')),
            $record,
        ));
    }

    /**
     * @return array<int, string>
     */
    protected static function reservationOptions(Builder $query): array
    {
        return $query->with('unit.building')
            ->get()
            ->mapWithKeys(fn (Reservation $r): array => [$r->getKey() => $r->title()])
            ->all();
    }

    protected static function findReservation(mixed $id): ?Reservation
    {
        static $cache = [];

        if (blank($id)) {
            return null;
        }

        return $cache[$id] ??= Reservation::withTrashed()->with('unit.building')->find($id);
    }

    public static function table(Table $table, string $amountLabel, string $amountColor, bool $forIncome = false): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'bankAccount',
                'creator',
                ...($forIncome ? ['reservation.unit.building.branch'] : []),
            ]))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                // Incomes are stamped with the time of recording, so show it.
                $forIncome
                    ? TextColumn::make('occurred_at')->label('زمان ثبت')->jalaliDateTime()->sortable()
                    : TextColumn::make('occurred_at')->label('تاریخ')->jalaliDate()->sortable(),

                // Incomes show the reservation instead; their subject is
                // generated from it and would only repeat it.
                TextColumn::make('subject')
                    ->label('بابت')
                    ->visible(! $forIncome)
                    ->searchable()
                    ->wrap()
                    ->weight('medium'),

                TextColumn::make('amount')
                    ->label($amountLabel)
                    ->sortable()
                    ->color($amountColor)
                    ->weight('medium')
                    ->formatStateUsing(fn (?int $state): string => number_format((int) $state).' تومان')
                    ->summarize(
                        Sum::make()
                            ->label('مجموع')
                            ->formatStateUsing(fn ($state): string => number_format((int) $state).' تومان')
                    ),

                TextColumn::make('reservation.applicant_name')
                    ->label('رزرو')
                    ->visible($forIncome)
                    ->formatStateUsing(fn ($state, $record): string => $record->reservation?->applicantLabel() ?? '—')
                    ->description(function ($record): ?string {
                        $unit = $record->reservation?->unit;

                        return $unit
                            ? 'واحد '.$unit->unit_number
                                .($unit->building ? ' — ساختمان '.$unit->building->name : '')
                                .($unit->building?->branch ? ' — شعبه '.$unit->building->branch->name : '')
                            : null;
                    })
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('reservation.check_in')
                    ->label('اقامت')
                    ->visible($forIncome)
                    ->formatStateUsing(fn ($state, $record): string => $record->reservation?->check_out
                        ? Jalali::format($record->reservation->check_in).' تا '.Jalali::format($record->reservation->check_out)
                        : 'از '.Jalali::format($record->reservation?->check_in).' (خروج نامشخص)')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('bankAccount.title')
                    ->label('حساب')
                    ->searchable()
                    ->description(fn ($record): ?string => $record->bankAccount?->bank_name)
                    ->toggleable(),

                TextColumn::make('creator.name')
                    ->label('ثبت‌کننده')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),

                IconColumn::make('receipt_path')
                    ->label('فیش')
                    ->boolean()
                    ->trueIcon('heroicon-o-paper-clip')
                    ->falseIcon('heroicon-o-minus-small')
                    ->getStateUsing(fn ($record): bool => filled($record->receipt_path)),

                TextColumn::make('created_at')
                    ->label('تاریخ ثبت')
                    ->jalaliDateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ...($forIncome ? [self::locationFilter('reservation.unit')] : []),

                SelectFilter::make('bank_account_id')
                    ->label('حساب بانکی')
                    ->options(fn (): array => BankAccount::query()->orderBy('title')->pluck('title', 'id')->all())
                    ->searchable(),

                Filter::make('occurred_at')
                    ->label('بازه تاریخ')
                    ->schema([
                        DatePicker::make('from')->label('از تاریخ')->jalali(),
                        DatePicker::make('until')->label('تا تاریخ')->jalali(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('occurred_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('occurred_at', '<=', $d))),

                TernaryFilter::make('receipt_path')
                    ->label('فیش')
                    ->placeholder('همه')
                    ->trueLabel('دارای فیش')
                    ->falseLabel('بدون فیش')
                    ->queries(
                        true: fn (Builder $q): Builder => $q->whereNotNull('receipt_path'),
                        false: fn (Builder $q): Builder => $q->whereNull('receipt_path'),
                        blank: fn (Builder $q): Builder => $q,
                    ),

                TrashedFilter::make()->label('حذف‌شده‌ها'),
            ])
            ->recordActions([
                self::receiptAction(),

                // Only incomes have a read-only view page.
                ...($forIncome ? [ViewAction::make()->label('مشاهده')] : []),
                EditAction::make()->label('ویرایش'),
                DeleteAction::make()->label('حذف'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Receipts live outside public/, so they are streamed through the panel
     * where the session is already authenticated.
     */
    public static function receiptAction(): Action
    {
        return Action::make('receipt')
            ->label('فیش')
            ->icon('heroicon-o-arrow-down-tray')
            ->visible(fn ($record): bool => filled($record->receipt_path)
                && Storage::disk(self::RECEIPT_DISK)->exists($record->receipt_path))
            ->action(fn ($record) => Storage::disk(self::RECEIPT_DISK)->download(
                $record->receipt_path,
                'receipt-'.$record->getKey().'.'.pathinfo($record->receipt_path, PATHINFO_EXTENSION),
            ));
    }

    /**
     * Branch / building filter over a relation path that ends at a unit
     * ("unit" on reservations, "reservation.unit" on incomes).
     */
    public static function locationFilter(string $unitPath): Filter
    {
        return Filter::make('location')
            ->label('محل')
            ->schema([
                Select::make('branch_id')
                    ->label('شعبه')
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('building_id', null)),
                Select::make('building_id')
                    ->label('ساختمان')
                    ->options(fn (Get $get): array => Building::query()
                        ->when($get('branch_id'), fn (Builder $q, $id) => $q->where('branch_id', $id))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['building_id'] ?? null, fn (Builder $q, $id): Builder => $q
                    ->whereHas($unitPath, fn (Builder $u) => $u->where('building_id', $id)))
                ->when(! ($data['building_id'] ?? null) && ($data['branch_id'] ?? null), fn (Builder $q): Builder => $q
                    ->whereHas($unitPath.'.building', fn (Builder $b) => $b->where('branch_id', $data['branch_id']))));
    }
}
