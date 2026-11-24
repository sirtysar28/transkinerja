<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kehadiran harian TPP — hasil import file Excel rekapitulasi E-Presensi
 * (format "REKAPITULASI KEHADIRAN TPP BULAN … TAHUN …").
 */
class KehadiranTpp extends Model
{
    protected $table = 'kehadiran_tpp';

    protected $fillable = [
        'bulan', 'tahun', 'tanggal', 'nip', 'nama', 'unit_kerja', 'unit_kerja_id',
        'jam_masuk_jadwal', 'jam_pulang_jadwal', 'check_in', 'check_out',
        'kode', 'keterangan', 'terlambat_menit', 'pulang_cepat_menit', 'menit_potongan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jam_masuk_jadwal' => 'datetime:H:i',
            'jam_pulang_jadwal' => 'datetime:H:i',
            'check_in' => 'datetime:H:i',
            'check_out' => 'datetime:H:i',
            'terlambat_menit' => 'integer',
            'pulang_cepat_menit' => 'integer',
            'menit_potongan' => 'integer',
        ];
    }

    /** Kode status kehadiran sesuai legenda file rekap E-Presensi. */
    public const KODE = [
        'H' => 'Hadir',
        'D' => 'Dinas / Diklat',
        'CT' => 'Cuti Tahunan',
        'S' => 'Sakit',
        'A' => 'Alpa',
        'TB' => 'Tugas Belajar',
        'CB' => 'Cuti Besar',
        'CM' => 'Cuti Melahirkan',
        'CAP' => 'Cuti Alasan Penting',
    ];

    /** Kode-kode yang tergolong "cuti" pada rekapitulasi. */
    public const KODE_CUTI = ['CT', 'CB', 'CM', 'CAP'];

    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class);
    }

    public function kodeLabel(): string
    {
        return self::KODE[$this->kode] ?? $this->kode;
    }

    /** Warna badge per kode untuk tampilan tabel. */
    public static function warnaKode(string $kode): string
    {
        return match ($kode) {
            'H' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'D' => 'bg-sky-50 text-sky-700 border-sky-200',
            'S' => 'bg-violet-50 text-violet-700 border-violet-200',
            'A' => 'bg-rose-50 text-rose-700 border-rose-200',
            'TB' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
            default => 'bg-amber-50 text-amber-700 border-amber-200', // CT / CB / CM / CAP
        };
    }
}
