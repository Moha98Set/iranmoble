<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Reservation;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Occupancy of one building over a range of nights, unit by unit.
 *
 * Uses the same rule as the reservation calendar (Transaction::occupies):
 * a stay holds its unit from the check-in night up to, not including, the
 * check-out day; an open stay runs as far as its amount covers at the floor
 * price. Overlapping stays on one unit count that night once.
 *
 * Inactive units count as available only on the nights they were booked, so
 * a unit taken out of service does not drag the percentage down.
 */
class OccupancyReport
{
    /** Longest range the per-night grid is drawn for. */
    public const MAX_NIGHTS = 93;

    /** @var EloquentCollection<int, Reservation>|null */
    protected ?EloquentCollection $stays = null;

    /** @var Collection<int, array<string, mixed>>|null */
    protected ?Collection $rows = null;

    /**
     * @param  Carbon  $from  first night
     * @param  Carbon  $until  last night (inclusive)
     */
    public function __construct(
        public readonly Building $building,
        public readonly Carbon $from,
        public readonly Carbon $until,
    ) {}

    /**
     * @return array<int, Carbon>
     */
    public function nights(): array
    {
        $nights = [];

        for ($date = $this->from->copy(); $date->lessThanOrEqualTo($this->until); $date = $date->copy()->addDay()) {
            $nights[] = $date;
        }

        return $nights;
    }

    /**
     * Stays on this building's units that touch the range.
     *
     * @return EloquentCollection<int, Reservation>
     */
    public function stays(): EloquentCollection
    {
        $end = $this->until->copy()->addDay();

        return $this->stays ??= Reservation::query()
            ->withPaidTotal()
            ->with('unit')
            ->whereHas('unit', fn (Builder $q) => $q->where('building_id', $this->building->getKey()))
            ->whereDate('check_in', '<', $end)
            ->where(fn (Builder $q) => $q
                ->whereNull('check_out')
                ->orWhereDate('check_out', '>', $this->from))
            ->orderBy('check_in')
            ->get()
            ->filter(fn (Reservation $stay): bool => $stay->occupiedUntil()?->greaterThan($this->from) ?? false)
            ->values();
    }

    /**
     * One row per unit: active units, plus inactive ones booked in range.
     *
     * @return Collection<int, array{unit: Unit, nights: array<string, Reservation|null>, booked: int, available: int, free: int, rate: float, stays: int}>
     */
    public function rows(): Collection
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $stays = $this->stays()->groupBy('unit_id');
        $nights = $this->nights();

        $units = Unit::query()
            ->where('building_id', $this->building->getKey())
            ->where(fn (Builder $q) => $q->where('is_active', true)->orWhereIn('id', $stays->keys()))
            ->get()
            // Natural order: 2 before 10, "همکف" after the numbers.
            ->sortBy(fn (Unit $u): string => str_pad((string) $u->unit_number, 10, '0', STR_PAD_LEFT))
            ->values();

        return $this->rows = $units->map(function (Unit $unit) use ($stays, $nights): array {
            $unitStays = $stays->get($unit->getKey(), collect());
            $cells = [];

            foreach ($nights as $night) {
                $cells[$night->toDateString()] = $unitStays->first(fn (Reservation $s): bool => $s->occupies($night));
            }

            $booked = count(array_filter($cells));
            $available = $unit->is_active ? count($nights) : $booked;

            return [
                'unit' => $unit,
                'nights' => $cells,
                'booked' => $booked,
                'available' => $available,
                'free' => $available - $booked,
                'rate' => $available > 0 ? $booked / $available : 0.0,
                'stays' => $unitStays->count(),
            ];
        });
    }

    /**
     * @return array{units: int, available: int, booked: int, free: int, rate: float, stays: int}
     */
    public function totals(): array
    {
        $rows = $this->rows();
        $available = (int) $rows->sum('available');
        $booked = (int) $rows->sum('booked');

        return [
            'units' => $rows->count(),
            'available' => $available,
            'booked' => $booked,
            'free' => $available - $booked,
            'rate' => $available > 0 ? $booked / $available : 0.0,
            'stays' => $this->stays()->count(),
        ];
    }

    /**
     * Units booked on each night, for the footer row.
     *
     * @return array<string, int>
     */
    public function bookedPerNight(): array
    {
        $counts = [];

        foreach ($this->nights() as $night) {
            $key = $night->toDateString();
            $counts[$key] = $this->rows()->filter(fn (array $row): bool => $row['nights'][$key] !== null)->count();
        }

        return $counts;
    }
}
