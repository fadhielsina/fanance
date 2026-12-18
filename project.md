# Fanance — Spesifikasi Aplikasi

Dokumen ini menjelaskan **apa** yang dilakukan aplikasi Fanance dan **bagaimana aturannya bekerja**, tanpa bergantung pada framework tertentu. Tujuannya: aplikasi bisa dibangun ulang di framework lain (Next.js, Django, Rails, Go, dsb.) hanya dengan mengikuti dokumen ini.

Bagian 1–9 bersifat framework-agnostic. Bagian 10 memetakan spesifikasi ke kode Laravel/Filament yang ada saat ini sebagai referensi.

---

## 1. Ringkasan Aplikasi

Fanance adalah aplikasi pencatatan **pinjaman/cicilan pribadi** (paylater, pinjaman tunai, kartu kredit, dll.).

Pengguna mencatat setiap pinjaman, lalu aplikasi:

1. Membuat **jadwal cicilan bulanan** otomatis dari tenor (atau dari rentang tanggal start → end) dan nominal per bulan.
2. Memungkinkan **nominal tiap bulan disesuaikan** sebelum disimpan (jika satu bulan berbeda).
3. Mencatat **cicilan mana yang sudah dibayar** beserta tanggal bayarnya.
4. Menampilkan **dashboard tagihan**: total tagihan bulan ini dan 2 bulan ke depan, daftar tagihan bulan ini dari jatuh tempo terdekat, cicilan terlambat, dan sisa pinjaman.

Karakteristik:

- Aplikasi **single-tenant / pribadi**: semua user yang login melihat data yang sama (tidak ada kepemilikan data per user).
- Bahasa antarmuka: **Indonesia**.
- Mata uang: **Rupiah**, bilangan bulat (tanpa sen).
- Format tanggal tampilan: **dd/mm/yyyy**. Nama bulan dalam bahasa Indonesia (mis. "Desember 2026").

---

## 2. Istilah

| Istilah | Arti |
|---|---|
| Kategori | Pemberi pinjaman / platform: Kredivo, Shopee, Jenius, Tunaiku, BRI, FIF, BSI, dll. |
| Layanan | Jenis pinjaman: Paylater, Tunai. |
| Pinjaman (Loan) | Satu transaksi pinjaman: kategori + layanan + tenor + start tenor + nominal per bulan. |
| Cicilan (Installment) | Satu tagihan bulanan milik sebuah pinjaman. Jumlahnya = tenor. |
| Tenor | Jumlah bulan cicilan (1–120). |
| Start Tenor | Tanggal jatuh tempo cicilan pertama. |
| End Tenor | Tanggal di bulan cicilan terakhir (hanya alat bantu input, tidak disimpan). |
| Nominal per Bulan | Nominal default setiap cicilan. |
| Lunas / Dibayar | Cicilan yang punya tanggal bayar (`paid_at` terisi). |
| Terlambat | Cicilan belum dibayar dan jatuh temponya sebelum hari ini. |

---

## 3. Model Data

### 3.1 Diagram Relasi

```
users                        (berdiri sendiri, hanya untuk login)

categories 1 ───< loans >─── 1 services
                    │
                    1
                    │
                    ^
            loan_installments
```

- Satu **kategori** punya banyak pinjaman. Kategori tidak boleh dihapus jika masih dipakai pinjaman (RESTRICT).
- Satu **layanan** punya banyak pinjaman. Layanan tidak boleh dihapus jika masih dipakai pinjaman (RESTRICT).
- Satu **pinjaman** punya banyak cicilan. Menghapus pinjaman ikut menghapus semua cicilannya (CASCADE).

### 3.2 Tabel `users`

| Kolom | Tipe | Aturan |
|---|---|---|
| id | bigint PK auto | |
| name | string(255) | wajib |
| email | string(255) | wajib, unik, format email |
| email_verified_at | timestamp | nullable |
| password | string | wajib, disimpan sebagai hash (bcrypt) |
| remember_token | string(100) | nullable |
| created_at, updated_at | timestamp | |

### 3.3 Tabel `categories` (Master Kategori)

| Kolom | Tipe | Aturan |
|---|---|---|
| id | bigint PK auto | |
| name | string(255) | wajib, **unik** |
| description | text | nullable |
| is_active | boolean | default `true` |
| created_at, updated_at | timestamp | |

### 3.4 Tabel `services` (Master Layanan)

Strukturnya sama persis dengan `categories`.

| Kolom | Tipe | Aturan |
|---|---|---|
| id | bigint PK auto | |
| name | string(255) | wajib, **unik** |
| description | text | nullable |
| is_active | boolean | default `true` |
| created_at, updated_at | timestamp | |

### 3.5 Tabel `loans` (Pinjaman)

| Kolom | Tipe | Aturan |
|---|---|---|
| id | bigint PK auto | |
| category_id | FK → categories.id | wajib, ON DELETE RESTRICT |
| service_id | FK → services.id | wajib, ON DELETE RESTRICT |
| tenor | unsigned smallint | wajib, 1–120 |
| start_date | date | wajib; tanggal jatuh tempo cicilan ke-1 |
| amount | unsigned bigint | wajib, ≥ 1; nominal default per bulan (Rupiah) |
| description | text | nullable; catatan bebas |
| created_at, updated_at | timestamp | |

