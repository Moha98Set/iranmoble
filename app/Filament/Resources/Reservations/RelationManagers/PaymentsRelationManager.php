<?php

namespace App\Filament\Resources\Reservations\RelationManagers;

use App\Filament\Concerns\WarnsBelowFloorPrice;
use App\Filament\Resources\Reservations\Pages\EditReservation;
use App\Filament\Resources\Transactions\TransactionSchema;
use App\Models\Reservation;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Payments (incomes) of one reservation, managed from its edit page only —
 * the view page is a read-only report and lists them in its infolist.
 */
class PaymentsRelationManager extends RelationManager
{
    use WarnsBelowFloorPrice;

    protected static string $relationship = 'payments';

    protected static ?string $title = 'پرداخت‌ها';

    protected static ?string $modelLabel = 'پرداخت';

    protected static ?string $pluralModelLabel = 'پرداخت‌ها';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass === EditReservation::class && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components(TransactionSchema::paymentComponents(fn (): Reservation => $this->getOwnerRecord()));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['bankAccount', 'creator']))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('زمان ثبت')
                    ->jalaliDateTime(),

                TextColumn::make('amount')
                    ->label('مبلغ')
                    ->formatStateUsing(fn ($state): string => number_format((int) $state).' تومان')
                    ->color('success')
                    ->weight('medium')
                    ->summarize(Sum::make()->label('جمع')->formatStateUsing(fn ($state): string => number_format((int) $state).' تومان')),

                TextColumn::make('bankAccount.title')
                    ->label('حساب')
                    ->placeholder('—'),

                TextColumn::make('creator.name')
                    ->label('ثبت‌کننده')
                    ->placeholder('—'),

                IconColumn::make('receipt_path')
                    ->label('فیش')
                    ->boolean()
                    ->trueIcon('heroicon-o-paper-clip')
                    ->falseIcon('heroicon-o-minus-small')
                    ->getStateUsing(fn ($record): bool => filled($record->receipt_path)),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('ثبت پرداخت')
                    ->after(fn () => $this->afterPaymentChanged()),
            ])
            ->recordActions([
                TransactionSchema::receiptAction(),
                EditAction::make()
                    ->label('ویرایش')
                    ->after(fn () => $this->afterPaymentChanged()),
                DeleteAction::make()
                    ->label('حذف')
                    ->after(fn () => $this->afterPaymentChanged()),
            ])
            ->emptyStateHeading('پرداختی ثبت نشده');
    }

    protected function afterPaymentChanged(): void
    {
        /** @var Reservation $reservation */
        $reservation = $this->getOwnerRecord()->refresh();

        $this->warnIfBelowFloorPrice($reservation);
    }
}
