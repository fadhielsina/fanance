<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Resources\LoanInstallments\LoanInstallmentResource;
use App\Models\Loan;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['category', 'service'])
                ->withSum('installments', 'amount')
                ->withSum(['installments as unpaid_installments_sum_amount' => fn (Builder $query): Builder => $query->whereNull('paid_at')], 'amount')
                ->withCount(['installments as paid_installments_count' => fn (Builder $query): Builder => $query->whereNotNull('paid_at')])
                ->withMax('installments', 'due_date'))
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('category.name')
                    ->label('Kategori')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('service.name')
                    ->label('Layanan')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tenor')
                    ->label('Tenor')
                    ->suffix(' bulan')
                    ->sortable(),
                TextColumn::make('start_date')
                    ->label('Start Tenor')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('installments_max_due_date')
                    ->label('Selesai')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Nominal per Bulan')
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->sortable(),
                TextColumn::make('installments_sum_amount')
                    ->label('Total')
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->sortable(),
                TextColumn::make('paid_installments_count')
                    ->label('Dibayar')
                    ->badge()
                    ->formatStateUsing(fn (Loan $record): string => "{$record->paid_installments_count}/{$record->tenor}")
                    ->color(fn (Loan $record): string => match (true) {
                        $record->paid_installments_count >= $record->tenor => 'success',
                        $record->paid_installments_count > 0 => 'info',
                        default => 'gray',
                    })
                    ->alignCenter(),
                TextColumn::make('unpaid_installments_sum_amount')
                    ->label('Sisa')
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->placeholder('Lunas')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(40)
                    ->tooltip(fn (Loan $record): ?string => $record->description)
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name')
                    ->preload(),
                SelectFilter::make('service_id')
                    ->label('Layanan')
                    ->relationship('service', 'name')
                    ->preload(),
            ])
            ->recordActions([
                Action::make('installments')
                    ->label('Cicilan')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('info')
                    ->url(fn (Loan $record): string => LoanInstallmentResource::getUrl('index', [
                        'tab' => 'all',
                        'filters' => ['loan_id' => ['value' => $record->getKey()]],
                    ])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
