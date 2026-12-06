<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Concerns\WarnsBelowFloorPrice;
use App\Filament\Resources\Incomes\IncomeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateIncome extends CreateRecord
{
    use WarnsBelowFloorPrice;

    protected static string $resource = IncomeResource::class;

    protected function afterCreate(): void
    {
        $this->warnIfBelowFloorPrice($this->getRecord()->reservation);
    }
}
