<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Branch;
use App\Models\Building;
use App\Models\Reservation;
use App\Support\OccupancyReport;
use App\Support\ReservationCalendar as Calendar;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Morilog\Jalali\Jalalian;
use UnitEnum;

/**
 * Occupancy of one building over a date range: per unit, nights booked out
 * of nights available, and a night-by-night strip that links each booked
 * night to its reservation. The reservation calendar links here.
 */
class BuildingOccupancyReport extends Page
{
    use HasPageShield;

    protected string $view = 'filament.pages.building-occupancy-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'مدیریت رزرو';

    protected static ?int $navigationSort = 3;

    #[Url]
    public ?int $building = null;

    /** First night, Gregorian Y-m-d. */
    #[Url]
    public ?string $from = null;

    /** Last night (inclusive), Gregorian Y-m-d. */
    #[Url]
    public ?string $until = null;

    public bool $rangeClamped = false;

    public static function getNavigationLabel(): string
    {
        return 'گزارش اشغال ساختمان';
    }

    public function getTitle(): string
    {
        return 'گزارش اشغال ساختمان';
    }

    public function getSubheading(): ?string
    {
        return 'شب‌های رزرو شده و آزاد هر واحد در بازه انتخابی. روی هر شب رزرو شده بزنید تا رزرو آن را ببینید.';
    }

    public function mount(): void
    {
        $this->building ??= Building::query()->where('is_active', true)->orderBy('name')->value('id');

        if (blank($this->from) || blank($this->until)) {
            [$year, $month] = Calendar::currentMonth();
            $this->setMonth($year, $month);
        }

        $this->normaliseRange();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Select::make('building')
                    ->label('ساختمان')
                    ->options(fn (): array => $this->buildingOptions())
                    ->searchable()
                    ->live(),

                DatePicker::make('from')
                    ->label('از شب')
                    ->jalali()
                    ->live(),

                DatePicker::make('until')
                    ->label('تا شب')
                    ->jalali()
                    ->live(),
            ]);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'until'], true)) {
            $this->normaliseRange();
        }
    }

    /*
     * ---- Month shortcuts --------------------------------------------------
     */

    public function previousMonth(): void
    {
        $this->shiftMonth(-1);
    }

    public function currentMonth(): void
    {
        $this->setMonth(...Calendar::currentMonth());
    }

    public function nextMonth(): void
    {
        $this->shiftMonth(1);
    }

    /*
     * ---- Data for the view ------------------------------------------------
     */

    #[Computed]
    public function report(): ?OccupancyReport
    {
        $building = $this->building ? Building::query()->with('branch')->find($this->building) : null;

        if (! $building || blank($this->from) || blank($this->until)) {
            return null;
        }

        return new OccupancyReport($building, Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->until)->startOfDay());
    }

    public function reservationUrl(Reservation $reservation): ?string
    {
        return ReservationResource::canView($reservation)
            ? ReservationResource::getUrl('view', ['record' => $reservation])
            : null;
    }

    /**
     * Link here for a building and range, used by the reservation calendar.
     */
    public static function urlFor(Building $building, Carbon $from, Carbon $until): string
    {
        return static::getUrl([
            'building' => $building->getKey(),
            'from' => $from->toDateString(),
            'until' => $until->toDateString(),
        ]);
    }

    /*
     * ---- Internals --------------------------------------------------------
     */

    /**
     * Buildings grouped under their branch.
     *
     * @return array<string, array<int, string>>
     */
    protected function buildingOptions(): array
    {
        return Branch::query()
            ->with(['buildings' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->filter(fn (Branch $branch): bool => $branch->buildings->isNotEmpty())
            ->mapWithKeys(fn (Branch $branch): array => [
                'شعبه '.$branch->name => $branch->buildings->pluck('name', 'id')->all(),
            ])
            ->all();
    }

    protected function setMonth(int $year, int $month): void
    {
        $start = Carbon::instance((new Jalalian($year, $month, 1))->toCarbon())->startOfDay();
        $days = (new Jalalian($year, $month, 1))->getMonthDays();

        $this->from = $start->toDateString();
        $this->until = $start->copy()->addDays($days - 1)->toDateString();
        $this->rangeClamped = false;
    }

    protected function shiftMonth(int $by): void
    {
        $anchor = Jalalian::fromCarbon(Carbon::parse($this->from ?? today()));

        $this->setMonth(...Calendar::shift($anchor->getYear(), $anchor->getMonth(), $by));
    }

    /**
     * Swap a backwards range and cap its length, so a typo cannot ask for a
     * grid of thousands of nights.
     */
    protected function normaliseRange(): void
    {
        $this->rangeClamped = false;

        try {
            $from = Carbon::parse($this->from)->startOfDay();
            $until = Carbon::parse($this->until)->startOfDay();
        } catch (\Throwable) {
            [$year, $month] = Calendar::currentMonth();
            $this->setMonth($year, $month);

            return;
        }

        if ($until->lessThan($from)) {
            [$from, $until] = [$until, $from];
        }

        if ($from->diffInDays($until) + 1 > OccupancyReport::MAX_NIGHTS) {
            $until = $from->copy()->addDays(OccupancyReport::MAX_NIGHTS - 1);
            $this->rangeClamped = true;
        }

        $this->from = $from->toDateString();
        $this->until = $until->toDateString();
    }
}
