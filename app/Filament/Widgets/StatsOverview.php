<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\LoanInstallments\LoanInstallmentResource;
use App\Filament\Resources\Services\ServiceResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Category;
use App\Models\LoanInstallment;
use App\Models\Service;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Ringkasan';

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $overdue = LoanInstallment::overdue()
            ->selectRaw('count(*) as installment_count, coalesce(sum(amount), 0) as total_amount')
            ->first();

        $remainingAmount = (int) LoanInstallment::unpaid()->sum('amount');

        return [
            Stat::make('Terlambat', self::formatRupiah((int) $overdue->total_amount))
                ->description("{$overdue->installment_count} cicilan lewat jatuh tempo")
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($overdue->installment_count > 0 ? 'danger' : 'success')
                ->url(LoanInstallmentResource::getUrl('index', ['tab' => 'overdue'])),
            Stat::make('Sisa Pinjaman', self::formatRupiah($remainingAmount))
                ->description('Total cicilan belum dibayar')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('info')
                ->url(LoanInstallmentResource::getUrl('index', ['tab' => 'unpaid'])),
            Stat::make('Kategori', Category::count())
                ->description(Category::active()->count().' aktif')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->icon(Heroicon::OutlinedTag)
                ->color('primary')
                ->url(CategoryResource::getUrl()),
            Stat::make('Layanan', Service::count())
                ->description(Service::active()->count().' aktif')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->icon(Heroicon::OutlinedWallet)
                ->color('success')
                ->url(ServiceResource::getUrl()),
            Stat::make('Pengguna', User::count())
                ->description('Akun terdaftar')
                ->descriptionIcon(Heroicon::OutlinedUserCircle)
                ->icon(Heroicon::OutlinedUsers)
                ->color('info')
                ->url(UserResource::getUrl()),
        ];
    }

    protected static function formatRupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