### 3.6 Tabel `loan_installments` (Cicilan)

| Kolom | Tipe | Aturan |
|---|---|---|
| id | bigint PK auto | |
| loan_id | FK → loans.id | wajib, ON DELETE CASCADE |
| installment_number | unsigned smallint | wajib; 1..tenor |
| due_date | date | wajib; tanggal jatuh tempo |
| amount | unsigned bigint | wajib, ≥ 1 (Rupiah) |
| paid_at | date | nullable; terisi = sudah dibayar |
| created_at, updated_at | timestamp | |

Index:
- UNIQUE (`loan_id`, `installment_number`)
- INDEX (`paid_at`, `due_date`), untuk query tagihan belum dibayar / terlambat

### 3.7 Tabel pendukung framework (opsional di framework lain)

`password_reset_tokens`, `sessions` (session di database), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`. Ini bawaan Laravel dan tidak berisi data bisnis.

---

## 4. Data Awal (Seeder)

Seeder bersifat **idempotent**: aman dijalankan berulang dan tidak menggandakan data (cari dulu berdasarkan email/nama, buat jika belum ada).

| Data | Isi |
|---|---|
| User super admin | name: `Fadhiel`, email: `fadhiel@superadmin.com`, password: `bismillah` (di-hash), email terverifikasi |
| Kategori | Kredivo, Shopee, Jenius, Tunaiku, BRI, FIF, BSI (semua aktif) |
| Layanan | Paylater, Tunai (semua aktif) |

> Password seeder hanya untuk development. Ganti di production.

---

## 5. Aturan Bisnis (Inti)

Bagian ini paling penting untuk dipindahkan apa adanya.

### 5.1 Perhitungan tanggal jatuh tempo

Cicilan ke-`n` (n mulai 1) jatuh tempo pada:

```
due_date(n) = start_date + (n - 1) bulan, tanpa overflow
```

"Tanpa overflow" artinya jika tanggalnya tidak ada di bulan tujuan, pakai **tanggal terakhir bulan itu**. Hari aslinya tidak bergeser ke bulan berikutnya.

Contoh:

| Start | Cicilan ke-1 | ke-2 | ke-3 |
|---|---|---|---|
| 12/12/2026 | 12/12/2026 | 12/01/2027 | 12/02/2027 |
| 31/01/2027 | 31/01/2027 | 28/02/2027 | 31/03/2027 |

Catatan: cicilan ke-3 tetap tanggal 31 karena dihitung dari start (`start + 2 bulan`), **bukan** dari cicilan sebelumnya.

### 5.2 Tenor dari rentang Start → End

```
tenor = (tahun_end - tahun_start) * 12 + (bulan_end - bulan_start) + 1
```

- Hanya **bulan dan tahun** yang dihitung. Tanggal (hari) pada End diabaikan.
- Inklusif: bulan start dan bulan end sama-sama dihitung.
- Hasil < 1 dianggap tidak valid.

Contoh: 12/12/2026 → 12/05/2027 = 6; 31/12/2026 → 01/02/2027 = 3; 12/01/2027 → 30/01/2027 = 1.

Kebalikannya, End otomatis untuk mode tenor adalah `due_date(tenor)`.

### 5.3 Status cicilan

```
jika paid_at terisi                    → "Sudah Dibayar"  (hijau)
jika paid_at kosong dan due_date < hari ini → "Terlambat"   (merah)
selain itu                             → "Belum Dibayar"  (kuning)
```

Status **tidak disimpan** di database, selalu dihitung saat ditampilkan.

Query yang dipakai berulang:
- **unpaid**: `paid_at IS NULL`
- **paid**: `paid_at IS NOT NULL`
- **overdue**: `paid_at IS NULL AND due_date < hari_ini`
- **due in month(M)**: `due_date BETWEEN awal_bulan(M) AND akhir_bulan(M)`

### 5.4 Sinkronisasi cicilan saat simpan pinjaman (WAJIB diikuti)

Saat pinjaman dibuat atau diubah, cicilan disimpan dengan algoritma berikut. Input dari form hanya **daftar nominal per baris** (urut sesuai tampilan preview). Tanggal **selalu dihitung ulang di server**, tidak diambil dari input.

```
fungsi syncInstallments(loan, daftar_nominal):
    existing = semua cicilan milik loan, di-index berdasarkan installment_number

    untuk index dari 0 sampai loan.tenor - 1:
        nomor = index + 1
        cicilan = existing[nomor] atau buat baru (loan_id, installment_number = nomor)

        jika cicilan sudah dibayar:
            lewati (JANGAN ubah tanggal/nominal cicilan yang sudah dibayar)

        cicilan.due_date = due_date(loan.start_date, index)      // aturan 5.1
        cicilan.amount   = daftar_nominal[index] jika terisi, selain itu loan.amount
        simpan cicilan

    hapus cicilan milik loan dengan installment_number > loan.tenor
