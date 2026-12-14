<?php

namespace App\Filament\Resources\LoanInstallments\Tables;

use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class LoanInstallmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['loan.category', 'loan.service']))
            ->defaultSort('due_date')
            ->columns([
                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('loan.category.name')
                    ->label('Pinjaman')
                    ->formatStateUsing(fn (LoanInstallment $record): string => "{$record->loan->category->name} ({$record->loan->service->name})")
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('loan', fn (Builder $query): Builder => $query
                        ->whereHas('category', fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('service', fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%")))),
                TextColumn::make('installment_number')
                    ->label('Ke')
                    ->formatStateUsing(fn (LoanInstallment $record): string => "{$record->installment_number}/{$record->loan->tenor}")
                    ->alignCenter(),
                TextColumn::make('amount')
                    ->label('Nominal')
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->sortable(),
                self::statusColumn(),
                TextColumn::make('paid_at')
                    ->label('Tanggal Bayar')
                    ->date('d/m/Y')
                    ->placeholder('-')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('loan_id')
                    ->label('Pinjaman')
                    ->options(fn (): array => Loan::query()
                        ->with(['category', 'service'])
                        ->orderByDesc('start_date')
                        ->get()
                        ->mapWithKeys(fn (Loan $loan): array => [
                            $loan->id => "{$loan->category->name} ({$loan->service->name}) - {$loan->start_date->format('d/m/Y')}",
                        ])
                        ->all())
                    ->searchable(),
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, int|string $categoryId): Builder => $query->whereHas('loan', fn (Builder $query): Builder => $query->where('category_id', $categoryId)),
                    )),
                SelectFilter::make('service_id')
                    ->label('Layanan')
                    ->options(fn (): array => Service::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, int|string $serviceId): Builder => $query->whereHas('loan', fn (Builder $query): Builder => $query->where('service_id', $serviceId)),
                    )),
                Filter::make('due_date')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Jatuh tempo dari')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('Jatuh tempo sampai')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'], fn (Builder $query, string $date): Builder => $query->whereDate('due_date', '>=', $date))
                        ->when($data['until'], fn (Builder $query, string $date): Builder => $query->whereDate('due_date', '<=', $date)))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['from']) {
                            $indicators[] = 'Dari '.Carbon::parse($data['from'])->format('d/m/Y');
                        }

                        if ($data['until']) {
                            $indicators[] = 'Sampai '.Carbon::parse($data['until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                self::markAsPaidAction(),
                self::markAsUnpaidAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markAsPaid')
                        ->label('Tandai Dibayar')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->modalHeading('Tandai Cicilan Terpilih Dibayar')
                        ->modalSubmitActionLabel('Simpan')
                        ->schema([
                            self::paidAtField(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $updatedCount = LoanInstallment::query()
                                ->whereKey($records->modelKeys())
                                ->unpaid()
                                ->update(['paid_at' => Carbon::parse($data['paid_at'])->toDateString()]);

                            Notification::make()
                                ->title("{$updatedCount} cicilan ditandai sudah dibayar")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    /**
     * Badge showing whether the installment is paid, unpaid, or overdue.
     */
    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Status')
            ->badge()
            ->state(fn (LoanInstallment $record): string => match (true) {
                $record->isPaid() => 'Sudah Dibayar',
                $record->isOverdue() => 'Terlambat',
                default => 'Belum Dibayar',
            })
            ->color(fn (string $state): string => match ($state) {
                'Sudah Dibayar' => 'success',
                'Terlambat' => 'danger',
                default => 'warning',
            });
    }

    /**
     * Mark a single installment as paid on a chosen date.
     */
    public static function markAsPaidAction(): Action
    {
        return Action::make('markAsPaid')
            ->label('Tandai Dibayar')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (LoanInstallment $record): bool => ! $record->isPaid())
            ->modalHeading('Tandai Cicilan Dibayar')
            ->modalDescription(fn (LoanInstallment $record): string => "{$record->loan->category->name} ({$record->loan->service->name}) cicilan ke-{$record->installment_number}, jatuh tempo {$record->due_date->format('d/m/Y')}.")
            ->modalSubmitActionLabel('Simpan')
            ->schema([
                self::paidAtField(),
            ])
            ->action(function (LoanInstallment $record, array $data): void {
                $record->markAsPaid(Carbon::parse($data['paid_at']));

                Notification::make()
                    ->title('Cicilan ditandai sudah dibayar')
                    ->success()
                    ->send();
            });
    }

    /**
     * Revert a paid installment back to unpaid.
     */
    public static function markAsUnpaidAction(): Action
    {
        return Action::make('markAsUnpaid')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (LoanInstallment $record): bool => $record->isPaid())
            ->requiresConfirmation()
            ->modalHeading('Batalkan Status Dibayar')
            ->modalDescription('Cicilan ini akan kembali berstatus belum dibayar.')
            ->modalSubmitActionLabel('Ya, batalkan')
            ->action(function (LoanInstallment $record): void {
                $record->markAsUnpaid();

                Notification::make()
                    ->title('Status dibayar dibatalkan')
                    ->success()
                    ->send();
            });
    }

    protected static function paidAtField(): DatePicker
    {
        return DatePicker::make('paid_at')
            ->label('Tanggal Bayar')
            ->native(false)
            ->displayFormat('d/m/Y')
            ->closeOnDateSelection()
            ->default(today()->toDateString())
            ->required();
    }
}
