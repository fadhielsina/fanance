<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Ai\Agents\LoanParser;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

class LoanForm
{
    public const MAX_TENOR = 120;

    public const INPUT_MODE_TENOR = 'tenor';

    public const INPUT_MODE_RANGE = 'range';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Data Pinjaman')
                    ->key('loanData')
                    ->afterHeader([
                        self::fillWithAiAction(),
                    ])
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 12])
                    ->schema([
                        Select::make('category_id')
                            ->label('Kategori')
                            ->relationship(
                                name: 'category',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query, ?Loan $record): Builder => self::onlyActiveOrSelected($query, $record?->category_id),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->columnSpan(['md' => 1, 'lg' => 6]),
                        Select::make('service_id')
                            ->label('Layanan')
                            ->relationship(
                                name: 'service',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query, ?Loan $record): Builder => self::onlyActiveOrSelected($query, $record?->service_id),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->columnSpan(['md' => 1, 'lg' => 6]),
                        ToggleButtons::make('input_mode')
                            ->label('Mode Input')
                            ->options([
                                self::INPUT_MODE_TENOR => 'Tenor',
                                self::INPUT_MODE_RANGE => 'Start → End',
                            ])
                            ->icons([
                                self::INPUT_MODE_TENOR => Heroicon::OutlinedHashtag,
                                self::INPUT_MODE_RANGE => Heroicon::OutlinedCalendarDateRange,
                            ])
                            ->default(self::INPUT_MODE_TENOR)
                            ->grouped()
                            ->live()
                            ->dehydrated(false)
                            ->disabled(fn (?Loan $record): bool => self::isLocked($record))
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::fillEndDateFromTenor($get, $set))
                            ->columnSpanFull(),
                        DatePicker::make('start_date')
                            ->label('Start Tenor')
                            ->disabled(fn (?Loan $record): bool => self::isLocked($record))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                if (self::isRangeMode($get)) {
                                    self::fillTenorFromRange($get, $set);
                                }

                                self::syncInstallments($get, $set);
                            })
                            ->columnSpan(fn (Get $get): array => self::fieldSpan($get)),
                        DatePicker::make('end_date')
                            ->label('End Tenor')
                            ->helperText('Bulan terakhir cicilan.')
                            ->disabled(fn (?Loan $record): bool => self::isLocked($record))
                            ->visible(fn (Get $get): bool => self::isRangeMode($get))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->closeOnDateSelection()
                            ->required()
                            ->afterOrEqual('start_date')
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                self::fillTenorFromRange($get, $set);
                                self::syncInstallments($get, $set);
                            })
                            ->columnSpan(fn (Get $get): array => self::fieldSpan($get)),
                        TextInput::make('tenor')
                            ->label('Tenor')
                            ->disabled(fn (?Loan $record): bool => self::isLocked($record))
                            ->readOnly(fn (Get $get): bool => self::isRangeMode($get))
                            ->helperText(fn (Get $get, ?Loan $record): ?string => match (true) {
                                self::isLocked($record) => 'Tenor, start, end, dan nominal terkunci karena sudah ada cicilan yang dibayar.',
                                self::isRangeMode($get) => 'Dihitung otomatis dari start dan end.',
                                default => null,
                            })
                            ->integer()
                            ->minValue(1)
                            ->maxValue(self::MAX_TENOR)
                            ->suffix('bulan')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                self::syncInstallments($get, $set);
                                self::fillEndDateFromTenor($get, $set);
                            })
                            ->columnSpan(fn (Get $get): array => self::fieldSpan($get)),
                        self::rupiahInput('amount')
                            ->label('Nominal per Bulan')
                            ->disabled(fn (?Loan $record): bool => self::isLocked($record))
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::syncInstallments($get, $set, shouldResetAmounts: true))
                            ->columnSpan(fn (Get $get): array => self::fieldSpan($get)),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->placeholder('Catatan pinjaman (opsional)')
                            ->rows(3)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ]),
                Section::make(fn (Get $get): string => self::previewHeading($get))
                    ->description('Nominal tiap bulan bisa disesuaikan sebelum disimpan. Cicilan bertanda centang sudah dibayar dan tidak bisa diubah.')
                    ->schema([
                        Text::make('Isi tenor, start tenor, dan nominal untuk melihat preview cicilan.')
                            ->visible(fn (Get $get): bool => blank($get('installments'))),
                        Repeater::make('installments')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->table([
                                TableColumn::make('Ke'),
                                TableColumn::make('Jatuh Tempo'),
                                TableColumn::make('Nominal')->markAsRequired(),
                            ])
                            ->schema([
                                TextInput::make('installment_number')
                                    ->disabled(),
                                DatePicker::make('due_date')
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->disabled(),
                                self::rupiahInput('amount')
                                    ->disabled(fn (Get $get, Component $livewire): bool => self::isPaidInstallment($get, $livewire))
                                    ->suffixIcon(fn (Get $get, Component $livewire): ?Heroicon => self::isPaidInstallment($get, $livewire) ? Heroicon::CheckCircle : null)
                                    ->suffixIconColor('success'),
                            ])
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->minItems(1)
                            ->required()
                            ->visible(fn (Get $get): bool => filled($get('installments'))),
                        Text::make(fn (Get $get): string => 'Total: Rp '.self::formatRupiah(self::totalAmount($get('installments'))))
                            ->weight(FontWeight::Bold)
                            ->visible(fn (Get $get): bool => filled($get('installments'))),
                    ]),
            ]);
    }

    /**
     * Rebuild the installment preview from the tenor, start date, and monthly amount.
     *
     * Existing rows keep their key (and edited amount) so saved installments are updated instead of recreated.
     */
    public static function syncInstallments(Get $get, Set $set, bool $shouldResetAmounts = false): void
    {
        $tenor = (int) $get('tenor');
        $startDate = $get('start_date');
        $amount = $get('amount');

        if ($tenor < 1 || $tenor > self::MAX_TENOR || blank($startDate)) {
            $set('installments', []);

            return;
        }

        $existingInstallments = $get('installments') ?? [];
        $existingKeys = array_keys($existingInstallments);
        $existingValues = array_values($existingInstallments);

        $installments = [];

        for ($index = 0; $index < $tenor; $index++) {
            $key = $existingKeys[$index] ?? (string) Str::uuid();

            $installments[$key] = [
                'installment_number' => $index + 1,
                'due_date' => Loan::dueDateFor($startDate, $index)->toDateString(),
                'amount' => $shouldResetAmounts
                    ? $amount
                    : (self::parseRupiah($existingValues[$index]['amount'] ?? null) ?? $amount),
            ];
        }

        $set('installments', $installments);
    }

    /**
     * Header action that asks the AI to read a free-form description and fill the loan form.
     */
    protected static function fillWithAiAction(): Action
    {
        return Action::make('fillWithAi')
            ->label('Isi dengan AI')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->hidden(fn (?Loan $record): bool => self::isLocked($record))
            ->modalHeading('Isi Form dengan AI')
            ->modalDescription('Tulis data pinjaman dengan bahasa sehari-hari. Hasilnya hanya mengisi form, jadi tetap bisa dicek dan diubah sebelum disimpan.')
            ->modalSubmitActionLabel('Isi Form')
            ->schema([
                Textarea::make('prompt')
                    ->label('Data pinjaman')
                    ->placeholder('Contoh: Kredivo paylater beli HP, 6 bulan mulai 12 Desember, 200 ribu per bulan')
                    ->rows(4)
                    ->maxLength(1000)
                    ->required(),
            ])
            ->action(function (array $data, Get $get, Set $set): void {
                try {
                    $result = LoanParser::make(
                        categoryNames: Category::active()->orderBy('name')->pluck('name')->all(),
                        serviceNames: Service::active()->orderBy('name')->pluck('name')->all(),
                        today: today()->toDateString(),
                    )->prompt($data['prompt']);
                } catch (Throwable $exception) {
                    report($exception);

                    Notification::make()
                        ->title('AI gagal membaca data')
                        ->body('Periksa API key di .env atau kuota provider AI, lalu coba lagi. Form tidak diubah.')
                        ->danger()
                        ->send();

                    return;
                }

                $unfilledFields = self::applyAiResult($result->toArray(), $get, $set);

                Notification::make()
                    ->title('Form diisi oleh AI')
                    ->body($unfilledFields === []
                        ? 'Periksa kembali sebelum menyimpan.'
                        : 'Belum terisi: '.implode(', ', $unfilledFields).'. Lengkapi lalu periksa sebelum menyimpan.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Fill the form from the AI's structured result and rebuild the installment preview.
     *
     * @param  array{category?: string, service?: string, tenor?: int, start_date?: string, end_date?: string, amount?: int, description?: string}  $result
     * @return array<int, string> Labels of the fields the AI could not fill.
     */
    protected static function applyAiResult(array $result, Get $get, Set $set): array
    {
        $categoryId = self::findActiveIdByName(Category::query(), $result['category'] ?? '');
        $serviceId = self::findActiveIdByName(Service::query(), $result['service'] ?? '');
        $startDate = self::parseAiDate($result['start_date'] ?? '');
        $endDate = self::parseAiDate($result['end_date'] ?? '');
        $tenor = (int) ($result['tenor'] ?? 0);
        $amount = (int) ($result['amount'] ?? 0);

        if ($tenor < 1 && $startDate && $endDate) {
            $tenor = Loan::tenorBetween($startDate, $endDate);
        }

        $set('category_id', $categoryId);
        $set('service_id', $serviceId);
        $set('input_mode', self::INPUT_MODE_TENOR);
        $set('start_date', $startDate);
        $set('end_date', null);
        $set('tenor', $tenor >= 1 && $tenor <= self::MAX_TENOR ? $tenor : null);
        $set('amount', $amount > 0 ? $amount : null);

        if (filled($result['description'] ?? null)) {
            $set('description', $result['description']);
        }

        self::syncInstallments($get, $set, shouldResetAmounts: true);
        self::fillEndDateFromTenor($get, $set);

        return array_keys(array_filter([
            'Kategori' => $categoryId === null,
            'Layanan' => $serviceId === null,
            'Start Tenor' => $startDate === null,
            'Tenor' => blank($get('tenor')),
            'Nominal' => blank($get('amount')),
        ]));
    }

    /**
     * Match a name from the AI against active master data, ignoring case.
     *
     * @param  Builder<Category>|Builder<Service>  $query
     */
    protected static function findActiveIdByName(Builder $query, string $name): ?int
    {
        if (blank($name)) {
            return null;
        }

        return $query->where('is_active', true)
            ->whereRaw('lower(name) = ?', [Str::lower(trim($name))])
            ->value('id');
    }

    protected static function parseAiDate(string $date): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $date)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    protected static function isRangeMode(Get $get): bool
    {
        return $get('input_mode') === self::INPUT_MODE_RANGE;
    }

    /**
     * Four fields share a row in range mode (start, end, tenor, amount); three in tenor mode.
     *
     * @return array<string, int>
     */
    protected static function fieldSpan(Get $get): array
    {
        return ['md' => 1, 'lg' => self::isRangeMode($get) ? 3 : 4];
    }

    /**
     * In range mode the tenor is the number of months from the start month to the end month, inclusive.
     */
    protected static function fillTenorFromRange(Get $get, Set $set): void
    {
        $startDate = $get('start_date');
        $endDate = $get('end_date');

        if (blank($startDate) || blank($endDate)) {
            return;
        }

        $set('tenor', Loan::tenorBetween($startDate, $endDate));
    }

    /**
     * Keep the end date in step with the tenor, so switching to range mode starts from the current schedule.
     */
    protected static function fillEndDateFromTenor(Get $get, Set $set): void
    {
        $tenor = (int) $get('tenor');
        $startDate = $get('start_date');

        if (self::isRangeMode($get) && filled($get('end_date'))) {
            return;
        }

        if ($tenor < 1 || blank($startDate)) {
            return;
        }

        $set('end_date', Loan::dueDateFor($startDate, $tenor - 1)->toDateString());
    }

    /**
     * A loan with paid installments keeps its tenor, start date, and amount so paid rows stay intact.
     */
    protected static function isLocked(?Loan $record): bool
    {
        return $record?->hasPaidInstallments() ?? false;
    }

    /**
     * Whether the installment row belongs to a saved loan and has already been paid.
     */
    protected static function isPaidInstallment(Get $get, Component $livewire): bool
    {
        $loan = $livewire instanceof EditRecord ? $livewire->getRecord() : null;

        if (! $loan instanceof Loan) {
            return false;
        }

        return $loan->installments
            ->firstWhere('installment_number', (int) $get('installment_number'))
            ?->isPaid() ?? false;
    }

    /**
     * Turn saved installments into repeater rows for the edit form.
     *
     * @return array<string, array{installment_number: int, due_date: string, amount: int}>
     */
    public static function installmentRows(Loan $loan): array
    {
        return $loan->installments
            ->mapWithKeys(fn (LoanInstallment $installment): array => [
                (string) Str::uuid() => [
                    'installment_number' => $installment->installment_number,
                    'due_date' => $installment->due_date->toDateString(),
                    'amount' => $installment->amount,
                ],
            ])
            ->all();
    }

    /**
     * Pull the per-month amounts (in row order) out of the submitted form data.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, int|string|null>
     */
    public static function pullInstallmentAmounts(array &$data): array
    {
        $installments = $data['installments'] ?? [];
        unset($data['installments']);

        return collect($installments)
            ->map(fn (array $installment): int|string|null => $installment['amount'] ?? null)
            ->values()
            ->all();
    }

    /**
     * Limit options to active records, while keeping the currently selected one available when editing.
     */
    protected static function onlyActiveOrSelected(Builder $query, ?int $selectedId): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where('is_active', true)
            ->when($selectedId, fn (Builder $query): Builder => $query->orWhereKey($selectedId)));
    }

    protected static function previewHeading(Get $get): string
    {
        $categoryName = Category::query()->whereKey($get('category_id'))->value('name');
        $serviceName = Service::query()->whereKey($get('service_id'))->value('name');

        if (blank($categoryName)) {
            return 'Preview Cicilan';
        }

        return filled($serviceName) ? "{$categoryName} ({$serviceName})" : $categoryName;
    }

    /**
     * @param  array<string, array{amount?: int|string|null}>|null  $installments
     */
    protected static function totalAmount(?array $installments): int
    {
        return collect($installments ?? [])->sum(fn (array $installment): int => self::parseRupiah($installment['amount'] ?? null) ?? 0);
    }

    /**
     * A required whole-rupiah input that shows thousand separators (200.000) while storing a plain integer.
     */
    protected static function rupiahInput(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('Rp')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            ->integer()
            ->minValue(1)
            ->required()
            ->live(onBlur: true);
    }

    /**
     * Convert a raw rupiah state such as "200.000" or 200000 into an integer.
     */
    protected static function parseRupiah(mixed $value): ?int
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : (int) $digits;
    }

    public static function formatRupiah(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
