<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Transactions\TransactionSchema;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only payment page — a report. Editing happens from the incomes list
 * or from the reservation's payments in «مدیریت رزروها».
 */
class ViewIncome extends ViewRecord
{
    protected static string $resource = IncomeResource::class;

    public function getTitle(): string
    {
        return 'پرداخت: '.$this->getRecord()->subject;
    }

    protected function getHeaderActions(): array
    {
        return [
            TransactionSchema::receiptAction()->label('دانلود فیش')->color('gray'),
        ];
    }
}
