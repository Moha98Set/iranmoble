<?php

namespace App\Filament\Resources\Reservations\Tables;

use App\Filament\Resources\Transactions\TransactionSchema;
use App\Models\Reservation;
use App\Support\Jalali;
use App\Support\StayPricing;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReservationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withPaidTotal()
                ->with('unit.building.branch'))
            ->defaultSort('check_in', 'desc')
            ->columns([
                TextColumn::make('applicant_name')
                    ->label('متقاضی')
                    ->formatStateUsing(fn ($state, Reservation $record): string => $record->applicantLabel())
                    ->placeholder('متقاضی نامشخص')
                    ->description(fn (Reservation $record): ?string => $record->applicant_mobile)
                    ->searchable(['applicant_name', 'applicant_mobile', 'applicant_national_code'])
                    ->weight('medium'),

                TextColumn::make('unit.unit_number')
                    ->label('واحد')
                    ->formatStateUsing(fn ($state): string => 'واحد '.$state)
                    ->description(fn (Reservation $record): ?string => $record->unit?->building
                        ? 'ساختمان '.$record->unit->building->name
                            .($record->unit->building->branch ? ' — شعبه '.$record->unit->building->branch->name : '')
                        : null),

                TextColumn::make('check_in')
                    ->label('اقامت')
                    ->formatStateUsing(fn ($state, Reservation $record): string => $record->check_out
                        ? Jalali::format($record->check_in).' تا '.Jalali::format($record->check_out)
                        : 'از '.Jalali::format($record->check_in).' (خروج نامشخص)')
                    ->description(fn (Reservation $record): ?string => match (true) {
                        $record->nights() !== null => $record->nights().' شب',
                        (bool) $record->nightsCovered() => 'حدود '.$record->nightsCovered().' شب با کف قیمت',
                        default => null,
                    })
                    ->sortable(),

                TextColumn::make('status')
                    ->label('وضعیت')
                    ->state(fn (Reservation $record): string => $record->status())
                    ->formatStateUsing(fn (string $state): string => Reservation::STATUSES[$state]['label'])
                    ->color(fn (string $state): string => Reservation::STATUSES[$state]['color'])
                    ->badge(),

                TextColumn::make('payments_sum')
                    ->label('پرداخت‌شده')
                    ->formatStateUsing(fn ($state): string => StayPricing::toman((int) $state))
                    ->description(fn (Reservation $record): ?string => $record->perNightAmount() !== null
                        ? 'هر شب '.StayPricing::toman($record->perNightAmount())
                        : null)
                    // Red when the stay is paid under the unit's floor price.
                    ->color(fn (Reservation $record): ?string => $record->isBelowFloor() ? 'danger' : null)
                    ->icon(fn (Reservation $record): ?string => $record->isBelowFloor() ? 'heroicon-m-exclamation-triangle' : null)
                    ->tooltip(fn (Reservation $record): ?string => $record->isBelowFloor() ? 'کمتر از کف قیمت واحد' : null)
                    ->sortable(),

                IconColumn::make('may_extend')
                    ->label('تمدید')
                    ->boolean()
                    ->toggleable(),

                TextColumn::make('guests_count')
                    ->label('نفرات')
                    ->suffix(' نفر')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('تاریخ ثبت')
                    ->jalaliDateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                /*
                 * Done in SQL, so open stays (no check-out) count as
                 * "staying" from check-in on; the badge in the row uses the
                 * estimated end and may say "finished" for an old one.
                 */
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->options(collect(Reservation::STATUSES)->map(fn (array $s): string => $s['label'])->all())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'upcoming' => $query->whereDate('check_in', '>', today()),
                        'staying' => $query->whereDate('check_in', '<=', today())
                            ->where(fn (Builder $q) => $q->whereNull('check_out')->orWhereDate('check_out', '>', today())),
                        'finished' => $query->whereDate('check_out', '<=', today()),
                        default => $query,
                    }),

                TransactionSchema::locationFilter('unit'),

                Filter::make('check_in')
                    ->label('تاریخ ورود')
                    ->schema([
                        DatePicker::make('from')->label('ورود از')->jalali(),
                        DatePicker::make('until')->label('ورود تا')->jalali(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('check_in', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d): Builder => $q->whereDate('check_in', '<=', $d))),

                TrashedFilter::make()->label('حذف‌شده‌ها'),
            ])
            ->recordActions([
                ViewAction::make()->label('گزارش'),
                EditAction::make()->label('ویرایش'),
                DeleteAction::make()->label('حذف'),
                RestoreAction::make()->label('بازگردانی'),
            ])
            ->toolbarActions([
                // No bulk force-delete: a reservation with payments cannot be
                // removed for good, and the database refuses it anyway.
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('رزروی ثبت نشده')
            ->emptyStateDescription('رزرو جدید را با دکمه «ثبت رزرو» اضافه کنید.');
    }
}
