<?php

namespace App\Models;

use App\Support\Jalali;
use App\Support\StayPricing;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A stay in one unit for one applicant. Its payments are incomes pointing
 * here; what the stay is worth is the sum of those payments.
 *
 * Occupancy rule, used by the calendar and the occupancy report: the stay
 * holds its unit from the check-in night up to (not including) the check-out
 * day. With no check-out yet, it runs as many nights as its payments cover at
 * the unit's floor price, at least one.
 */
class Reservation extends BaseModel
{
    protected $fillable = [
        'unit_id',
        'applicant_name',
        'applicant_mobile',
        'applicant_national_code',
        'guests_count',
        'notes',
        'check_in',
        'check_out',
        'may_extend',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'may_extend' => 'boolean',
            'guests_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // From the session, never the form.
        static::creating(function (self $reservation): void {
            $reservation->created_by ??= Auth::id();
        });
    }

    /**
     * withTrashed so a unit removed later still shows on its old stays.
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Adds payments_sum (total paid) so lists do not query per row.
     */
    public function scopeWithPaidTotal(Builder $query): Builder
    {
        return $query->withSum('payments as payments_sum', 'amount');
    }

    public function paidTotal(): int
    {
        if (array_key_exists('payments_sum', $this->attributes)) {
            return (int) $this->attributes['payments_sum'];
        }

        return $this->relationLoaded('payments')
            ? (int) $this->payments->sum('amount')
            : (int) $this->payments()->sum('amount');
    }

    public function applicantLabel(): string
    {
        return $this->applicant_name ?: 'متقاضی نامشخص';
    }

    /**
     * "علی رضایی — واحد ۴ ساختمان مریم — ۱۴۰۵/۰۹/۱۵"
     */
    public function title(): string
    {
        return $this->applicantLabel()
            .' — واحد '.$this->unit?->unit_number
            .($this->unit?->building ? ' ساختمان '.$this->unit->building->name : '')
            .' — '.Jalali::format($this->check_in);
    }

    /*
     * ---- Stay arithmetic --------------------------------------------------
     */

    public function isOpenEnded(): bool
    {
        return $this->check_out === null;
    }

    public function nights(): ?int
    {
        return StayPricing::nights($this->check_in, $this->check_out);
    }

    public function perNightAmount(): ?int
    {
        return StayPricing::perNight($this->paidTotal(), $this->nights());
    }

    public function nightsCovered(): ?int
    {
        return StayPricing::nightsCovered($this->paidTotal(), $this->unit);
    }

    public function isBelowFloor(): bool
    {
        return StayPricing::isBelowFloor($this->paidTotal(), $this->unit, $this->nights());
    }

    /**
     * The day the unit is free again (exclusive).
     */
    public function occupiedUntil(): ?CarbonInterface
    {
        if ($this->check_in === null) {
            return null;
        }

        if ($this->check_out !== null) {
            return $this->check_out->copy();
        }

        return $this->check_in->copy()->addDays(max(1, (int) $this->nightsCovered()));
    }

    public function occupies(CarbonInterface $date): bool
    {
        $until = $this->occupiedUntil();

        return $until !== null
            && $date->greaterThanOrEqualTo($this->check_in)
            && $date->lessThan($until);
    }

    /**
     * Upcoming / staying / finished, relative to today.
     */
    public function status(): string
    {
        $today = today();

        return match (true) {
            $this->check_in->greaterThan($today) => 'upcoming',
            $this->occupiedUntil()?->greaterThan($today) ?? false => 'staying',
            default => 'finished',
        };
    }

    public const STATUSES = [
        'upcoming' => ['label' => 'آینده', 'color' => 'info'],
        'staying' => ['label' => 'در حال اقامت', 'color' => 'success'],
        'finished' => ['label' => 'پایان یافته', 'color' => 'gray'],
    ];

    /**
     * Other live reservations of the same unit whose stay overlaps
     * [$checkIn, $checkOut). Open stays use their estimated end.
     *
     * @return Collection<int, self>
     */
    public static function overlapping(int $unitId, CarbonInterface $checkIn, ?CarbonInterface $checkOut, ?int $ignoreId = null): Collection
    {
        $end = $checkOut ?? $checkIn->copy()->addDay();

        return static::query()
            ->withPaidTotal()
            ->with('unit')
            ->where('unit_id', $unitId)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->whereDate('check_in', '<', $end)
            ->get()
            ->filter(fn (self $other): bool => $other->occupiedUntil()?->greaterThan($checkIn) ?? false)
            ->values();
    }
}
