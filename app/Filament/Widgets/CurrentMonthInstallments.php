<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LoanInstallments\Tables\LoanInstallmentsTable;
use App\Models\LoanInstallment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class CurrentMonthInstallments extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Tagihan Bulan Ini')
            ->description(today()->translatedFormat('F Y').' - yang belum dibayar ditampilkan lebih dulu, dari jatuh tempo terdekat')
            ->query(fn (): Builder => LoanInstallment::query()
                ->with(['loan.category', 'loan.service'])
                ->dueInMonth(today()))
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('paid_at is not null')
                ->orderBy('due_date'))
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d/m/Y')
                    ->description(fn (LoanInstallment $record): string => self::dueDescription($record))
                    ->sortable(),
                TextColumn::make('loan.category.name')
                    ->label('Pinjaman')
                    ->formatStateUsing(fn (LoanInstallment $record): string => "{$record->loan->category->name} ({$record->loan->service->name})")
                    ->description(fn (LoanInstallment $record): ?string => $record->loan->description ? str($record->loan->description)->limit(40)->toString() : null),
                TextColumn::make('installment_number')
                    ->label('Ke')
                    ->formatStateUsing(fn (LoanInstallment $record): string => "{$record->installment_number}/{$record->loan->tenor}")
                    ->alignCenter(),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->alignEnd()
                    ->sortable(),
                LoanInstallmentsTable::statusColumn(),
            ])
            ->recordActions([
                LoanInstallmentsTable::markAsPaidAction(),
                LoanInstallmentsTable::markAsUnpaidAction(),
            ])
            ->emptyStateHeading('Tidak ada tagihan bulan ini')
            ->emptyStateDescription('Belum ada cicilan yang jatuh tempo di bulan ini.');
    }

    /**
     * A short, human-readable distance to the due date, or the payment date when already paid.
     */
    protected static function dueDescription(LoanInstallment $installment): string
    {
        if ($installment->isPaid()) {
            return 'Dibayar '.$installment->paid_at->format('d/m/Y');
        }

        $daysUntilDue = (int) today()->diffInDays($installment->due_date, absolute: false);

        return match (true) {
            $daysUntilDue === 0 => 'Hari ini',
            $daysUntilDue === 1 => 'Besok',
            $daysUntilDue > 1 => "{$daysUntilDue} hari lagi",
            default => 'Terlambat '.abs($daysUntilDue).' hari',
        };
    }
}
