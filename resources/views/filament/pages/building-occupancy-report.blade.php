@php
    use App\Support\Jalali;
    use App\Support\ReservationCalendar as Calendar;

    $report = $this->report;
    $panel = 'rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
    $percent = fn (float $rate): string => Calendar::fa(number_format($rate * 100, 0)).'٪';
@endphp

<x-filament-panels::page>
    {{-- Filters --}}
    <div class="{{ $panel }} grid gap-4 p-4">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-right" wire:click="previousMonth">ماه قبل</x-filament::button>
            <x-filament::button size="sm" color="gray" wire:click="currentMonth">ماه جاری</x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-left" icon-position="after" wire:click="nextMonth">ماه بعد</x-filament::button>

            @if ($this->rangeClamped)
                <span class="text-sm text-warning-600 dark:text-warning-400">
                    بازه به {{ Calendar::fa(\App\Support\OccupancyReport::MAX_NIGHTS) }} شب محدود شد.
                </span>
            @endif
        </div>
    </div>

    @if (! $report)
        <div class="{{ $panel }} px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
            ساختمانی برای نمایش انتخاب نشده است.
        </div>
    @else
        @php
            $totals = $report->totals();
            $rows = $report->rows();
            $nights = $report->nights();
            $perNight = $report->bookedPerNight();
        @endphp

        <div class="text-sm text-gray-600 dark:text-gray-300">
            ساختمان <span class="font-semibold text-gray-950 dark:text-white">{{ $report->building->name }}</span>
            @if ($report->building->branch) · شعبه {{ $report->building->branch->name }} @endif
            · {{ Calendar::fa(Jalali::format($report->from)) }} تا {{ Calendar::fa(Jalali::format($report->until)) }}
            ({{ Calendar::fa(count($nights)) }} شب)
        </div>

        {{-- Summary --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ([
                ['label' => 'درصد اشغال', 'value' => $percent($totals['rate']), 'tone' => 'text-primary-600 dark:text-primary-400'],
                ['label' => 'شب‌های رزرو شده', 'value' => Calendar::fa(number_format($totals['booked'])), 'tone' => 'text-gray-950 dark:text-white'],
                ['label' => 'شب‌های آزاد', 'value' => Calendar::fa(number_format($totals['free'])), 'tone' => 'text-gray-950 dark:text-white'],
                ['label' => 'تعداد رزرو', 'value' => Calendar::fa(number_format($totals['stays'])), 'tone' => 'text-gray-950 dark:text-white'],
            ] as $tile)
                <div class="{{ $panel }} p-4">
                    <div class="text-sm text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</div>
                    <div class="mt-1 text-2xl font-bold tracking-tight {{ $tile['tone'] }}">{{ $tile['value'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- Per unit --}}
        <div class="{{ $panel }} overflow-hidden">
            @if ($rows->isEmpty())
                <div class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">این ساختمان واحد فعالی ندارد.</div>
            @else
                {{-- Wide ranges scroll inside the card, not the page. --}}
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50 text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                <th class="sticky start-0 z-10 bg-gray-50 px-3 py-2 text-start font-medium dark:bg-gray-900">واحد</th>
                                <th class="whitespace-nowrap px-3 py-2 text-start font-medium">رزرو / قابل رزرو</th>
                                <th class="px-3 py-2 text-start font-medium">اشغال</th>
                                @foreach ($nights as $night)
                                    @php($j = \Morilog\Jalali\Jalalian::fromCarbon($night))
                                    <th @class([
                                        'w-7 min-w-7 px-0 py-2 text-center text-[11px] font-normal',
                                        'text-danger-600 dark:text-danger-400' => $night->isFriday(),
                                    ]) title="{{ Calendar::fa(Jalali::format($night, 'l j F')) }}">
                                        {{ Calendar::fa($j->getDay()) }}
                                        @if ($j->getDay() === 1 || $loop->first)
                                            <div class="text-[10px] text-gray-400">{{ Calendar::MONTHS[$j->getMonth()] }}</div>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($rows as $row)
                                <tr wire:key="unit-{{ $row['unit']->id }}">
                                    <td class="sticky start-0 z-10 whitespace-nowrap bg-white px-3 py-2 font-medium text-gray-950 dark:bg-gray-900 dark:text-white">
                                        واحد {{ $row['unit']->unit_number }}
                                        @unless ($row['unit']->is_active)
                                            <span class="text-xs font-normal text-gray-400">(غیرفعال)</span>
                                        @endunless
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 text-gray-700 dark:text-gray-300">
                                        {{ Calendar::fa($row['booked']) }} / {{ Calendar::fa($row['available']) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-16 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                                <div class="h-full rounded-full bg-primary-500" style="width: {{ round($row['rate'] * 100) }}%"></div>
                                            </div>
                                            <span class="text-xs text-gray-600 dark:text-gray-300">{{ $percent($row['rate']) }}</span>
                                        </div>
                                    </td>
                                    @foreach ($row['nights'] as $date => $stay)
                                        <td class="p-0.5">
                                            @if ($stay)
                                                @php($url = $this->reservationUrl($stay))
                                                <a
                                                    @if ($url) href="{{ $url }}" @endif
                                                    title="{{ Calendar::fa(Jalali::format(\Illuminate\Support\Carbon::parse($date))) }} — رزرو شده{{ $stay->may_extend ? ' (قابل تمدید)' : '' }}"
                                                    @class([
                                                        'block h-6 w-6 rounded',
                                                        'bg-primary-500 hover:bg-primary-600' => ! $stay->isOpenEnded(),
                                                        // Open stays are estimated, so drawn lighter.
                                                        'bg-primary-300 hover:bg-primary-400 dark:bg-primary-500/50' => $stay->isOpenEnded(),
                                                    ])
                                                ></a>
                                            @else
                                                <span
                                                    title="{{ Calendar::fa(Jalali::format(\Illuminate\Support\Carbon::parse($date))) }} — آزاد"
                                                    class="block h-6 w-6 rounded bg-gray-100 dark:bg-white/5"
                                                ></span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>

                        <tfoot>
                            <tr class="border-t border-gray-200 bg-gray-50 text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                <td class="sticky start-0 z-10 bg-gray-50 px-3 py-2 font-medium dark:bg-gray-900">جمع</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ Calendar::fa($totals['booked']) }} / {{ Calendar::fa($totals['available']) }}</td>
                                <td class="px-3 py-2 text-xs">{{ $percent($totals['rate']) }}</td>
                                @foreach ($perNight as $count)
                                    <td class="px-0 py-2 text-center text-[11px] {{ $count ? 'font-semibold text-primary-700 dark:text-primary-300' : 'text-gray-400' }}">
                                        {{ Calendar::fa($count) }}
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="flex flex-wrap items-center gap-4 border-t border-gray-200 px-4 py-3 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary-500"></span> رزرو شده</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-primary-300 dark:bg-primary-500/50"></span> رزرو بدون تاریخ خروج (تخمینی)</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-gray-100 dark:bg-white/5"></span> آزاد</span>
                </div>
            @endif
        </div>
    @endif
</x-filament-panels::page>
