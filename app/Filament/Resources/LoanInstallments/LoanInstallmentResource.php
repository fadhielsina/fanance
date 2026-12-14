<?php

namespace App\Filament\Resources\LoanInstallments;

use App\Filament\Resources\LoanInstallments\Pages\ListLoanInstallments;
use App\Filament\Resources\LoanInstallments\Tables\LoanInstallmentsTable;
use App\Models\LoanInstallment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LoanInstallmentResource extends Resource
{
    protected static ?string $model = LoanInstallment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Cicilan';

    protected static ?string $pluralModelLabel = 'Cicilan';

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        if (! $record instanceof LoanInstallment) {
            return static::getModelLabel();
        }

        return "{$record->loan->category->name} ({$record->loan->service->name}) - cicilan ke-{$record->installment_number}";
    }

    public static function getNavigationBadge(): ?string
    {
        $overdueCount = LoanInstallment::overdue()->count();

        return $overdueCount > 0 ? (string) $overdueCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Cicilan terlambat';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return LoanInstallmentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoanInstallments::route('/'),
        ];
    }
}