```

- Seluruh proses (simpan pinjaman + sinkron cicilan) dijalankan dalam **satu transaksi database**.
- Cicilan **dicocokkan berdasarkan `installment_number`**, bukan ID baris di form. Ini sengaja: versi awal mencocokkan berdasarkan key baris form, dan menimbulkan error "Duplicate entry" ketika preview sempat dikosongkan lalu diisi ulang.

### 5.5 Penguncian pinjaman yang sudah ada pembayaran

Jika sebuah pinjaman **punya minimal satu cicilan yang sudah dibayar**:

- Field **Mode Input, Start Tenor, End Tenor, Tenor, Nominal per Bulan** dikunci (tidak bisa diubah, tidak ikut disimpan).
- Nominal pada baris cicilan yang **sudah dibayar** dikunci dan diberi ikon centang hijau.
- Nominal pada baris cicilan yang **belum dibayar** tetap bisa diubah.
- **Kategori, Layanan, Deskripsi** tetap bisa diubah.
- Pesan bantuan di field Tenor: "Tenor, start, end, dan nominal terkunci karena sudah ada cicilan yang dibayar."
- Untuk mengubah tenor/start/nominal, pengguna harus membatalkan status dibayar terlebih dahulu.

Server juga menegakkan aturan ini lewat 5.4 (cicilan yang sudah dibayar dilewati), jadi manipulasi request tidak bisa mengubahnya.

### 5.6 Kategori & Layanan nonaktif

- Pilihan Kategori/Layanan di form pinjaman hanya menampilkan yang **aktif**.
- Pengecualian: saat edit, kategori/layanan yang sedang dipakai pinjaman tetap muncul walau sudah nonaktif.

### 5.7 Aturan hapus

| Data | Aturan |
|---|---|
| Kategori / Layanan | Tombol hapus **disembunyikan** jika masih dipakai pinjaman (jumlah pinjaman > 0). Hapus massal yang mengenai data terpakai akan gagal untuk baris tersebut (FK RESTRICT) dan dilaporkan. |
| Pinjaman | Boleh dihapus (dengan konfirmasi); semua cicilannya ikut terhapus. |
| Cicilan | Tidak bisa dihapus/ditambah manual; selalu mengikuti tenor pinjaman. |
| User | User yang sedang login **tidak bisa menghapus dirinya sendiri** (tombol hapus disembunyikan dan barisnya tidak bisa dicentang untuk hapus massal). |

### 5.8 Format & input uang

- Input nominal memakai **mask ribuan dengan titik** saat diketik: `200000` tampil `200.000`, prefix `Rp`.
- Nilai yang disimpan adalah **bilangan bulat murni** (titik dibuang). Parsing aman: buang semua karakter selain digit.
- Tampilan uang di tabel/kartu: `Rp 1.250.000` (locale id-ID, tanpa desimal).

---

## 6. Fitur & Halaman

Semua halaman berada di panel admin `/admin` dan **wajib login**.

### 6.1 Autentikasi

- Halaman login: `/admin/login` (email + password, ada "ingat saya").
- Akses ke `/admin` tanpa login diarahkan ke halaman login.
- Logout tersedia di menu user.
- Tidak ada registrasi publik; user dibuat lewat menu Pengguna atau seeder.

### 6.2 Layout & Navigasi

- Nama aplikasi (brand): **Fanance**. Warna utama: **amber**.
- Sidebar bisa **diciutkan menjadi ikon saja** di desktop. Di mobile, sidebar berupa drawer.
- Urutan grup menu:

| Grup | Menu | Ikon |
|---|---|---|
| (tanpa grup) | Dashboard | home |
| Transaksi | Pinjaman | banknotes |
| Transaksi | Cicilan (+ badge merah jumlah cicilan terlambat, tooltip "Cicilan terlambat") | calendar-days |
| Master Data | Kategori | tag |
| Master Data | Layanan | wallet |
| Pengaturan | Pengguna | users |

### 6.3 Dashboard

Urutan widget dari atas ke bawah:

**A. Widget akun.** Sapaan nama user dan tombol logout (bawaan Filament).

**B. Tagihan 3 Bulan**, berupa 3 kartu dalam satu baris (1 kolom di mobile):

- Deskripsi widget: "Desember 2026 - Februari 2027" (bulan ini s.d. 2 bulan ke depan).
- Satu kartu untuk tiap bulan: **bulan ini, bulan depan, 2 bulan ke depan**.
  - Judul: nama bulan + tahun (mis. "Januari 2027").
  - Nilai: total nominal **semua** cicilan (dibayar + belum) yang jatuh tempo di bulan itu.
  - Keterangan:
    - tidak ada cicilan → "Tidak ada tagihan"
    - semua dibayar → "Lunas (N cicilan)"
    - selain itu → "Belum dibayar Rp X"
  - Warna: kuning jika ada yang belum dibayar, hijau jika tidak.
  - Klik kartu → halaman Cicilan, tab "Semua", filter jatuh tempo dari awal s.d. akhir bulan tersebut.
- Rentang bergeser otomatis setiap ganti bulan.

**C. Tagihan Bulan Ini**, berupa tabel lebar penuh:

- Deskripsi: "<Bulan Tahun> - yang belum dibayar ditampilkan lebih dulu, dari jatuh tempo terdekat".
- Isi: semua cicilan yang jatuh tempo di bulan berjalan.
- **Urutan: belum dibayar dulu (due_date naik), lalu yang sudah dibayar (due_date naik).**
- Kolom:
  - **Jatuh Tempo**: dd/mm/yyyy, dengan keterangan di bawahnya:
    - sudah dibayar → "Dibayar dd/mm/yyyy"
    - selisih hari = 0 → "Hari ini"; = 1 → "Besok"; > 1 → "N hari lagi"; < 0 → "Terlambat N hari"
  - **Pinjaman**: "Kategori (Layanan)", dengan potongan deskripsi pinjaman (maks 40 karakter) bila ada.
  - **Ke**: "n/tenor", mis. "3/6".
  - **Nominal**.
  - **Status**: badge sesuai 5.3.
- Aksi per baris: **Tandai Dibayar** / **Batalkan** (sama dengan halaman Cicilan, lihat 6.5).
- Paginasi: 10 / 25 / 50.
- Kondisi kosong: "Tidak ada tagihan bulan ini", dengan keterangan "Belum ada cicilan yang jatuh tempo di bulan ini."

**D. Ringkasan**, berisi 5 kartu:

| Kartu | Nilai | Keterangan | Klik ke |
|---|---|---|---|
| Terlambat | total nominal cicilan terlambat | "N cicilan lewat jatuh tempo"; merah jika N > 0, hijau jika 0 | Cicilan tab Terlambat |
| Sisa Pinjaman | total nominal semua cicilan belum dibayar | "Total cicilan belum dibayar" | Cicilan tab Belum Dibayar |
| Kategori | jumlah kategori | "N aktif" | Kategori |
| Layanan | jumlah layanan | "N aktif" | Layanan |
| Pengguna | jumlah user | "Akun terdaftar" | Pengguna |

### 6.4 Pinjaman (Transaksi → Pinjaman)

Label: "Pinjaman". Judul record: "Kategori (Layanan)", mis. "Kredivo (Paylater)".

#### 6.4.1 Daftar Pinjaman

- Urutan default: Start Tenor terbaru dulu.
- Kolom:

| Kolom | Isi | Catatan |
|---|---|---|
| Kategori | nama kategori | dapat dicari & diurutkan |
| Layanan | nama layanan (badge) | dapat dicari & diurutkan |
| Tenor | "N bulan" | |
| Start Tenor | dd/mm/yyyy | |
| Selesai | due_date cicilan terakhir (MAX due_date) | |
| Nominal per Bulan | Rupiah | |
| Total | jumlah nominal semua cicilan | |
| Dibayar | badge "jumlah_dibayar/tenor"; hijau jika lunas semua, biru jika sebagian, abu jika belum ada | |
| Sisa | jumlah nominal cicilan belum dibayar; tampil "Lunas" jika kosong | |
| Deskripsi | dipotong 40 karakter, tooltip teks lengkap, "-" jika kosong | dapat dicari, bisa disembunyikan |
| Dibuat | tanggal dibuat | tersembunyi default |

- Filter: **Kategori**, **Layanan**.
- Aksi per baris: **Cicilan** (buka halaman Cicilan tab "Semua" dengan filter pinjaman ini), **Edit**, **Hapus**.
- Aksi massal: Hapus.
- Tombol "Buat Pinjaman" → halaman form.
- Hindari N+1: muat relasi kategori/layanan sekaligus, dan agregat (sum/count/max) dihitung lewat subquery.

#### 6.4.2 Form Pinjaman (Buat & Edit)

Tata letak: **form di atas, preview cicilan di bawah**, keduanya selebar halaman.

**Bagian "Data Pinjaman"** (grid 12 kolom di layar besar, 2 kolom di tablet, 1 kolom di mobile):

| Field | Tipe | Aturan | Perilaku |
|---|---|---|---|
| Kategori | select, bisa dicari | wajib; hanya aktif (lihat 5.6) | perubahan memperbarui judul preview |
| Layanan | select, bisa dicari | wajib; hanya aktif | perubahan memperbarui judul preview |
| Mode Input | tombol pilihan: **Tenor** / **Start → End** | default "Tenor"; tidak disimpan | lihat bawah |
| Start Tenor | date picker (dd/mm/yyyy) | wajib | regenerasi preview |
| End Tenor | date picker | hanya tampil di mode Start → End; wajib; ≥ Start Tenor; tidak disimpan; bantuan "Bulan terakhir cicilan." | hitung ulang tenor (5.2), regenerasi preview |
| Tenor | angka, suffix "bulan" | wajib; bulat; 1–120; **read-only di mode Start → End** (bantuan "Dihitung otomatis dari start dan end.") | regenerasi preview, perbarui End Tenor |
| Nominal per Bulan | uang (mask titik), prefix Rp | wajib; ≥ 1 | **reset semua nominal baris** ke nilai ini |
| Deskripsi | textarea 3 baris | opsional; placeholder "Catatan pinjaman (opsional)" | tetap bisa diedit walau pinjaman terkunci |

Lebar field: Kategori dan Layanan masing-masing setengah baris. Mode Input satu baris penuh. Di mode Tenor: Start, Tenor, Nominal (masing-masing 1/3). Di mode Start → End: Start, End, Tenor, Nominal (masing-masing 1/4). Deskripsi satu baris penuh.

Perilaku Mode Input:
- **Mode Tenor**: isi Start Tenor + Tenor. End Tenor dihitung otomatis di belakang (= due_date terakhir), supaya data siap saat pindah mode.
- **Mode Start → End**: isi Start Tenor + End Tenor; Tenor dihitung otomatis (5.2).
- Pindah ke Start → End saat End masih kosong → End diisi dari tenor saat ini.
- Saat membuka form edit: mode = Tenor, End Tenor terisi = due_date cicilan terakhir.

Kapan sebuah field memicu pembaruan preview (penting untuk UX):
- Field teks/angka (Tenor, Nominal) memicu saat **blur** (keluar dari field), bukan setiap ketikan.
- Date picker dan select memicu saat nilainya berubah.

**Bagian Preview Cicilan:**

- Judul dinamis: "Kategori (Layanan)" jika keduanya terpilih; hanya "Kategori" jika layanan belum dipilih; "Preview Cicilan" jika kategori belum dipilih.
- Deskripsi: "Nominal tiap bulan bisa disesuaikan sebelum disimpan. Cicilan bertanda centang sudah dibayar dan tidak bisa diubah."
- Jika preview kosong: teks "Isi tenor, start tenor, dan nominal untuk melihat preview cicilan."
- Tabel baris (tidak bisa ditambah, dihapus, atau diurutkan manual):

| Ke | Jatuh Tempo | Nominal |
|---|---|---|
| nomor (read-only) | tanggal (read-only) | input uang, **bisa diedit**; wajib ≥ 1 |

- Di bawah tabel: **"Total: Rp X"** (tebal) = jumlah semua nominal baris, diperbarui setiap nominal baris berubah.

**Algoritma regenerasi preview (di sisi form/klien):**

```
fungsi regenerasiPreview(tenor, start_date, nominal, reset_nominal):
    jika tenor < 1 atau tenor > 120 atau start_date kosong:
        preview = []            // kosongkan
        return

    baris_lama = preview saat ini (urut)
    preview_baru = []
    untuk index 0..tenor-1:
        preview_baru[index] = {
            installment_number: index + 1,
            due_date: due_date(start_date, index),                  // aturan 5.1
            amount: reset_nominal ? nominal
                                  : (baris_lama[index].amount jika ada, selain itu nominal)
        }
    preview = preview_baru
