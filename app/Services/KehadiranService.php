<?php

namespace App\Services;

use App\Models\KehadiranTpp;
use App\Models\Pengaturan;
use App\Models\PerhitunganTpp;
use App\Models\UnitKerja;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Modul Kehadiran & Kalkulasi TPP (Update 21 November 2026):
 * - baca file Excel rekapitulasi E-Presensi ("REKAPITULASI KEHADIRAN TPP …")
 * - hitung derivasi (terlambat / pulang cepat / menit potongan)
 * - agregasi rekap bulanan per pegawai
 * - kalkulasi tunjangan kinerja & uang makan (Modul Kalkulasi TPP).
 */
class KehadiranService
{
    /** Label kolom yang dikenali pada file rekap E-Presensi. */
    private const HEADER_MAP = [
        'nama' => 'nama',
        'namapegawai' => 'nama',
        'nip' => 'nip',
        'nipnik' => 'nip',
        'nik' => 'nip',
        'tanggal' => 'tanggal',
        'jammasuk' => 'jam_masuk',
        'jampulang' => 'jam_pulang',
        'checkin' => 'check_in',
        'checkout' => 'check_out',
        'ket' => 'ket',
        'keterangan' => 'ket',
        'terlambat' => 'terlambat',
        'plgcepat' => 'plg_cepat',
        'unitkerja' => 'unit',
        'unit' => 'unit',
    ];

    /** Alias nama unit pendek pada berkas rekap → nama unit master baku. */
    private const UNIT_ALIAS = [
        'setjen' => 'Sekretariat Jenderal Kementerian Transmigrasi',
        'balai denpasar' => 'BPPMT Denpasar',
        'bppmt pku' => 'BPPMT Pekanbaru',
        'bppmt pku barat' => 'BPPMT Pekanbaru',
    ];

    // ---------- Pengaturan kalkulasi (default bila belum diatur Superadmin) ----------

    public static function tunkinBruto(): float
    {
        return (float) (Pengaturan::get('tpp_tunkin_bruto', '4000000') ?: 0);
    }

    public static function uangMakanPerHari(): float
    {
        return (float) (Pengaturan::get('tpp_uang_makan', '35000') ?: 0);
    }

    /** Kode kehadiran yang berhak uang makan (pisah koma), default: hadir & dinas. */
    public static function kodeUangMakan(): array
    {
        $raw = Pengaturan::get('tpp_um_kode', 'H,D') ?: 'H,D';

        return array_values(array_filter(array_map('trim', explode(',', strtoupper($raw)))));
    }

    /** Persentase potongan tunkin per hari alpa. */
    public static function potonganAlpaPersen(): float
    {
        return (float) (Pengaturan::get('tpp_potongan_alpa_persen', '5') ?: 0);
    }

    /**
     * Tingkatan (tier) potongan tunkin berdasar menit keterlambatan per hari,
     * sesuai legenda file rekap E-Presensi (0,5% · 1% · 1,5% · 2%).
     * Format: [{maks: 30, persen: 0.5}, …] — maks null = batas terakhir.
     */
    public static function tierPotongan(): array
    {
        $default = [
            ['maks' => 30, 'persen' => 0.5],
            ['maks' => 60, 'persen' => 1.0],
            ['maks' => 90, 'persen' => 1.5],
            ['maks' => null, 'persen' => 2.0],
        ];
        $raw = Pengaturan::get('tpp_potongan_tier');
        if (! $raw) {
            return $default;
        }
        $data = json_decode($raw, true);
        if (! is_array($data) || $data === []) {
            return $default;
        }

        return array_values(array_map(fn ($t) => [
            'maks' => $t['maks'] ?? null,
            'persen' => (float) ($t['persen'] ?? 0),
        ], $data));
    }

    /** Persentase potongan untuk sekian menit keterlambatan (menurut tier). */
    public static function persenPotongan(int $menit): float
    {
        if ($menit <= 0) {
            return 0.0;
        }
        foreach (self::tierPotongan() as $tier) {
            if ($tier['maks'] === null || $menit <= $tier['maks']) {
                return (float) $tier['persen'];
            }
        }

        return 0.0;
    }

