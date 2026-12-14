<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Models\Loan;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateLoan extends CreateRecord
{
    protected static string $resource = LoanResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $installmentAmounts = LoanForm::pullInstallmentAmounts($data);

        return DB::transaction(function () use ($data, $installmentAmounts): Loan {
            $loan = Loan::create($data);
            $loan->syncInstallments($installmentAmounts);

            return $loan;
        });
    }
}
