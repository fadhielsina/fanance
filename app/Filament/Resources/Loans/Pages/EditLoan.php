<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Models\Loan;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property Loan $record
 */
class EditLoan extends EditRecord
{
    protected static string $resource = LoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['installments'] = LoanForm::installmentRows($this->record);
        $data['input_mode'] = LoanForm::INPUT_MODE_TENOR;
        $data['end_date'] = Loan::dueDateFor($this->record->start_date, $this->record->tenor - 1)->toDateString();

        return $data;
    }

    /**
     * @param  Loan  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $installmentAmounts = LoanForm::pullInstallmentAmounts($data);

        return DB::transaction(function () use ($record, $data, $installmentAmounts): Loan {
            $record->update($data);
            $record->syncInstallments($installmentAmounts);

            return $record;
        });
    }
}
