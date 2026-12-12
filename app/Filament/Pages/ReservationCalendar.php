<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Branch;
use App\Models\Building;
use App\Models\Reservation;
use App\Models\Unit;
use App\Support\ReservationCalendar as Calendar;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * A Jalali month grid of reservations. Each day shows how many stays and
 * buildings are booked that night; clicking a day lists them by building,
 * plus the buildings that are free.
 *
 * State lives in the URL so a filtered month can be bookmarked or shared.
 */
class ReservationCalendar extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.reservation-calendar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'مدیریت رزرو';

    protected static ?int $navigationSort = 2;

    #[Url]
    public ?int $year = null;

    #[Url]
    public ?int $month = null;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?int $building = null;

    #[Url]
    public ?int $unit = null;

    /** Selected day, Gregorian Y-m-d. */
    #[Url]
    public ?string $day = null;

    public static function getNavigationLabel(): string
    {
        return 'تقویم رزرو';
    }

    public function getTitle(): string
    {
        return 'تقویم رزرو';
    }

    public function getSubheading(): ?string
    {
        return 'روزهای رزرو شده و آزاد هر ماه. روی هر روز بزنید تا رزروها و ساختمان‌های آن روز را ببینید.';
    }

    public function mount(): void
    {
        $this->normaliseMonth();
    }

    /*
     * ---- Navigation ------------------------------------------------------
     */

    public function previousMonth(): void
    {
        [$this->year, $this->month] = Calendar::shift($this->year, $this->month, -1);
        $this->day = null;
    }

    public function nextMonth(): void
    {
        [$this->year, $this->month] = Calendar::shift($this->year, $this->month, 1);
        $this->day = null;
    }

    public function goToToday(): void
    {
        [$this->year, $this->month] = Calendar::currentMonth();
        $this->day = today()->toDateString();
    }

    public function selectDay(string $date): void
    {
        $this->day = $this->day === $date ? null : $date;
    }

    public function updatedYear(): void
    {
        $this->normaliseMonth();
        $this->day = null;
    }

    public function updatedMonth(): void
    {
        $this->normaliseMonth();
        $this->day = null;
    }

    public function updatedBranch(): void
    {
        // A building or unit from another branch would leave the grid empty.
        $this->building = null;
        $this->unit = null;
    }

    public function updatedBuilding(): void
    {
        $this->unit = null;
    }

    public function updatedUnit(): void
    {
        // Picked from the grouped list: show its building in the building filter too.
        if ($this->unit) {
            $this->building = Unit::query()->whereKey($this->unit)->value('building_id') ?? $this->building;
        }
    }

    /*
     * ---- Data for the view ----------------------------------------------
     */

    #[Computed]
    public function calendar(): Calendar
    {
        return new Calendar($this->year, $this->month, $this->branch, $this->building, $this->unit);
    }

    /**
     * The selected day, only if it falls inside the shown month.
     */
    #[Computed]
    public function selectedDate(): ?Carbon
    {
        if (blank($this->day)) {
            return null;
        }

        try {
            $date = Carbon::parse($this->day)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        $calendar = $this->calendar();

        return $date->greaterThanOrEqualTo($calendar->start()) && $date->lessThan($calendar->end()) ? $date : null;
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function buildingOptions(): array
    {
        return Building::query()
            ->where('is_active', true)
            ->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Active units in the chosen building, or, with no building chosen,
     * grouped by building (within the chosen branch).
     *
     * @return array<int|string, string|array<int, string>>
     */
    public function unitOptions(): array
    {
        $units = Unit::query()
            ->with('building:id,name')
            ->where('is_active', true)
            ->whereHas('building', fn ($q) => $q
                ->where('is_active', true)
                ->when($this->branch, fn ($b) => $b->where('branch_id', $this->branch)))
            ->when($this->building, fn ($q) => $q->where('building_id', $this->building))
            ->get()
            ->sortBy([
                fn (Unit $a, Unit $b) => strcmp((string) $a->building?->name, (string) $b->building?->name),
                fn (Unit $a, Unit $b) => strnatcmp((string) $a->unit_number, (string) $b->unit_number),
            ]);

        if ($this->building) {
            return $units->mapWithKeys(fn (Unit $u) => [$u->id => 'واحد '.$u->unit_number])->all();
        }

        return $units
            ->groupBy(fn (Unit $u) => 'ساختمان '.$u->building?->name)
            ->map(fn ($group) => $group->mapWithKeys(fn (Unit $u) => [$u->id => 'واحد '.$u->unit_number])->all())
            ->all();
    }

    /** @return array<int, int> */
    public function yearOptions(): array
    {
        [$current] = Calendar::currentMonth();

        return range($current - 2, $current + 1);
    }

    /*
     * ---- Links ------------------------------------------------------------
     *
     * Every item in the day panel links to its report: a reservation to its
     * read-only page, a building to its occupancy report for the shown month.
     */

    public function reservationUrl(Reservation $reservation): ?string
    {
        return ReservationResource::canView($reservation)
            ? ReservationResource::getUrl('view', ['record' => $reservation])
            : null;
    }

    public function buildingUrl(Building $building): ?string
    {
        $calendar = $this->calendar();

        return BuildingOccupancyReport::canAccess()
            ? BuildingOccupancyReport::urlFor($building, $calendar->start(), $calendar->end()->subDay())
            : null;
    }

    /*
     * ---- Internals --------------------------------------------------------
     */

    protected function normaliseMonth(): void
    {
        [$currentYear, $currentMonth] = Calendar::currentMonth();

        $this->year = ($this->year >= 1300 && $this->year <= 1500) ? $this->year : $currentYear;
        $this->month = ($this->month >= 1 && $this->month <= 12) ? $this->month : $currentMonth;
    }
}
