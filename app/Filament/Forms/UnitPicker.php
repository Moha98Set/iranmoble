<?php

namespace App\Filament\Forms;

use App\Models\Branch;
use App\Models\Building;
use App\Models\Unit;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Branch -> building -> unit, each list narrowed by the one before it.
 *
 * Only unit_id is saved. branch_id and building_id are helper fields (not
 * dehydrated) filled back from the record's unit on edit. Each list keeps the
 * record's current value even if it has since been deactivated, so editing an
 * old record does not blank it out.
 */
class UnitPicker
{
    public static function section(string $description, ?Closure $afterUnitChanged = null): Section
    {
        return Section::make('واحد')
            ->description($description)
            ->columns(3)
            ->schema([
                Select::make('branch_id')
                    ->label('شعبه')
                    ->options(fn (?Model $record): array => Branch::query()
                        ->where(fn (Builder $q) => $q
                            ->where('is_active', true)
                            ->orWhereKey($record?->unit?->building?->branch_id))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->required()
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('building_id', null);
                        $set('unit_id', null);
                    })
                    ->afterStateHydrated(fn (Select $component, ?Model $record) => $component
                        ->state($record?->unit?->building?->branch_id)),

                Select::make('building_id')
                    ->label('ساختمان')
                    ->options(fn (Get $get, ?Model $record): array => filled($get('branch_id'))
                        ? Building::query()
                            ->where('branch_id', $get('branch_id'))
                            ->where(fn (Builder $q) => $q
                                ->where('is_active', true)
                                ->orWhereKey($record?->unit?->building_id))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                        : [])
                    ->searchable()
                    ->preload()
                    ->required()
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('unit_id', null))
                    ->afterStateHydrated(fn (Select $component, ?Model $record) => $component
                        ->state($record?->unit?->building_id))
                    ->disabled(fn (Get $get): bool => blank($get('branch_id')))
                    ->helperText(fn (Get $get): ?string => blank($get('branch_id')) ? 'ابتدا شعبه را انتخاب کنید.' : null),

                Select::make('unit_id')
                    ->label('واحد')
                    ->options(fn (Get $get, ?Model $record): array => filled($get('building_id'))
                        ? Unit::query()
                            ->where('building_id', $get('building_id'))
                            ->where(fn (Builder $q) => $q
                                ->where('is_active', true)
                                ->orWhereKey($record?->unit_id))
                            ->orderBy('unit_number')
                            ->get()
                            ->mapWithKeys(fn (Unit $unit): array => [
                                $unit->getKey() => 'واحد '.$unit->unit_number
                                    .($unit->floor !== null ? ' — طبقه '.$unit->floor : '')
                                    .($unit->capacity ? ' — '.$unit->capacity.' نفر' : ''),
                            ])
                            ->all()
                        : [])
                    ->searchable()
                    ->preload()
                    ->required()
                    // Live so floor-price hints and capacity checks follow it.
                    ->live()
                    ->afterStateUpdated($afterUnitChanged)
                    /*
                     * The options already limit the choice, but the request
                     * can be forged: make sure the unit really sits in the
                     * chosen building.
                     */
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                            if (! Unit::query()->whereKey($value)->where('building_id', $get('building_id'))->exists()) {
                                $fail('این واحد در ساختمان انتخاب‌شده نیست.');
                            }
                        },
                    ])
                    ->disabled(fn (Get $get): bool => blank($get('building_id')))
                    ->helperText(fn (Get $get): ?string => blank($get('building_id')) ? 'ابتدا ساختمان را انتخاب کنید.' : null),
            ]);
    }

    /**
     * Same unit asked for several times per render (hints, colours), so it is
     * looked up once per request.
     */
    public static function find(mixed $id): ?Unit
    {
        static $cache = [];

        if (blank($id)) {
            return null;
        }

        return $cache[$id] ??= Unit::query()->withTrashed()->find($id);
    }
}
