<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hasil kalkulasi tunjangan kinerja & uang makan bulanan per pegawai TPP —
 * dihitung dari rekap kehadiran (KehadiranTpp) dengan besaran/aturan potongan
 * yang diatur Superadmin (Pengaturan → Tunjangan & Uang Makan).
 */
class PerhitunganTpp extends Model
{
    protected $table = 'perhitungan_tpp';

    protected $fillable = [
        'bulan', 'tahun', 'nip', 'nama', 'unit_kerja', 'unit_kerja_id',
        'hari_kerja', 'hadir', 'dinas', 'cuti', 'sakit', 'alpa', 'tugas_belajar',
        'terlambat_hari', 'total_menit_potongan', 'persen_potongan',
        'tunkin_bruto', 'potongan_tunkin',
        'uang_makan_per_hari', 'hari_uang_makan', 'uang_makan_bruto', 'potongan_uang_makan',
        'total_diterima', 'dihitung_oleh',
    ];

    protected function casts(): array
    {
        return [
            'tunkin_bruto' => 'float',
            'potongan_tunkin' => 'float',
            'uang_makan_per_hari' => 'float',
            'uang_makan_bruto' => 'float',
            'potongan_uang_makan' => 'float',
            'total_diterima' => 'float',
            'persen_potongan' => 'float',
        ];
    }

    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class);
    }

    public function dihitungOleh()
    {
        return $this->belongsTo(User::class, 'dihitung_oleh');
    }
}