    // ---------- Pembacaan file Excel rekap E-Presensi ----------

    /**
     * Baca berkas Excel rekapitulasi kehadiran (.xls/.xlsx) hasil E-Presensi.
     * Mengembalikan [baris => array atribut, kesalahan => array string].
     *
     * Toleran terhadap aneka format rekap per unit kerja (Update 25 Nov 2026):
     * - SEMUA sheet dibaca (mis. berkas Banjarmasin berisi sheet PNS + PPPK);
     * - baris header dapat berulang per blok pegawai / per bagian ("Setditjen" dll.);
     * - sel gabungan: baris lanjutan tanpa Nama/NIP (file BPPMT Pekanbaru) otomatis
     *   mewarisi pegawai pada baris sebelumnya;
     * - waktu dapat berupa pecahan hari Excel ("0,3125" = 07:30) atau teks "07:30",
     *   tanggal serial (46296 = 2026-10-01), "01/10/2026", atau "01-Oct-26";
     * - kode D/CT/S/A/TB/CB/CM/CAP/R pada kolom check-in/out dikenali;
     * - NIP salah ketik beda digit akhir pada satu pegawai dirapikan (modal NIP).
     *
     * $bulan/$tahun (opsional): hanya baris pada periode tsb yang diambil — berkas
     * rekap unit kerja sering menyimpan sisa blok data bulan/bulan-tahun lama
     * (contoh: file Pekanbaru memuat blok Januari, PPKTrans memuat blok 2024-2025).
     */
    public static function bacaExcel(string $path, ?int $bulan = null, ?int $tahun = null): array
    {
        $kesalahan = [];
        $baris = [];

        // Berkas .xlsx rekap dengan banyak sel berformat dapat melewati batas
        // memori default PHP (contoh: rekap Banjarmasin ~0,5 juta sel berformat).
        try { @set_time_limit(600); } catch (\Throwable) {}
        self::naikkanBatasMemori('512M');

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            return [[], ['Berkas tidak dapat dibaca sebagai Excel: '.$e->getMessage()]];
        }

