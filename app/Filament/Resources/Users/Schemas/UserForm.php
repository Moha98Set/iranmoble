<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('مشخصات کاربر')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('نام')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('username')
                            ->label('نام کاربری')
                            ->required()
                            ->minLength(3)
                            ->maxLength(50)
                            // Capitals are accepted and stored lowercase; the
                            // unique check still catches "Ali" vs "ali"
                            // because the column collation is case-insensitive.
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : Str::lower(trim($state)))
                            ->regex('/^[A-Za-z0-9_.]{3,50}$/')
                            ->validationMessages([
                                'regex' => 'فقط حروف انگلیسی، عدد، نقطه و زیرخط مجاز است.',
                            ])
                            ->unique(ignoreRecord: true)
                            ->helperText('برای ورود به پنل استفاده می‌شود.')
                            ->extraInputAttributes(['dir' => 'ltr'])
                            ->autocomplete('off'),

                        TextInput::make('password')
                            ->label('رمز عبور')
                            ->password()
                            ->revealable()
                            ->rule(Password::default())
                            // Required only when creating; on edit an empty
                            // field means "leave the current password alone".
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit'
                                ? 'برای تغییر ندادن رمز، خالی بگذارید.'
                                : null)
                            ->columnSpanFull(),
                    ]),

                Section::make('نقش‌ها')
                    ->description('دسترسی کاربر از روی نقش‌هایش تعیین می‌شود.')
                    ->schema([
                        Select::make('roles')
                            ->label('نقش‌ها')
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('اگر نقشی انتخاب نشود، کاربر وارد پنل می‌شود ولی چیزی نمی‌بیند.')
                            /*
                             * Only a super admin may hand out super admin.
                             * Without this, anyone who can edit users could
                             * promote themselves and bypass every policy.
                             */
                            ->disableOptionWhen(fn (string $value): bool => $value === config('filament-shield.super_admin.name')
                                && ! Auth::user()?->hasRole(config('filament-shield.super_admin.name')))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Guards that apply wherever a user record is written.
     */
    public static function isSelf(?User $record): bool
    {
        return $record !== null && $record->getKey() === Auth::id();
    }
}
