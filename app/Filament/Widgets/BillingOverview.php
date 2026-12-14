<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LoanInstallments\LoanInstallmentResource;
use App\Models\LoanInstallment;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BillingOverview extends StatsOverviewWidget
{
    public const MONTH_COUNT = 3;

    protected static ?int $sort = 1;

    protected ?string $heading = 'Tagihan 3 Bulan';

    protected function getDescription(): ?string
    {
        $months = self::months();

        return $months[0]->translatedFormat('F Y').' - '.$months[self::MONTH_COUNT - 1]->translatedFormat('F Y');
    }

    protected function getColumns(): int|array|null
    {
        return ['default' => 1, 'md' => 3];
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $stats = [];

        foreach (self::months() as $month) {
            $summary = LoanInstallment::dueInMonth($month)
                ->selectRaw('count(*) as installment_count')
                ->selectRaw('coalesce(sum(amount), 0) as total_amount')
                ->selectRaw('coalesce(sum(case when paid_at is null then amount else 0 end), 0) as unpaid_amount')
                ->first();

            $totalAmount = (int) $summary->total_amount;
            $unpaidAmount = (int) $summary->unpaid_amount;

            $stats[] = Stat::make($month->translatedFormat('F Y'), self::formatRupiah($totalAmount))
                ->description(self::unpaidDescription($unpaidAmount, $totalAmount, (int) $summary->installment_count))
                ->descriptionIcon($unpaidAmount > 0 ? Heroicon::OutlinedClock : Heroicon::OutlinedCheckCircle)
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color($unpaidAmount > 0 ? 'warning' : 'success')
                ->url(self::installmentsUrl($month, $month));
        }

        return $stats;
    }

    /**
     * The current month followed by the next months in the report range.
     *
     * @return array<int, CarbonImmutable>
     */
    public static function months(): array
    {
        $currentMonth = CarbonImmutable::today()->startOfMonth();

        return array_map(
            fn (int $offset): CarbonImmutable => $currentMonth->addMonthsNoOverflow($offset),
            range(0, self::MONTH_COUNT - 1),
        );
    }

    protected static function unpaidDescription(int $unpaidAmount, int $totalAmount, int $installmentCount): string
    {
        if ($installmentCount === 0) {
            return 'Tidak ada tagihan';
        }

        if ($unpaidAmount === 0) {
            return "Lunas ({$installmentCount} cicilan)";
        }

        return 'Belum dibayar '.self::formatRupiah($unpaidAmount);
    }

    protected static function installmentsUrl(CarbonImmutable $fromMonth, CarbonImmutable $untilMonth): string
    {
        return LoanInstallmentResource::getUrl('index', [
            'tab' => 'all',
            'filters' => [
                'due_date' => [
                    'from' => $fromMonth->startOfMonth()->toDateString(),
                    'until' => $untilMonth->endOfMonth()->toDateString(),
                ],
            ],
        ]);
    }

    public static function formatRupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