```

- Mengubah **Tenor / Start / End** mempertahankan nominal baris yang sudah diedit (berdasarkan posisi).
- Mengubah **Nominal per Bulan** mereset semua nominal baris.
- Jika preview dikosongkan (mis. tenor dihapus), nominal hasil edit manual ikut hilang.

**Simpan:**
- Buat: simpan pinjaman → `syncInstallments(loan, nominal_baris)` dalam satu transaksi → arahkan ke halaman edit/daftar.
- Edit: perbarui field pinjaman yang tidak terkunci → `syncInstallments` dalam satu transaksi.
- Halaman edit punya tombol **Hapus** di header.

#### 6.4.3 Isi Form dengan AI

Tombol **"Isi dengan AI"** (ikon sparkles) di header bagian "Data Pinjaman". Disembunyikan jika pinjaman terkunci (5.5).

1. Modal "Isi Form dengan AI": textarea **Data pinjaman** (wajib, maks 1000 karakter), contoh: "Kredivo paylater beli HP, 6 bulan mulai 12 Desember, 200 ribu per bulan".
2. Teks dikirim ke model AI beserta **daftar nama kategori & layanan aktif** dan **tanggal hari ini**. Model mengembalikan JSON terstruktur:

| Field | Tipe | Arti / nilai kosong |
|---|---|---|
| category | string | salah satu nama kategori aktif; `""` jika tidak cocok |
| service | string | salah satu nama layanan aktif; `""` jika tidak jelas |
| tenor | integer | jumlah bulan; `0` jika tidak disebut |
| start_date | string `YYYY-MM-DD` | jatuh tempo pertama; tahun ditebak = tanggal terdekat; `""` jika tidak disebut |
| end_date | string `YYYY-MM-DD` | bulan cicilan terakhir jika disebut; `""` jika tidak |
| amount | integer | nominal **per bulan**; "200 ribu/200rb/200k" = 200000, "1,5 juta" = 1500000; total ÷ tenor jika yang disebut total; `0` jika tidak disebut |
| description | string | catatan singkat; `""` jika tidak ada |

3. Server memvalidasi hasil sebelum mengisi form:
   - kategori/layanan dicocokkan **tanpa membedakan huruf besar/kecil** ke data **aktif**; tidak cocok → field dibiarkan kosong (AI tidak bisa membuat master data baru);
   - tanggal harus format `YYYY-MM-DD` yang valid;
   - jika tenor 0 tetapi start & end ada → tenor = `tenorBetween(start, end)` (5.2);
   - tenor di luar 1–120 dan nominal ≤ 0 dikosongkan.
4. Form diisi (mode Input = Tenor), preview cicilan dibuat ulang dengan semua nominal = nominal per bulan, End Tenor dihitung.
5. Notifikasi sukses "Form diisi oleh AI", dengan daftar field yang belum terisi bila ada ("Belum terisi: Kategori, Layanan …").
6. Jika AI gagal (API key kosong, kuota habis, timeout): notifikasi merah "AI gagal membaca data", error dicatat di log, **form tidak diubah**.
7. Hasil AI **tidak pernah langsung disimpan**; pengguna tetap menekan Simpan.

Konfigurasi model: suhu 0 (jawaban konsisten), timeout 30 detik. Provider default Gemini, bisa diganti lewat env `AI_PROVIDER` (mis. `groq`, `openai`) dengan key provider tersebut.

### 6.5 Cicilan (Transaksi → Cicilan)

Hanya halaman daftar. Cicilan tidak bisa dibuat, diedit, atau dihapus manual dari sini.

**Tab** (dengan badge jumlah):

| Tab | Isi | Badge |
|---|---|---|
| Belum Dibayar (**default**) | unpaid | jumlah unpaid (kuning) |
| Jatuh Tempo Bulan Ini | unpaid & due in bulan ini | jumlah (biru) |
| Terlambat | overdue | jumlah (merah) |
| Sudah Dibayar | paid | – |
| Semua | semua | – |

**Kolom:** Jatuh Tempo (dd/mm/yyyy, dapat diurutkan, **default urut naik**) · Pinjaman "Kategori (Layanan)" (dapat dicari berdasarkan nama kategori/layanan) · Ke "n/tenor" · Nominal · Status (badge 5.3) · Tanggal Bayar ("-" jika belum).

**Filter:**
- **Pinjaman**: pilihan berformat "Kategori (Layanan) - dd/mm/yyyy start", urut start terbaru.
- **Kategori**, **Layanan**: lewat relasi pinjaman.
- **Rentang jatuh tempo**: "Jatuh tempo dari" / "Jatuh tempo sampai", dengan indikator "Dari dd/mm/yyyy", "Sampai dd/mm/yyyy".

Filter dan tab bisa diisi lewat URL. Ini dipakai oleh tautan dari dashboard dan dari daftar pinjaman:
`?tab=all&filters[loan_id][value]=5&filters[due_date][from]=2026-12-01&filters[due_date][until]=2026-12-31`

**Aksi per baris:**

- **Tandai Dibayar** (hijau, ikon check-circle), hanya muncul jika belum dibayar:
  - Membuka modal "Tandai Cicilan Dibayar" dengan deskripsi "Kategori (Layanan) cicilan ke-N, jatuh tempo dd/mm/yyyy."
  - Field **Tanggal Bayar** (date picker, wajib, default hari ini). Tombol "Simpan".
  - Set `paid_at` = tanggal itu. Notifikasi "Cicilan ditandai sudah dibayar".
- **Batalkan** (abu, ikon panah balik), hanya muncul jika sudah dibayar:
  - Modal konfirmasi "Batalkan Status Dibayar", dengan pesan "Cicilan ini akan kembali berstatus belum dibayar." dan tombol "Ya, batalkan".
  - Set `paid_at` = NULL. Notifikasi "Status dibayar dibatalkan".

**Aksi massal:** **Tandai Dibayar** untuk baris terpilih, dengan modal tanggal bayar (default hari ini). Hanya cicilan yang **belum** dibayar yang diubah (satu query UPDATE). Notifikasi "N cicilan ditandai sudah dibayar". Pilihan dikosongkan setelah selesai.

**Badge menu:** jumlah cicilan terlambat (merah). Disembunyikan jika 0.

### 6.6 Kategori & Layanan (Master Data)

Dua halaman yang identik, berupa halaman tunggal dengan **modal** untuk buat/edit.

- Form:
  - **Nama**: wajib, maks 255, unik (abaikan record sendiri saat edit)
  - **Aktif**: toggle, default aktif
  - **Keterangan**: textarea, opsional
- Tabel, urut nama naik:
  - Nama (dapat dicari & diurutkan)
  - Keterangan (dipotong 50 karakter, "-" jika kosong)
  - **Pinjaman** (badge jumlah pinjaman yang memakai)
  - **Aktif** (toggle langsung di tabel)
  - Dibuat / Diperbarui (tersembunyi default)
- Filter: Status (Aktif / Nonaktif / semua).
- Aksi: Edit, Hapus (disembunyikan jika jumlah pinjaman > 0), hapus massal.

### 6.7 Pengguna (Pengaturan → Pengguna)

Halaman tunggal dengan modal.

- Form:
  - **Nama**: wajib, maks 255
  - **Email**: wajib, format email, unik
  - **Password**: bisa ditampilkan/disembunyikan; minimal 8 karakter; **wajib saat buat**. Saat edit, kosongkan jika tidak ingin mengubah (bantuan "Kosongkan jika tidak ingin mengubah password."). Hanya disimpan jika diisi, dan selalu di-hash.
- Tabel, urut nama:
  - Nama (dapat dicari & diurutkan)
  - Email (dapat dicari, bisa disalin)
  - Dibuat
- Aksi: Edit, Hapus (lihat aturan 5.7), hapus massal.

---

## 7. Alur Pengguna (Flow)

### 7.1 Membuat pinjaman
1. Pinjaman → Buat.
2. Pilih Kategori & Layanan. Judul preview berubah menjadi "Kredivo (Paylater)".
3. Pilih mode:
   - Tenor: isi Start Tenor (12/12/2026) dan Tenor (6).
   - Start → End: isi Start (12/12/2026) dan End (12/05/2027); Tenor terisi 6 otomatis.
4. Isi Nominal per Bulan `200.000`. Preview menampilkan 6 baris (12/12/2026 … 12/05/2027) @ 200.000, Total Rp 1.200.000.
5. (Opsional) Ubah nominal bulan tertentu, mis. bulan ke-3 menjadi 250.000. Total menjadi Rp 1.250.000.
6. (Opsional) Isi Deskripsi.
7. Simpan. Pinjaman dan 6 cicilan tersimpan sesuai preview.

### 7.2 Mengubah pinjaman
1. Pinjaman → Edit. Form terisi data dan preview dari cicilan tersimpan.
2. Jika belum ada pembayaran: tenor/start/nominal bebas diubah, preview menyesuaikan. Saat simpan, cicilan diperbarui per nomor; cicilan di atas tenor baru dihapus; cicilan baru dibuat jika tenor bertambah.
3. Jika sudah ada pembayaran: hanya Kategori, Layanan, Deskripsi, dan nominal cicilan yang belum dibayar yang bisa diubah.

### 7.3 Membayar cicilan
1. Dari Dashboard (tabel Tagihan Bulan Ini) atau menu Cicilan, klik **Tandai Dibayar**.
2. Pilih tanggal bayar (default hari ini), lalu Simpan.
3. Status berubah menjadi "Sudah Dibayar". Kolom Dibayar/Sisa di daftar pinjaman dan kartu dashboard ikut berubah.
4. Salah tandai? Klik **Batalkan**.

### 7.4 Memantau tagihan
- Dashboard: kartu 3 bulan untuk total per bulan, tabel Tagihan Bulan Ini untuk yang harus dibayar dari tanggal terdekat, dan kartu Terlambat.
- Badge merah di menu Cicilan menandakan ada yang terlambat.

---

## 8. Validasi (Ringkasan)

| Field | Aturan |
|---|---|
| Kategori/Layanan nama | wajib, ≤ 255, unik |
| Pinjaman category_id, service_id | wajib, harus ada |
| Tenor | wajib, bilangan bulat, 1–120 |
| Start Tenor | wajib, tanggal |
| End Tenor (mode Start → End) | wajib, ≥ Start Tenor |
| Nominal per Bulan | wajib, bilangan bulat ≥ 1 (setelah titik ribuan dibuang) |
| Nominal tiap cicilan | wajib, bilangan bulat ≥ 1 |
| Preview cicilan | minimal 1 baris |
| Deskripsi pinjaman | opsional, teks |
| Tanggal Bayar | wajib, tanggal |
| User email | wajib, email, unik |
| User password | wajib saat buat, ≥ 8 karakter |

---

## 9. Catatan Non-Fungsional & Pelajaran

- **Performa form edit**: pengecekan "apakah pinjaman terkunci" dipanggil oleh banyak field per render. Hitung **sekali per request** (pakai relasi cicilan yang sudah dimuat), jangan query `EXISTS` per field. Sebelumnya terjadi 16 query berulang per interaksi.
- **Daftar & dashboard**: selalu muat relasi kategori/layanan sekaligus (hindari N+1), dan hitung total/sisa/jumlah dibayar lewat agregat SQL.
- **Server development**: aplikasi berbasis Livewire mengirim banyak request kecil. Server dev single-thread terasa makin lambat saat dipakai intens; gunakan beberapa worker (di sini `PHP_CLI_SERVER_WORKERS=4`).
- **Sinkronisasi cicilan**: cocokkan berdasarkan `installment_number` dan hitung tanggal di server (aturan 5.4).
- **Zona waktu aplikasi: `Asia/Jakarta` (WIB).** Semua perhitungan "hari ini" (status terlambat, "Hari ini/Besok/N hari lagi", bulan berjalan di dashboard) dan timestamp `created_at`/`updated_at` memakai WIB. Kolom `due_date` dan `paid_at` bertipe date (tanpa jam), jadi tidak terpengaruh zona waktu.
- **Locale**: `id` (nama bulan, label UI bawaan framework dalam bahasa Indonesia).

---

## 10. Implementasi Saat Ini (Referensi)

### 10.1 Stack

| Komponen | Versi |
|---|---|
| PHP | 8.6 |
| Laravel | 13.46 |
| Filament (panel admin) | 5.12 |
| Livewire | 4.4 |
| Laravel AI SDK (`laravel/ai`) | 1.6 |
| Database | MySQL 8.0 (`fanance`) |
| Test | Pest 5 (tidak dipakai, pengujian manual) |
| Formatter | Laravel Pint |

Konfigurasi `.env` penting: `AI_PROVIDER=gemini` + `GEMINI_API_KEY=...` (fitur Isi dengan AI), `APP_TIMEZONE=Asia/Jakarta` (dibaca oleh `config/app.php`), `APP_LOCALE=id`, `DB_CONNECTION=mysql`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `PHP_CLI_SERVER_WORKERS=4`.

Menjalankan:
```
composer install
php artisan migrate
php artisan db:seed
php artisan serve        # buka http://localhost:8000/admin
```

### 10.2 Peta File

| Spesifikasi | File |
|---|---|
| Konfigurasi panel (brand, warna, sidebar, grup menu) | `app/Providers/Filament/AdminPanelProvider.php` |
| Model Kategori (+ scope `active`, relasi `loans`) | `app/Models/Category.php` |
| Model Layanan | `app/Models/Service.php` |
| Model Pinjaman: `dueDateFor` (5.1), `tenorBetween` (5.2), `syncInstallments` (5.4), `hasPaidInstallments` (5.5), `pruneInstallmentsBeyondTenor` | `app/Models/Loan.php` |
| Model Cicilan: `isPaid`, `isOverdue`, `markAsPaid`, `markAsUnpaid`, scope `paid`/`unpaid`/`overdue`/`dueInMonth` | `app/Models/LoanInstallment.php` |
| Model User | `app/Models/User.php` |
| Migrasi | `database/migrations/2026_12_14_*` |
| Seeder | `database/seeders/{UserSeeder,CategorySeeder,ServiceSeeder,DatabaseSeeder}.php` |
| Factory (untuk data uji) | `database/factories/*Factory.php` |
| CRUD Kategori | `app/Filament/Resources/Categories/CategoryResource.php` |
| CRUD Layanan | `app/Filament/Resources/Services/ServiceResource.php` |
| CRUD Pengguna | `app/Filament/Resources/Users/UserResource.php` |
| Pinjaman: resource | `app/Filament/Resources/Loans/LoanResource.php` |
| Pinjaman: form, mode input, preview, regenerasi | `app/Filament/Resources/Loans/Schemas/LoanForm.php` |
| Pinjaman: tabel daftar | `app/Filament/Resources/Loans/Tables/LoansTable.php` |
| Agent AI pembaca teks pinjaman (instruksi & skema JSON) | `app/Ai/Agents/LoanParser.php` |
| Konfigurasi provider AI | `config/ai.php` (paket `laravel/ai`) |
| Pinjaman: simpan baru | `app/Filament/Resources/Loans/Pages/CreateLoan.php` |
| Pinjaman: isi form edit & simpan | `app/Filament/Resources/Loans/Pages/EditLoan.php` |
| Cicilan: resource (+ badge menu) | `app/Filament/Resources/LoanInstallments/LoanInstallmentResource.php` |
| Cicilan: tab | `app/Filament/Resources/LoanInstallments/Pages/ListLoanInstallments.php` |
| Cicilan: tabel, filter, aksi bayar/batal (dipakai juga di dashboard) | `app/Filament/Resources/LoanInstallments/Tables/LoanInstallmentsTable.php` |
| Dashboard: kartu Tagihan 3 Bulan | `app/Filament/Widgets/BillingOverview.php` |
| Dashboard: tabel Tagihan Bulan Ini | `app/Filament/Widgets/CurrentMonthInstallments.php` |
| Dashboard: kartu Ringkasan | `app/Filament/Widgets/StatsOverview.php` |

### 10.3 Rute

| URL | Halaman |
|---|---|
| `/admin/login` | Login |
| `/admin` | Dashboard |
| `/admin/loans` | Daftar pinjaman |
| `/admin/loans/create` | Buat pinjaman |
| `/admin/loans/{id}/edit` | Edit pinjaman |
| `/admin/loan-installments` | Daftar cicilan (tab & filter via query string) |
| `/admin/categories` | Kategori |
| `/admin/services` | Layanan |
| `/admin/users` | Pengguna |

---

## 11. Checklist Pindah Framework

- [ ] Buat skema tabel sesuai Bagian 3 (termasuk unique & index, FK RESTRICT/CASCADE).
- [ ] Seeder idempotent sesuai Bagian 4.
- [ ] Login dengan session; semua halaman wajib login.
- [ ] Fungsi `due_date` tanpa overflow (5.1) dan `tenorBetween` (5.2). Uji: 31/01 → 28/02 → 31/03.
- [ ] Status cicilan dihitung, bukan disimpan (5.3).
- [ ] `syncInstallments` di server + transaksi (5.4). Jangan pakai ID baris form untuk mencocokkan.
- [ ] Penguncian pinjaman yang ada pembayarannya, di UI **dan** server (5.5).
- [ ] Filter kategori/layanan aktif di form (5.6) dan aturan hapus (5.7).
- [ ] Input uang dengan mask titik, simpan integer (5.8).
- [ ] Form pinjaman: dua mode input, preview yang bisa diedit, total (6.4.2).
- [ ] Halaman Cicilan: tab, filter via URL, aksi bayar/batal/massal (6.5).
- [ ] Dashboard: 3 kartu bulan, tabel Tagihan Bulan Ini (belum dibayar dulu), Ringkasan (6.3).
- [ ] Sidebar bisa diciutkan; label UI dan format Indonesia.
- [ ] (Opsional) Isi form dengan AI: prompt + skema JSON 6.4.3, validasi hasil di server, jangan auto-simpan.
