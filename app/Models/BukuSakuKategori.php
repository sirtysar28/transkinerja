<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kategori penerapan Buku Saku Pegawai — kategori pengelompokan catatan
 * buku saku (SOP, kehadiran, kinerja, kesejahteraan, dll).
 */
class BukuSakuKategori extends Model
{
    protected $table = 'buku_saku_kategoris';

    protected $fillable = ['kode', 'nama', 'deskripsi', 'warna', 'is_aktif'];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean'];
    }

    public function entris()
    {
        return $this->hasMany(BukuSakuEntri::class, 'kategori_id');
    }

    /** Kelas warna badge sesuai kolom warna kategori. */
    public function kelasWarna(): string
    {
        return match ($this->warna) {
            'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'sky' => 'bg-sky-50 text-sky-700 border-sky-200',
            'violet' => 'bg-violet-50 text-violet-700 border-violet-200',
            'amber' => 'bg-amber-50 text-amber-700 border-amber-200',
            'rose' => 'bg-rose-50 text-rose-700 border-rose-200',
            'cyan' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
            default => 'bg-navy-50 text-navy-700 border-navy-100',
        };
    }
}
