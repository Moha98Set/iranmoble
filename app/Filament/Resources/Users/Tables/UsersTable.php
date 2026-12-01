<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('roles'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('نام')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (User $record): ?string => UserForm::isSelf($record) ? 'شما' : null),

                TextColumn::make('username')
                    ->label('نام کاربری')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('نام کاربری کپی شد'),

                TextColumn::make('roles.name')
                    ->label('نقش‌ها')
                    ->badge()
                    ->placeholder('بدون نقش')
                    ->color(fn (string $state): string => $state === config('filament-shield.super_admin.name')
                        ? 'danger'
                        : 'primary'),

                TextColumn::make('created_at')
                    ->label('تاریخ ثبت')
                    ->jalaliDateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('نقش')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),

                TrashedFilter::make()->label('حذف‌شده‌ها'),
            ])
            ->recordActions([
                EditAction::make()->label('ویرایش'),

                /*
                 * Deleting yourself locks you out mid-session, and deleting
                 * the last super admin locks everyone out of role management.
                 */
                DeleteAction::make()
                    ->label('حذف')
                    ->hidden(fn (User $record): bool => UserForm::isSelf($record) || self::isLastSuperAdmin($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('کاربری ثبت نشده')
            ->emptyStateDescription('کاربران پنل و نقش‌هایشان از اینجا مدیریت می‌شوند.');
    }

    protected static function isLastSuperAdmin(User $user): bool
    {
        $superAdmin = config('filament-shield.super_admin.name');

        if (! $user->hasRole($superAdmin)) {
            return false;
        }

        return Role::where('name', $superAdmin)->first()?->users()->count() === 1;
    }
}