        $bakuLabel = fn ($t) => strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $t));

        foreach (range(0, $spreadsheet->getSheetCount() - 1) as $idxSheet) {
            // Peta kolom per baris header (header dapat berulang antar blok pegawai)
            $kolom = null;
            $namaTerakhir = null;
            $nipTerakhir = null;
            $unitTerakhir = null;

            // Nilai mentah (bukan terformat) agar tanggal/waktu tetap angka serial Excel
            foreach ($spreadsheet->getSheet($idxSheet)->toArray(null, false, true, true) as $row) {
                $norm = [];
                foreach ($row as $key => $val) {
                    if ($val !== null && trim((string) $val) !== '') {
                        $label = $bakuLabel($val);
                        if (isset(self::HEADER_MAP[$label])) {
                            $norm[self::HEADER_MAP[$label]] = $key;
                        }
                    }
                }
                // Baris header valid: minimal ada Nama, NIP/NIK & Tanggal
                if (isset($norm['nama'], $norm['nip'], $norm['tanggal'])) {
                    $kolom = $norm;
                    continue;
                }
                if ($kolom === null) {
                    continue; // belum menemukan header (kop/legenda) — lewati
                }

                $ambil = fn (string $k) => $kolom[$k] ?? null ? ($row[$kolom[$k]] ?? null) : null;

                $nama = trim((string) ($ambil('nama') ?? ''));
                $nip = self::normNip($ambil('nip'));
                $tanggal = self::keTanggal($ambil('tanggal'));

                // Sel gabungan vertikal: baris data tanpa Nama/NIP mewarisi pegawai
                // terakhir yang terlihat pada sheet ini (format berkas BPPMT Pekanbaru).
                if ($tanggal !== null) {
                    if ($nama === '' && $namaTerakhir !== null) {
                        $nama = $namaTerakhir;
                    }
                    if ($nip === null && $nipTerakhir !== null) {
                        $nip = $nipTerakhir;
                    }
                }
                if ($nama !== '' && $nip !== null) {
                    $namaTerakhir = $nama;
                    $nipTerakhir = $nip;
                }
                if ($nama === '' || $nip === null || $tanggal === null) {
                    continue; // baris kosong / catatan kaki / legenda — bukan data harian
                }

                $unit = trim((string) ($ambil('unit') ?? ''));
                if ($unit === '') {
                    $unit = $unitTerakhir ?? '-';
                } else {
                    $unitTerakhir = $unit;
                }
                $unit = self::normUnit($unit) ?: '-';

                $kodeIn = strtoupper(trim((string) ($ambil('check_in') ?? '')));
                $kodeOut = strtoupper(trim((string) ($ambil('check_out') ?? '')));
                $ket = trim((string) ($ambil('ket') ?? ''));

                $kode = 'H';
                $keterangan = [];
                // Keterangan hanya teks bebas — bukan angka potongan ("0,5"/"1,5%")
                if ($ket !== '' && ! is_numeric(str_replace(',', '.', $ket)) && ! preg_match('/^[\d,.%\s]+$/', $ket)) {
                    $keterangan[] = $ket;
                }

                // Kode status pada kolom check-in (mis. "D", "CT", "A") sesuai legenda rekap
                if ($kodeIn !== '' && ! is_numeric(str_replace(',', '.', $kodeIn)) && isset(KehadiranTpp::KODE[$kodeIn])) {
                    $kode = $kodeIn;
                }
                // Kode "R" (rapat) pada check-out hanya menjadi keterangan
                if (in_array($kodeOut, ['R', 'RAPAT'], true)) {
                    $keterangan[] = 'Rapat';
                } elseif ($kodeOut !== '' && ! is_numeric(str_replace(',', '.', $kodeOut)) && isset(KehadiranTpp::KODE[$kodeOut]) && $kode === 'H') {
                    $kode = $kodeOut;
                }

                $atr = [
                    'nip' => $nip,
                    'nama' => self::normNama($nama),
                    'tanggal' => $tanggal->format('Y-m-d'),
                    'bulan' => (int) $tanggal->format('n'),
                    'tahun' => (int) $tanggal->format('Y'),
                    'unit_kerja' => mb_substr($unit, 0, 100),
                    'jam_masuk_jadwal' => self::keJam($ambil('jam_masuk')),
                    'jam_pulang_jadwal' => self::keJam($ambil('jam_pulang')),
                    'check_in' => $kode === 'H' ? self::keJam($ambil('check_in')) : null,
                    'check_out' => $kode === 'H' ? self::keJam($ambil('check_out')) : null,
                    'kode' => $kode,
                    'keterangan' => mb_substr(implode('; ', array_unique(array_filter($keterangan))), 0, 100) ?: null,
                ];
                self::derivasi($atr);
                // Buang blok sisa bulan/tahun lain pada berkas kerja unit
                if (($bulan !== null && $atr['bulan'] !== $bulan) || ($tahun !== null && $atr['tahun'] !== $tahun)) {
                    continue;
                }
                $baris[] = $atr;
            }
        }

        $spreadsheet->disconnectWorksheets();

        if ($baris === [] && $kesalahan === []) {
            $periode = $bulan !== null ? \App\Models\PeriodeLaporan::namaBulan($bulan).($tahun !== null ? ' '.$tahun : '') : null;
            $kesalahan[] = 'Tidak ada baris data kehadiran yang dikenali'.($periode ? " pada periode {$periode}" : '').
                '. Pastikan berkas merupakan rekap E-Presensi dengan kolom Nama, NIP/NIK dan Tanggal.';
        }

        return [self::rapikanNipGanda($baris), $kesalahan];
    }

    /** Naikkan memory_limit PHP bila masih di bawah target (aman bila sudah lebih besar). */
    private static function naikkanBatasMemori(string $target): void
    {
        $keByte = function (string $v): int {
            $v = trim($v);
            if ($v === '' || $v === '-1') {
                return -1;
            }
            $n = (int) $v;
            $sat = strtolower(substr($v, -1));

            return (int) ($n * match ($sat) {
                'g' => 1024 ** 3,
                'm' => 1024 ** 2,
                'k' => 1024,
                default => 1,
            });
        };

        $sekarang = $keByte((string) ini_get('memory_limit'));
        $tujuan = $keByte($target);
        if ($sekarang !== -1 && $sekarang < $tujuan) {
            @ini_set('memory_limit', $target);
        }
    }

    /** Rapikan teks unit kerja: buang spasi ganda & karakter sisa ketik (petik, garis miring). */
    public static function normUnit(string $teks): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', trim($teks)));
        $teks = rtrim($teks, " .,;:'\"`\\/");
        if ($teks === '') {
            return '';
        }

        return self::UNIT_ALIAS[mb_strtolower($teks)] ?? $teks;
    }

    /**
     * Rapikan NIP ganda pada satu berkas: file rekap E-Presensi kadang menyimpan
     * satu pegawai dengan NIP salah ketik yang beda digit akhir (mis. …002 / …003 /
     * …004) sehingga seorang pegawai tampak jadi tiga. Bila nama + unit kerja persis
     * sama namun NIP berbeda dalam berkas yang sama, NIP yang paling sering muncul
     * (modal) dipakai untuk seluruh baris pegawai tersebut.
     */
    private static function rapikanNipGanda(array $baris): array
    {
        $kunci = fn ($b) => mb_strtolower(preg_replace('/[^a-z0-9]+/i', '', $b['nama'].'|'.$b['unit_kerja']));

        $grup = [];
        foreach ($baris as $i => $b) {
            $grup[$kunci($b)][$i] = $b['nip'];
        }

        foreach ($grup as $idxNip) {
            $unik = array_unique($idxNip);
            if (count($unik) <= 1) {
                continue; // tidak ada NIP ganda
            }
            $hitung = array_count_values($idxNip);
            arsort($hitung);
            $nipModal = array_key_first($hitung);
            foreach (array_keys($idxNip) as $i) {
                $baris[$i]['nip'] = $nipModal;
            }
        }

        return $baris;
    }

    /** Simpan hasil bacaan ke database (ganti data lama per pegawai per bulan). */
    public static function simpan(array $baris, ?int $userId = null): array
    {
        $perNipBulan = collect($baris)->groupBy(fn ($b) => $b['nip'].'|'.$b['tahun'].'-'.$b['bulan']);
        $unitCache = [];

        $jmlBaris = 0;
        foreach ($perNipBulan as $grup) {
            $nip = $grup->first()['nip'];

            // Hapus dulu data pegawai-bulan terkait agar import ulang bersih (idempoten),
            // termasuk varian NIP lama salah ketik untuk pegawai (nama+unit) yang sama.
            $contoh = $grup->first();
            KehadiranTpp::where('nip', $nip)
                ->where('bulan', $contoh['bulan'])->where('tahun', $contoh['tahun'])
                ->delete();
            $namaBaku = mb_strtolower($contoh['nama']);
            $unitBaku = mb_strtolower($contoh['unit_kerja']);
            KehadiranTpp::where('bulan', $contoh['bulan'])->where('tahun', $contoh['tahun'])
                ->where('nip', '!=', $nip)
                ->whereRaw('lower(nama) = ?', [$namaBaku])
                ->whereRaw('lower(unit_kerja) = ?', [$unitBaku])
                ->delete();

            // Berkas kerja unit dapat memuat baris ganda pada tanggal yang sama
            // (blok salin-tempel) — ambil satu yang paling informatif per tanggal:
            // kode khusus (D/CT/S/…) > hadir dengan jam absen > hadir tanpa jam.
            $perTanggal = $grup->groupBy('tanggal')->map(fn ($dup) => $dup->reduce(
                fn ($terbaik, $b) => $terbaik === null || self::skorBaris($b) > self::skorBaris($terbaik) ? $b : $terbaik
            ))->values();

            foreach ($perTanggal as $atr) {
                $key = mb_strtolower($atr['unit_kerja']);
                if (! isset($unitCache[$key])) {
                    $unitCache[$key] = self::unitId($atr['unit_kerja']);
                }
                KehadiranTpp::create($atr + ['unit_kerja_id' => $unitCache[$key]]);
                $jmlBaris++;
            }
        }

        if ($userId) {
            \App\Services\AuditService::catat('import', 'Kehadiran TPP', "Import rekap kehadiran E-Presensi: {$perNipBulan->count()} pegawai, {$jmlBaris} baris.", KehadiranTpp::class, null);        }

        return ['pegawai' => $perNipBulan->count(), 'baris' => $jmlBaris];
    }

    /** Skor kekayaan informasi satu baris harian (dipakai dedup baris ganda). */
    private static function skorBaris(array $b): int
    {
        return ($b['kode'] !== 'H' ? 4 : 0) + ($b['check_in'] !== null ? 2 : 0) + ($b['check_out'] !== null ? 1 : 0);
    }

    /** Cari/id unit kerja sesuai teks unit pada file (dibuat bila belum ada).
     *
     * Pencocokan bertingkat: nama persis → kode persis → nama mengandung teks
     * sebagai KATA UTUH (diberi spasi pengaman) — mencegah kekeliruan seperti
     * unit "Itjen" nyasar ke "Ditjen PEMK" karena substring 'itjen'.
     */
    public static function unitId(string $teks): ?int
    {
        $baku = mb_strtolower(preg_replace('/\s+/u', ' ', trim($teks)));
        if ($baku === '' || $baku === '-') {
            return null;
        }

        // Pengaman kata utuh: "Itjen" tidak boleh cocok dengan "Ditjen PEMK".
        // Sintaks penambahan spasi mengikuti driver: MySQL (produksi) & SQLite (pengujian).
        $bungkus = DB::connection()->getDriverName() === 'sqlite'
            ? "' ' || lower(nama) || ' '"
            : "CONCAT(' ', lower(nama), ' ')";

        $unit = UnitKerja::whereRaw('lower(nama) = ?', [$baku])->first()
            ?? UnitKerja::whereRaw('lower(kode) = ?', [$baku])->first()
            ?? UnitKerja::whereRaw("{$bungkus} like ?", ["% {$baku} %"])->first();

        if (! $unit) {
            $unit = UnitKerja::create([
                'kode' => mb_strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]+/u', '', $teks) ?: 'UNIT', 0, 30)),
                'nama' => mb_substr($teks, 0, 100),
                'is_aktif' => true,
            ]);
        }

        return $unit->id;
    }

    // ---------- Derivasi & normalisasi ----------

    /** Hitung terlambat/pulang cepat/menit potongan dari jadwal vs realisasi. */
    public static function derivasi(array &$atr): void
    {
        $atr['terlambat_menit'] = 0;
        $atr['pulang_cepat_menit'] = 0;
        $atr['menit_potongan'] = 0;
        if ($atr['kode'] !== 'H') {
            return; // dinas/cuti/sakit/dll. — tidak dihitung menit potongan
        }

        $toMenit = fn (?string $jam) => $jam ? ((int) substr($jam, 0, 2)) * 60 + (int) substr($jam, 3, 2) : null;
        $jm = $toMenit($atr['jam_masuk_jadwal']);
        $jp = $toMenit($atr['jam_pulang_jadwal']);
        $ci = $toMenit($atr['check_in']);
        $co = $toMenit($atr['check_out']);

        if ($jm !== null && $ci !== null && $ci > $jm) {
            $atr['terlambat_menit'] = $ci - $jm;
        }
        if ($jp !== null && $co !== null && $co < $jp) {
            $atr['pulang_cepat_menit'] = $jp - $co;
        }
        $atr['menit_potongan'] = $atr['terlambat_menit'] + $atr['pulang_cepat_menit'];
    }

    /** NIP hanya digit (buang spasi/titik pada format "19880909 201403 2 002"). */
    public static function normNip(mixed $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $raw = is_float($val) || is_int($val) ? sprintf('%.0f', $val) : (string) $val;
        $nip = preg_replace('/\D+/', '', $raw);

        return ($nip === '' || strlen($nip) < 8) ? null : substr($nip, 0, 30);
    }

    /**
     * Rapikan gelar: file E-Presensi memakai koma/titik-dua sebagai pemisah gelar
     * ("Gilang…, S,I,A, M,M," / "Irawati, S:Si:") → "Gilang…, S.I.A., M.M.".
     */
    public static function normNama(string $nama): string
    {
        $bagian = array_map(fn ($p) => trim(str_replace(':', '.', $p)), explode(',', $nama));
        $bagian = array_values(array_filter($bagian, fn ($p) => $p !== ''));
        if (count($bagian) <= 1) {
            return mb_substr(trim($nama), 0, 150);
        }
        $dasar = array_shift($bagian);
        $gelar = [];
        foreach ($bagian as $g) {
            foreach (array_filter(array_map('trim', explode('.', $g))) as $gg) {
                $gelar[] = $gg;
            }
        }

        return mb_substr($dasar.', '.implode('.', $gelar).'.', 0, 150);
    }

    /** Konversi sel waktu Excel (pecahan hari 0–1, serial >1, atau teks) ke "HH:MM". */
    public static function keJam(mixed $val): ?string
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_numeric($val)) {
            $fraksi = fmod((float) $val, 1.0); // bagian waktu dari serial datetime
            if ($fraksi <= 0) {
                return null;
            }
            $menit = (int) round($fraksi * 24 * 60);

            return sprintf('%02d:%02d', intdiv($menit, 60) % 24, $menit % 60);
        }
        $teks = trim((string) $val);
        if (preg_match('/^(\d{1,2})[:.](\d{2})(?:[:.]\d{2})?\s*([ap]\.?m\.?)?$/i', $teks, $m)) {
            $jam = (int) $m[1];
            $mnt = (int) $m[2];
            if (isset($m[3]) && stripos($m[3], 'p') === 0 && $jam < 12) {
                $jam += 12;
            }
            if ($jam > 23 || $mnt > 59) {
                return null;
            }

            return sprintf('%02d:%02d', $jam, $mnt);
        }

        return null;
    }

    /** Konversi sel tanggal Excel (serial numerik atau teks bebas) ke Carbon. */
    public static function keTanggal(mixed $val): ?Carbon
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_numeric($val)) {
            try {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val));
            } catch (\Throwable) {
                return null;
            }
        }
        $teks = trim((string) $val);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'n/j/Y', 'j/n/Y', 'Y/m/d'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $teks) ?: null;
            } catch (\Throwable) {
                continue;
            }
        }
        try {
            return Carbon::parse($teks);
        } catch (\Throwable) {
            return null;
        }
    }

    // ---------- Rekapitulasi bulanan ----------

    /**
     * Rekap bulanan per pegawai: jumlah hari per kode kehadiran + akumulasi menit
     * potongan. Ini adalah "REKAPITULASI KEHADIRAN … BULAN …" di dalam aplikasi.
     */
    public static function rekapBulan(int $bulan, int $tahun, $query = null): Collection
    {
        $q = ($query ?? KehadiranTpp::query())
            ->where('bulan', $bulan)->where('tahun', $tahun);

        return $q
            ->selectRaw('nip, max(nama) as nama, max(unit_kerja) as unit_kerja, max(unit_kerja_id) as unit_kerja_id')
            ->selectRaw('count(*) as hari_kerja')
            ->selectRaw("sum(case when kode = 'H' then 1 else 0 end) as hadir")
            ->selectRaw("sum(case when kode = 'D' then 1 else 0 end) as dinas")
            ->selectRaw('sum(case when kode in (\'CT\',\'CB\',\'CM\',\'CAP\') then 1 else 0 end) as cuti')
            ->selectRaw("sum(case when kode = 'S' then 1 else 0 end) as sakit")
            ->selectRaw("sum(case when kode = 'A' then 1 else 0 end) as alpa")
            ->selectRaw("sum(case when kode = 'TB' then 1 else 0 end) as tugas_belajar")
            ->selectRaw('sum(case when terlambat_menit > 0 then 1 else 0 end) as terlambat_hari')
            ->selectRaw('sum(menit_potongan) as total_menit_potongan')
            ->groupBy('nip')
            ->orderBy('nama')
            ->get();
    }

    // ---------- Kalkulasi tunjangan kinerja & uang makan ----------

    /**
     * Hitung tunjangan kinerja & uang makan sebulan untuk seluruh pegawai yang
     * punya data kehadiran pada periode tersebut. Hasil disimpan ke perhitungan_tpp.
     *
     * Aturan (mengikuti legenda file rekap E-Presensi, dapat diatur Superadmin):
     * - Potongan tunkin per hari dihitung BERDASARKAN menit keterlambatan hari itu
     *   (0,5% ≤30' · 1% ≤60' · 1,5% ≤90' · 2% >90') — pulang cepat dihitung sama.
     * - Setiap hari ALPA memotong tunkin sekian persen (default 5%) & uang makan hari itu.
     * - Uang makan dibayar untuk hari dengan kode yang ditentukan (default H & D).
     *
     * Update 12 Des 2026: nilai yang telah diubah manual admin (potongan tunkin
     * atau besaran/hari uang makan) dipertahankan dan tidak ditimpa kalkulasi.
     */
    public static function hitungTpp(int $bulan, int $tahun, ?int $userId = null): array
    {
        $bruttoDefault = self::tunkinBruto();
        $uangMakan = self::uangMakanPerHari();
        $kodeUm = self::kodeUangMakan();
        $alpaPersen = self::potonganAlpaPersen();

        $rekap = self::rekapBulan($bulan, $tahun);
        $jml = 0;

        foreach ($rekap as $r) {
            $barisHarian = KehadiranTpp::where('nip', $r->nip)
                ->where('bulan', $bulan)->where('tahun', $tahun)->get();

            // Pertahankan besaran bruto bila admin sudah mengubahnya sebelumnya
            $lama = PerhitunganTpp::where('nip', $r->nip)->where('bulan', $bulan)->where('tahun', $tahun)->first();
            $brutto = $lama?->tunkin_bruto ?: $bruttoDefault;

            $potonganTunkin = 0.0;
            $hariUm = 0;
            foreach ($barisHarian as $h) {
                if (in_array($h->kode, $kodeUm, true)) {
                    $hariUm++;
                }
                if ($h->kode === 'A') {
                    $potonganTunkin += $brutto * $alpaPersen / 100;
                } elseif ($h->kode === 'H') {
                    $potonganTunkin += $brutto * self::persenPotongan($h->menit_potongan) / 100;
                }
            }
            $potonganTunkin = min($potonganTunkin, $brutto); // maksimal 100% tunkin
            $umBruto = $hariUm * $uangMakan;

            // Nilai ubahan manual admin dipertahankan (Update 12 Des 2026)
            if ($lama?->tunkin_manual) {
                $potonganTunkin = min((float) $lama->potongan_tunkin, $brutto);
            }
            if ($lama?->um_manual) {
                $tarifUm = $lama->uang_makan_per_hari > 0 ? (float) $lama->uang_makan_per_hari : $uangMakan;
                $hariUm = (int) $lama->hari_uang_makan;
                $umBruto = $hariUm * $tarifUm;
            } else {
                $tarifUm = $uangMakan;
            }
            $potonganUm = $lama?->um_manual
                ? (float) $lama->potongan_uang_makan
                : $r->alpa * $tarifUm; // hari alpa tidak dibayar uang makan

            PerhitunganTpp::updateOrCreate(
                ['bulan' => $bulan, 'tahun' => $tahun, 'nip' => $r->nip],
                [
                    'nama' => $r->nama,
                    'unit_kerja' => $r->unit_kerja,
                    'unit_kerja_id' => $r->unit_kerja_id,
                    'hari_kerja' => $r->hari_kerja,
                    'hadir' => $r->hadir,
                    'dinas' => $r->dinas,
                    'cuti' => $r->cuti,
                    'sakit' => $r->sakit,
                    'alpa' => $r->alpa,
                    'tugas_belajar' => $r->tugas_belajar,
                    'terlambat_hari' => $r->terlambat_hari,
                    'total_menit_potongan' => $r->total_menit_potongan,
                    'persen_potongan' => $brutto > 0 ? round($potonganTunkin / $brutto * 100, 3) : 0,
                    'tunkin_bruto' => $brutto,
                    'potongan_tunkin' => round($potonganTunkin),
                    'tunkin_manual' => (bool) ($lama?->tunkin_manual ?? false),
                    'uang_makan_per_hari' => $tarifUm,
                    'hari_uang_makan' => $hariUm,
                    'uang_makan_bruto' => $umBruto,
                    'potongan_uang_makan' => $potonganUm,
                    'um_manual' => (bool) ($lama?->um_manual ?? false),
                    'total_diterima' => round($brutto - $potonganTunkin + $umBruto),
                    'dihitung_oleh' => $userId,
                ]
            );
            $jml++;
        }

        // Buang perhitungan pegawai yang datanya sudah tak ada (mis. import ulang)
        PerhitunganTpp::where('bulan', $bulan)->where('tahun', $tahun)
            ->whereNotIn('nip', $rekap->pluck('nip'))->delete();

        if ($userId && $jml) {
            AuditService::catat('hitung', 'Tunjangan TPP', "Kalkulasi tunjangan kinerja & uang makan {$jml} pegawai untuk periode {$bulan}/{$tahun}.", PerhitunganTpp::class, null);
        }

        return ['pegawai' => $jml];
    }

    /** Hitung ulang satu baris perhitungan, menghormati nilai ubahan manual admin (Update 12 Des 2026). */
    public static function hitungUlangSatu(PerhitunganTpp $p): void
    {
        $kodeUm = self::kodeUangMakan();
        $alpaPersen = self::potonganAlpaPersen();

        $potonganTunkin = 0.0;
        $hariUm = 0;
        KehadiranTpp::where('nip', $p->nip)->where('bulan', $p->bulan)->where('tahun', $p->tahun)
            ->each(function (KehadiranTpp $h) use (&$potonganTunkin, &$hariUm, $p, $kodeUm, $alpaPersen) {
                if (in_array($h->kode, $kodeUm, true)) {
                    $hariUm++;
                }
                if ($h->kode === 'A') {
                    $potonganTunkin += $p->tunkin_bruto * $alpaPersen / 100;
                } elseif ($h->kode === 'H') {
                    $potonganTunkin += $p->tunkin_bruto * self::persenPotongan($h->menit_potongan) / 100;
                }
            });

        // Potongan tunkin: pakai ubahan manual bila pernah diatur admin, selain itu otomatis
        $potonganTunkin = $p->tunkin_manual
            ? min((float) $p->potongan_tunkin, $p->tunkin_bruto)
            : min($potonganTunkin, $p->tunkin_bruto);

        // Tarif & hari uang makan: ubahan manual admin, selain itu otomatis dari kehadiran
        $tarifUm = $p->um_manual && $p->uang_makan_per_hari > 0
            ? (float) $p->uang_makan_per_hari
            : self::uangMakanPerHari();
        $hariUm = $p->um_manual ? (int) $p->hari_uang_makan : $hariUm;
        $umBruto = $hariUm * $tarifUm;
        $potonganUm = $p->um_manual
            ? (float) $p->potongan_uang_makan
            : $p->alpa * $tarifUm;

        $p->update([
            'uang_makan_per_hari' => $tarifUm,
            'hari_uang_makan' => $hariUm,
            'uang_makan_bruto' => $umBruto,
            'potongan_uang_makan' => $potonganUm,
            'potongan_tunkin' => round($potonganTunkin),
            'persen_potongan' => $p->tunkin_bruto > 0 ? round($potonganTunkin / $p->tunkin_bruto * 100, 3) : 0,
            'total_diterima' => round($p->tunkin_bruto - $potonganTunkin + $umBruto),
        ]);
    }
}
