@php
    use App\Support\Jalali;
    use App\Support\ReservationCalendar as Calendar;
    use App\Support\StayPricing;

    $calendar = $this->calendar;
    $days = $calendar->days();
    $totalUnits = $calendar->totalUnits();
    $selected = $this->selectedDate;
    $detail = $selected ? $calendar->dayDetail($selected) : null;

    $monthStays = $calendar->stays()->count();
    $bookedDays = collect($days)->where('stays', '>', 0)->count();
    // Nights already gone (today included) that nobody booked: past month = all, future month = none.
    $missedDays = collect($days)->filter(fn (array $d): bool => $d['stays'] === 0 && $d['date']->lte(today()))->count();

    $panel = 'rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
@endphp

<x-filament-panels::page>
    {{-- Filters and month navigation --}}
    <div class="{{ $panel }} flex flex-wrap items-end gap-3 p-4">
        <div class="flex items-center gap-1">
            {{-- RTL: "previous" sits on the right. --}}
            <x-filament::icon-button icon="heroicon-m-chevron-right" label="ماه قبل" wire:click="previousMonth" color="gray" />
            <div class="min-w-32 text-center text-lg font-bold text-gray-950 dark:text-white">
                {{ Calendar::fa($calendar->title()) }}
            </div>
            <x-filament::icon-button icon="heroicon-m-chevron-left" label="ماه بعد" wire:click="nextMonth" color="gray" />
        </div>

        <x-filament::button size="sm" color="gray" wire:click="goToToday">امروز</x-filament::button>

        <div class="ms-auto flex flex-wrap items-end gap-3">
            <label class="grid gap-1 text-sm text-gray-600 dark:text-gray-300">
                ماه
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="month">
                        @foreach (Calendar::MONTHS as $number => $name)
                            <option value="{{ $number }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label class="grid gap-1 text-sm text-gray-600 dark:text-gray-300">
                سال
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="year">
                        @foreach ($this->yearOptions() as $y)
                            <option value="{{ $y }}">{{ Calendar::fa($y) }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label class="grid gap-1 text-sm text-gray-600 dark:text-gray-300">
                شعبه
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="branch">
                        <option value="">همه شعبه‌ها</option>
                        @foreach ($this->branchOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label class="grid gap-1 text-sm text-gray-600 dark:text-gray-300">
                ساختمان
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="building">
                        <option value="">همه ساختمان‌ها</option>
                        @foreach ($this->buildingOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label class="grid gap-1 text-sm text-gray-600 dark:text-gray-300">
                واحد
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="unit">
                        <option value="">همه واحدها</option>
                        @foreach ($this->unitOptions() as $key => $option)
                            @if (is_array($option))
                                <optgroup label="{{ $key }}">
                                    @foreach ($option as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @else
                                <option value="{{ $key }}">{{ $option }}</option>
                            @endif
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>
    </div>

    {{-- Month summary --}}
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([
            ['label' => 'رزروهای این ماه', 'value' => $monthStays],
            ['label' => 'روزهای دارای رزرو', 'value' => $bookedDays],
            ['label' => 'روزهای خالی سپری‌شده', 'value' => $missedDays, 'hint' => 'روزهای بدون رزرو از اول ماه تا امروز', 'danger' => $missedDays > 0],
            ['label' => 'روزهای بدون رزرو', 'value' => count($days) - $bookedDays],
            ['label' => 'واحدهای فعال', 'value' => $totalUnits],
            // Capacity of the month: every active unit, every night.
            ['label' => 'شب/واحد', 'value' => $totalUnits * count($days), 'hint' => Calendar::fa($totalUnits).' واحد × '.Calendar::fa(count($days)).' شب'],
        ] as $tile)
            <div class="{{ $panel }} p-4">
                <div class="text-sm text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</div>
                <div @class([
                    'mt-1 text-2xl font-bold tracking-tight',
                    'text-danger-600 dark:text-danger-400' => $tile['danger'] ?? false,
                    'text-gray-950 dark:text-white' => ! ($tile['danger'] ?? false),
                ])>{{ Calendar::fa(number_format($tile['value'])) }}</div>
                @isset($tile['hint'])
                    <div class="mt-1 text-xs text-gray-400 dark:text-gray-500">{{ $tile['hint'] }}</div>
                @endisset
            </div>
        @endforeach
    </div>

    {{-- Month grid --}}
    <div class="{{ $panel }} p-2 sm:p-4" wire:loading.class="opacity-60">
        <div class="grid grid-cols-7 gap-1 sm:gap-2">
            @foreach (Calendar::WEEKDAYS as $index => $weekday)
                <div @class([
                    'pb-1 text-center text-xs font-medium sm:text-sm',
                    'text-danger-600 dark:text-danger-400' => $index === 6,
                    'text-gray-500 dark:text-gray-400' => $index !== 6,
                ])>
                    <span class="sm:hidden">{{ mb_substr($weekday, 0, 1) }}</span>
                    <span class="hidden sm:inline">{{ $weekday }}</span>
                </div>
            @endforeach

            @for ($i = 0; $i < $calendar->leadingBlanks(); $i++)
                <div aria-hidden="true"></div>
            @endfor

            @foreach ($days as $cell)
                @php
                    $date = $cell['date']->toDateString();
                    $isSelected = $selected?->toDateString() === $date;
                    $ratio = $totalUnits > 0 ? min(1, $cell['units'] / $totalUnits) : ($cell['stays'] > 0 ? 1 : 0);
                    $isFriday = $cell['date']->isFriday();
                @endphp

                <button
                    type="button"
                    wire:key="day-{{ $date }}"
                    wire:click="selectDay('{{ $date }}')"
                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                    aria-label="{{ Calendar::fa($cell['day']) }} {{ Calendar::MONTHS[$calendar->month] }}: {{ $cell['stays'] ? Calendar::fa($cell['stays']).' رزرو در '.Calendar::fa($cell['buildings']).' ساختمان' : 'بدون رزرو' }}"
                    @class([
                        'group relative flex min-h-16 flex-col items-stretch gap-1 overflow-hidden rounded-lg p-1.5 text-start transition sm:min-h-24 sm:p-2',
                        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                        'bg-primary-50 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:ring-primary-500/30 dark:hover:bg-primary-500/20' => $cell['stays'] > 0,
                        'bg-gray-50 ring-1 ring-gray-950/5 hover:bg-gray-100 dark:bg-white/5 dark:ring-white/10 dark:hover:bg-white/10' => $cell['stays'] === 0,
                        '!ring-2 !ring-primary-600 dark:!ring-primary-400' => $isSelected,
                    ])
                >
                    <span class="flex items-center justify-between gap-1">
                        <span @class([
                            'flex h-6 w-6 items-center justify-center rounded-full text-sm font-semibold sm:h-7 sm:w-7',
                            'bg-primary-600 text-white' => $cell['isToday'],
                            'text-danger-600 dark:text-danger-400' => ! $cell['isToday'] && $isFriday,
                            'text-gray-950 dark:text-white' => ! $cell['isToday'] && ! $isFriday,
                        ])>{{ Calendar::fa($cell['day']) }}</span>

                        @if ($cell['stays'] > 0)
                            {{-- Compact count for phones. --}}
                            <span class="rounded-full bg-primary-600 px-1.5 text-[10px] font-bold leading-4 text-white sm:hidden">{{ Calendar::fa($cell['stays']) }}</span>
                        @endif
                    </span>

                    @if ($cell['stays'] > 0)
                        <span class="hidden flex-col gap-0.5 text-xs text-gray-700 sm:flex dark:text-gray-300">
                            <span><span class="font-semibold text-primary-700 dark:text-primary-300">{{ Calendar::fa($cell['stays']) }}</span> رزرو</span>
                            <span><span class="font-semibold text-primary-700 dark:text-primary-300">{{ Calendar::fa($cell['buildings']) }}</span> ساختمان</span>
                        </span>

                        {{-- Share of active units taken that night. --}}
                        <span class="mt-auto block h-1 w-full overflow-hidden rounded-full bg-primary-100 dark:bg-white/10">
                            <span class="block h-full rounded-full bg-primary-500" style="width: {{ round($ratio * 100) }}%"></span>
                        </span>
                    @else
                        <span class="hidden text-xs text-gray-400 sm:block dark:text-gray-500">آزاد</span>
                    @endif
                </button>
            @endforeach
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-4 px-1 text-xs text-gray-500 dark:text-gray-400">
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary-50 ring-1 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/30"></span> دارای رزرو</span>
            <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-gray-50 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10"></span> بدون رزرو</span>
            <span class="flex items-center gap-1.5"><span class="h-1 w-6 rounded-full bg-primary-500"></span> سهم واحدهای رزرو شده</span>
        </div>
    </div>

    {{-- Selected day --}}
    @if ($detail)
        <div class="{{ $panel }} overflow-hidden" wire:key="detail-{{ $selected->toDateString() }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                <div class="font-semibold text-gray-950 dark:text-white">
                    {{ Calendar::fa(Jalali::format($selected, 'l j F Y')) }}
                </div>
                <div class="flex flex-wrap gap-2 text-sm">
                    <x-filament::badge color="primary">{{ Calendar::fa($detail['stays']->count()) }} رزرو</x-filament::badge>
                    <x-filament::badge color="success">{{ Calendar::fa($detail['reserved']->count()) }} ساختمان رزرو شده</x-filament::badge>
                    <x-filament::badge color="gray">{{ Calendar::fa($detail['free']->count()) }} ساختمان بدون رزرو</x-filament::badge>
                </div>
            </div>

            @forelse ($detail['reserved'] as $row)
                @php($buildingUrl = $this->buildingUrl($row['building']))
                <div class="border-b border-gray-100 last:border-b-0 dark:border-white/5">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                        <span class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                            <x-filament::icon icon="heroicon-m-building-office-2" class="h-4 w-4 text-gray-400" />
                            @if ($buildingUrl)
                                <a href="{{ $buildingUrl }}" class="hover:text-primary-600 hover:underline dark:hover:text-primary-400">ساختمان {{ $row['building']->name }}</a>
                            @else
                                ساختمان {{ $row['building']->name }}
                            @endif
                            @if ($row['building']->branch)
                                <span class="text-sm font-normal text-gray-500 dark:text-gray-400">· شعبه {{ $row['building']->branch->name }}</span>
                            @endif
                        </span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ Calendar::fa($row['units']) }}
                            @if ($row['total']) از {{ Calendar::fa($row['total']) }} @endif
                            واحد رزرو شده
                        </span>
                    </div>

                    <ul class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($row['stays'] as $stay)
                            @php($stayUrl = $this->reservationUrl($stay))
                            <li>
                                <a
                                    @if ($stayUrl) href="{{ $stayUrl }}" @endif
                                    @class([
                                        'flex flex-wrap items-center justify-between gap-2 py-2 pe-4 ps-10 text-sm',
                                        'hover:bg-gray-50 dark:hover:bg-white/5' => $stayUrl,
                                    ])
                                >
                                    <span class="text-gray-800 dark:text-gray-200">
                                        واحد {{ $stay->unit?->unit_number }}
                                        <span class="font-medium">· {{ $stay->applicantLabel() }}</span>
                                        <span class="text-gray-500 dark:text-gray-400">
                                            · {{ Calendar::fa(Jalali::format($stay->check_in)) }}
                                            تا
                                            @if ($stay->check_out)
                                                {{ Calendar::fa(Jalali::format($stay->check_out)) }}
                                            @else
                                                {{ Calendar::fa(Jalali::format($stay->occupiedUntil())) }} (تخمینی)
                                            @endif
                                        </span>
                                    </span>
                                    <span class="flex items-center gap-2">
                                        @if ($stay->may_extend)
                                            <x-filament::badge color="warning" size="sm">قابل تمدید</x-filament::badge>
                                        @endif
                                        @if ($stay->isBelowFloor())
                                            <x-filament::badge color="danger" size="sm">زیر کف قیمت</x-filament::badge>
                                        @endif
                                        <span class="font-medium text-gray-950 dark:text-white">{{ Calendar::fa(StayPricing::toman($stay->paidTotal())) }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">این روز رزروی ندارد.</div>
            @endforelse

            @if ($detail['free']->isNotEmpty())
                <div class="border-t border-gray-200 px-4 py-3 dark:border-white/10">
                    <div class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">ساختمان‌های بدون رزرو</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($detail['free'] as $freeBuilding)
                            @php($freeUrl = $this->buildingUrl($freeBuilding))
                            <a
                                @if ($freeUrl) href="{{ $freeUrl }}" @endif
                                class="rounded-lg bg-gray-50 px-2.5 py-1 text-sm text-gray-700 ring-1 ring-gray-950/5 hover:bg-gray-100 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/10"
                            >
                                {{ $freeBuilding->name }}
                                <span class="text-gray-400 dark:text-gray-500">· {{ Calendar::fa($freeBuilding->active_units_count) }} واحد</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
</x-filament-panels::page>
