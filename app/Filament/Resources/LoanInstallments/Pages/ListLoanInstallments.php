<?php

namespace App\Filament\Resources\LoanInstallments\Pages;

use App\Filament\Resources\LoanInstallments\LoanInstallmentResource;
use App\Models\LoanInstallment;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLoanInstallments extends ListRecords
{
    protected static string $resource = LoanInstallmentResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'unpaid' => Tab::make('Belum Dibayar')
                ->badge(LoanInstallment::unpaid()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->unpaid()),
            'this_month' => Tab::make('Jatuh Tempo Bulan Ini')
                ->badge(LoanInstallment::unpaid()->whereBetween('due_date', [today()->startOfMonth(), today()->endOfMonth()])->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->unpaid()
                    ->whereBetween('due_date', [today()->startOfMonth(), today()->endOfMonth()])),
            'overdue' => Tab::make('Terlambat')
                ->badge(LoanInstallment::overdue()->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->overdue()),
            'paid' => Tab::make('Sudah Dibayar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->paid()),
            'all' => Tab::make('Semua'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'unpaid';
    }
}
