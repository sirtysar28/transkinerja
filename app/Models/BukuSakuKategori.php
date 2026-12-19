<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kategori penerapan Buku Saku Pegawai — kategori pengelompokan catatan
 * buku saku (SOP, kehadiran, kinerja, kesejahteraan, dll).
 *
 * Update 12 Des 2026: jenis-jenis buku saku ditampilkan dengan warna baku
 * Merah, Kuning, Hijau, Biru dan Hitam.
 */
class BukuSakuKategori extends Model
{
    protected $table = 'buku_saku_kategoris';

    /** Jenis-jenis buku saku beserta warnanya (urutan tampil pada menu). */
    public const JENIS_WARNA = [
        'merah' => 'Merah',
        'kuning' => 'Kuning',
        'hijau' => 'Hijau',
        'biru' => 'Biru',
        'hitam' => 'Hitam',
    ];

    protected $fillable = ['kode', 'nama', 'deskripsi', 'warna', 'is_aktif'];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean'];
    }

    public function entris()
    {
        return $this->hasMany(BukuSakuEntri::class, 'kategori_id');
    }

    /** Kelas warna badge sesuai kolom warna kategori (jenis Merah, Kuning, Hijau, Biru, Hitam). */
    public function kelasWarna(): string
    {
        return match ($this->warna) {
            'merah', 'rose' => 'bg-rose-50 text-rose-700 border-rose-200',
            'kuning', 'amber' => 'bg-amber-50 text-amber-700 border-amber-200',
            'hijau', 'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'biru', 'sky', 'cyan' => 'bg-sky-50 text-sky-700 border-sky-200',
            'hitam', 'navy', 'violet' => 'bg-slate-800 text-white border-slate-900',
            default => 'bg-navy-50 text-navy-700 border-navy-100',
        };
    }

    /** Gambar (cover) buku saku per jenis warna — Update 12 Des 2026. */
    public static function gambarJenis(string $warna): string
    {
        return match ($warna) {
            'merah', 'kuning', 'hijau', 'biru', 'hitam' => 'images/bukusaku/'.$warna.'.jpg',
            default => 'images/bukusaku/hitam.jpg',
        };
    }

    /** Kelas latar kartu jenis buku saku (warna lebih pekat untuk panel jenis). */
    public static function kelasJenis(string $warna): string
    {
        return match ($warna) {
            'merah' => 'bg-rose-100 border-rose-300 text-rose-800',
            'kuning' => 'bg-amber-100 border-amber-300 text-amber-800',
            'hijau' => 'bg-emerald-100 border-emerald-300 text-emerald-800',
            'biru' => 'bg-sky-100 border-sky-300 text-sky-800',
            'hitam' => 'bg-slate-800 border-slate-900 text-white',
            default => 'bg-navy-50 border-navy-100 text-navy-700',
        };
    }

    /** Kelas badge kecil di dalam kartu jenis (kontras dengan latar kartu). */
    public static function badgeJenis(string $warna): string
    {
        return match ($warna) {
            'hitam' => 'bg-white/15 text-white border-white/30',
            default => 'bg-white/70 border-current/30',
        };
    }
}
