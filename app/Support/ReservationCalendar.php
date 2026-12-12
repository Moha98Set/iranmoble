<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Morilog\Jalali\Jalalian;

/**
 * One Jalali month of occupancy: which nights each unit is taken, worked
 * out from the stays recorded on incomes.
 *
 * A stay takes its unit from the check-in night up to (not including) the
 * check-out day. A stay with no check-out yet runs for as many nights as its
 * amount covers at the unit's floor price, at least one — the same rule the
 * income form shows.
 *
 * All the month's data is loaded in a fixed number of queries and grouped in
 * memory, so rendering 30 day cells costs nothing extra.
 */
class ReservationCalendar
{
    public const MONTHS = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
        7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];

    /** Saturday first, as on an Iranian calendar. */
    public const WEEKDAYS = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنج‌شنبه', 'جمعه'];

    protected ?EloquentCollection $stays = null;

    protected ?EloquentCollection $buildings = null;

    public function __construct(
        public readonly int $year,
        public readonly int $month,
        public readonly ?int $branchId = null,
        public readonly ?int $buildingId = null,
        public readonly ?int $unitId = null,
    ) {}

    public function start(): Carbon
    {
        return Carbon::instance((new Jalalian($this->year, $this->month, 1))->toCarbon())->startOfDay();
    }

    /** First day after the month (exclusive bound). */
    public function end(): Carbon
    {
        return $this->start()->addDays($this->daysInMonth());
    }

    public function daysInMonth(): int
    {
        return (new Jalalian($this->year, $this->month, 1))->getMonthDays();
    }

    public function title(): string
    {
        return self::MONTHS[$this->month].' '.$this->year;
    }

    /**
     * Empty cells before day 1 so it lands under its weekday.
     * Carbon: Sunday = 0 … Saturday = 6; the grid starts on Saturday.
     */
    public function leadingBlanks(): int
    {
        return ($this->start()->dayOfWeek + 1) % 7;
    }

    /**
     * Every stay that touches the month, with unit, building and branch.
     * Open stays (no check-out) are fetched by check-in alone, since how far
     * they run depends on their amount and is worked out in PHP.
     *
     * @return EloquentCollection<int, Reservation>
     */
    public function stays(): EloquentCollection
    {
        return $this->stays ??= Reservation::query()
            ->withPaidTotal()
            ->with('unit.building.branch')
            ->whereDate('check_in', '<', $this->end())
            ->where(fn (Builder $q) => $q
                ->whereNull('check_out')
                ->orWhereDate('check_out', '>', $this->start()))
            ->whereHas('unit', fn (Builder $q) => $this->scopeLocation($q))
            ->orderBy('check_in')
            ->get()
            ->filter(fn (Reservation $stay): bool => $stay->occupiedUntil()?->greaterThan($this->start()) ?? false)
            ->values();
    }

    /**
     * Active buildings in the current filter, each with its active unit count.
     * With a unit filter, that is just the unit's building, counting one unit.
     *
     * @return EloquentCollection<int, Building>
     */
    public function buildings(): EloquentCollection
    {
        return $this->buildings ??= Building::query()
            ->with('branch')
            ->withCount(['units as active_units_count' => fn (Builder $q) => $q
                ->where('is_active', true)
                ->when($this->unitId, fn (Builder $u) => $u->whereKey($this->unitId))])
            ->where('is_active', true)
            ->when($this->branchId, fn (Builder $q) => $q->where('branch_id', $this->branchId))
            ->when($this->buildingId, fn (Builder $q) => $q->whereKey($this->buildingId))
            ->when($this->unitId, fn (Builder $q) => $q->whereHas('units', fn (Builder $u) => $u->whereKey($this->unitId)))
            ->orderBy('name')
            ->get();
    }

    public function totalUnits(): int
    {
        return (int) $this->buildings()->sum('active_units_count');
    }

    /**
     * Stays occupying the night of $date.
     *
     * @return Collection<int, Reservation>
     */
    public function staysOn(Carbon $date): Collection
    {
        return $this->stays()->filter(fn (Reservation $stay): bool => $stay->occupies($date))->values();
    }

    /**
     * One entry per day of the month, for the grid.
     *
     * @return array<int, array{date: Carbon, day: int, stays: int, buildings: int, units: int, isToday: bool}>
     */
    public function days(): array
    {
        $days = [];
        $today = today();

        for ($i = 0; $i < $this->daysInMonth(); $i++) {
            $date = $this->start()->addDays($i);
            $stays = $this->staysOn($date);

            $days[] = [
                'date' => $date,
                'day' => $i + 1,
                'stays' => $stays->count(),
                'buildings' => $stays->pluck('unit.building_id')->unique()->count(),
                // Two incomes on one unit (a paid extension) are one unit taken.
                'units' => $stays->pluck('unit_id')->unique()->count(),
                'isToday' => $date->isSameDay($today),
            ];
        }

        return $days;
    }

    /**
     * The selected day, split by building: who is reserved, and the active
     * buildings in the filter that have nothing that night.
     *
     * @return array{stays: Collection<int, Reservation>, reserved: Collection<int, array{building: Building, stays: Collection<int, Reservation>, units: int, total: int}>, free: Collection<int, Building>}
     */
    public function dayDetail(Carbon $date): array
    {
        $stays = $this->staysOn($date);
        $byBuilding = $stays->groupBy('unit.building_id');
        $buildings = $this->buildings()->keyBy('id');

        $reserved = $byBuilding->map(function (Collection $group, $buildingId) use ($buildings): array {
            /** @var Building $building */
            $building = $buildings->get($buildingId) ?? $group->first()->unit->building;

            return [
                'building' => $building,
                'stays' => $group->sortBy(fn (Reservation $s): string => (string) $s->unit?->unit_number)->values(),
                'units' => $group->pluck('unit_id')->unique()->count(),
                'total' => (int) ($building->active_units_count ?? 0),
            ];
        })->sortBy(fn (array $row): string => $row['building']->name)->values();

        return [
            'stays' => $stays,
            'reserved' => $reserved,
            'free' => $this->buildings()->reject(fn (Building $b): bool => $byBuilding->has($b->getKey()))->values(),
        ];
    }

    protected function scopeLocation(Builder $units): Builder
    {
        return $units
            ->when($this->unitId, fn (Builder $q) => $q->whereKey($this->unitId))
            ->when($this->buildingId, fn (Builder $q) => $q->where('building_id', $this->buildingId))
            ->when($this->branchId, fn (Builder $q) => $q->whereHas('building', fn (Builder $b) => $b->where('branch_id', $this->branchId)));
    }

    /**
     * Persian digits for display.
     */
    public static function fa(int|string $value): string
    {
        return strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }

    /**
     * Today's Jalali year and month.
     *
     * @return array{0: int, 1: int}
     */
    public static function currentMonth(): array
    {
        $now = Jalalian::now();

        return [$now->getYear(), $now->getMonth()];
    }

    /**
     * Step a Jalali month forward or back.
     *
     * @return array{0: int, 1: int}
     */
    public static function shift(int $year, int $month, int $by): array
    {
        $index = $year * 12 + ($month - 1) + $by;

        return [intdiv($index, 12), $index % 12 + 1];
    }
}
