<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Same guard as the table: you cannot delete yourself from here
            // either, header action or not.
            DeleteAction::make()
                ->hidden(fn (User $record): bool => UserForm::isSelf($record)),
            ForceDeleteAction::make()
                ->hidden(fn (User $record): bool => UserForm::isSelf($record)),
            RestoreAction::make(),
        ];
    }
}
