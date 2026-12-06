<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Concerns\WarnsBelowFloorPrice;
use App\Filament\Resources\Incomes\IncomeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditIncome extends EditRecord
{
    use WarnsBelowFloorPrice;

    protected static string $resource = IncomeResource::class;

    protected function afterSave(): void
    {
        $this->warnIfBelowFloorPrice($this->getRecord()->reservation);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
