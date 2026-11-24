<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan Buku Saku Pegawai — entri milik seorang pegawai pada kategori
 * penerapan tertentu.
 */
class BukuSakuEntri extends Model
{
    protected $table = 'buku_saku_entris';

    protected $fillable = ['kategori_id', 'user_id', 'judul', 'isi', 'tanggal'];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function kategori()
    {
        return $this->belongsTo(BukuSakuKategori::class, 'kategori_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
