<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LoanInstallmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['loan_id', 'installment_number', 'due_date', 'amount', 'paid_at'])]
class LoanInstallment extends Model
{
    /** @use HasFactory<LoanInstallmentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'installment_number' => 'integer',
            'due_date' => 'date',
            'amount' => 'integer',
            'paid_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function isOverdue(): bool
    {
        return (! $this->isPaid()) && $this->due_date->isBefore(today());
    }

    public function markAsPaid(?Carbon $paidAt = null): void
    {
        $this->update(['paid_at' => $paidAt ?? today()]);
    }

    public function markAsUnpaid(): void
    {
        $this->update(['paid_at' => null]);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function dueInMonth(Builder $query, CarbonInterface $month): void
    {
        $query->whereBetween('due_date', [
            $month->copy()->startOfMonth()->toDateString(),
            $month->copy()->endOfMonth()->toDateString(),
        ]);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function paid(Builder $query): void
    {
        $query->whereNotNull('paid_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function unpaid(Builder $query): void
    {
        $query->whereNull('paid_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereNull('paid_at')->whereDate('due_date', '<', today());
    }
}
