<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'service_id', 'tenor', 'start_date', 'amount', 'description'])]
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tenor' => 'integer',
            'start_date' => 'date',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return HasMany<LoanInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('installment_number');
    }

    /**
     * Whether any installment has been paid, which locks the tenor, start date, and amounts.
     *
     * Uses the loaded installments relationship, so repeated checks while rendering a form cost a single query.
     */
    public function hasPaidInstallments(): bool
    {
        return $this->installments->contains(fn (LoanInstallment $installment): bool => $installment->isPaid());
    }

    /**
     * The due date of the installment at the given zero-based position, keeping the start day each month.
     */
    public static function dueDateFor(CarbonInterface|string $startDate, int $index): CarbonImmutable
    {
        return CarbonImmutable::parse($startDate)->addMonthsNoOverflow($index);
    }

    /**
     * The number of monthly installments from the start month to the end month, inclusive.
     */
    public static function tenorBetween(CarbonInterface|string $startDate, CarbonInterface|string $endDate): int
    {
        $start = CarbonImmutable::parse($startDate)->startOfMonth();
        $end = CarbonImmutable::parse($endDate)->startOfMonth();

        return max(0, (int) $start->diffInMonths($end) + 1);
    }

    /**
     * Create or update one installment per tenor month, matched by installment number.
     *
     * Due dates always follow the start date; amounts come from the given list (by position) and fall back to
     * the monthly amount. Paid installments are left untouched, and installments beyond the tenor are removed.
     *
     * @param  array<array-key, int|string|null>  $installmentAmounts
     */
    public function syncInstallments(array $installmentAmounts): void
    {
        $installmentAmounts = array_values($installmentAmounts);
        $existingInstallments = $this->installments()->get()->keyBy('installment_number');

        for ($index = 0; $index < $this->tenor; $index++) {
            $installmentNumber = $index + 1;

            $installment = $existingInstallments->get($installmentNumber)
                ?? $this->installments()->make(['installment_number' => $installmentNumber]);

            if ($installment->isPaid()) {
                continue;
            }

            $installment->fill([
                'due_date' => self::dueDateFor($this->start_date, $index),
                'amount' => filled($installmentAmounts[$index] ?? null) ? (int) $installmentAmounts[$index] : $this->amount,
            ])->save();
        }

        $this->pruneInstallmentsBeyondTenor();
        $this->unsetRelation('installments');
    }

    /**
     * Remove installments that fall outside the current tenor, e.g. after the tenor is shortened.
     */
    public function pruneInstallmentsBeyondTenor(): void
    {
        $this->installments()->where('installment_number', '>', $this->tenor)->delete();
    }
}
