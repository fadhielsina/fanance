<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Turns a free-form Indonesian description of a loan into the fields of the loan form.
 */
#[Temperature(0)]
#[Timeout(30)]
class LoanParser implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<int, string>  $categoryNames
     * @param  array<int, string>  $serviceNames
     */
    public function __construct(
        public array $categoryNames,
        public array $serviceNames,
        public string $today,
    ) {}

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        $categories = implode(', ', $this->categoryNames);
        $services = implode(', ', $this->serviceNames);

        return <<<PROMPT
        Kamu mengekstrak data pinjaman/cicilan dari teks berbahasa Indonesia untuk aplikasi pencatatan cicilan.

        Hari ini: {$this->today} (format YYYY-MM-DD).

        Aturan pengisian:
        - category: pilih PERSIS salah satu dari daftar ini: {$categories}. Jika tidak ada yang cocok, isi string kosong.
        - service: pilih PERSIS salah satu dari daftar ini: {$services}. "paylater", "pay later", "cicilan belanja" = Paylater; "pinjaman tunai", "cash", "KTA", "pinjol" = Tunai. Jika tidak jelas, isi string kosong.
        - tenor: jumlah bulan cicilan sebagai bilangan bulat ("6 bulan", "6x", "6 kali" = 6; "1 tahun" = 12). Isi 0 jika tidak disebut.
        - start_date: tanggal jatuh tempo cicilan pertama, format YYYY-MM-DD. Jika tahun tidak disebut, pilih tanggal terdekat yang tidak lebih dari 1 bulan sebelum hari ini. Isi string kosong jika tidak disebut.
        - end_date: tanggal/bulan cicilan terakhir jika disebut ("sampai Mei 2027"), format YYYY-MM-DD. Jika hanya bulan yang disebut, gunakan tanggal yang sama dengan start_date. Isi string kosong jika tidak disebut.
        - amount: nominal cicilan PER BULAN dalam Rupiah, bilangan bulat tanpa titik ("200 ribu", "200rb", "200k" = 200000; "1,5 juta", "1.5jt" = 1500000). Jika yang disebut adalah total pinjaman dan tenor diketahui, bagi total dengan tenor lalu bulatkan. Isi 0 jika tidak disebut.
        - description: catatan singkat dari teks (tujuan pinjaman, barang yang dibeli, dll.) dalam bahasa Indonesia. Isi string kosong jika tidak ada.

        Jangan mengarang nilai yang tidak ada di teks.
        PROMPT;
    }

    /**
     * Get the agent's structured output schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()->required(),
            'service' => $schema->string()->required(),
            'tenor' => $schema->integer()->min(0)->required(),
            'start_date' => $schema->string()->required(),
            'end_date' => $schema->string()->required(),
            'amount' => $schema->integer()->min(0)->required(),
            'description' => $schema->string()->required(),
        ];
    }
}
