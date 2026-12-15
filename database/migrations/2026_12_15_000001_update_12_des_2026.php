<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Update 12 Desember 2026 (Catatan Masukan TRANSKINERJA):
 * 1. Kalkulasi tunjangan kinerja & uang makan dapat diedit manual — penanda
 *    tunkin_manual / um_manual agar nilai ubahan admin dipertahankan saat
 *    kalkulasi dihitung ulang.
 * 2. Catatan kegiatan baru memakai Status Kehadiran "Masuk, Dinas, Sakit,
 *    Cuti" — Sakit/Cuti tidak perlu mengisi rincian kegiatan (output nullable).
 * 3. Jenis-jenis Buku Saku ditampilkan dengan warna baku:
 *    Merah, Kuning, Hijau, Biru dan Hitam.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- 1. Penanda ubahan manual pada kalkulasi TPP ----------
        Schema::table('perhitungan_tpp', function (Blueprint $table) {
            $table->boolean('tunkin_manual')->default(false)->after('total_diterima');
            $table->boolean('um_manual')->default(false)->after('tunkin_manual');
        });

        // ---------- 2. Status kehadiran pada log kegiatan ----------
        Schema::table('log_kegiatans', function (Blueprint $table) {
            $table->string('status_kehadiran', 20)->default('masuk')->after('tanggal')->index();
        });
        // Sakit/Cuti tidak mengisi kegiatan → output boleh kosong
        Schema::table('log_kegiatans', function (Blueprint $table) {
            $table->foreignId('output_id')->nullable()->change();
        });

        // ---------- 3. Bakukan warna kategori buku saku ke 5 jenis ----------
        // Merah, Kuning, Hijau, Biru dan Hitam.
        Schema::table('buku_saku_kategoris', function (Blueprint $table) {
            $table->string('warna', 20)->default('hitam')->change();
        });
        DB::table('buku_saku_kategoris')->update([
            'warna' => DB::raw(<<<'SQL'
case lower(warna)
    when 'rose' then 'merah'
    when 'amber' then 'kuning'
    when 'emerald' then 'hijau'
    when 'sky' then 'biru'
    when 'cyan' then 'biru'
    when 'violet' then 'hijau'
    else 'hitam'
end
SQL),
        ]);
    }

    public function down(): void
    {
        Schema::table('buku_saku_kategoris', function (Blueprint $table) {
            $table->string('warna', 20)->default('navy')->change();
        });
        Schema::table('log_kegiatans', function (Blueprint $table) {
            $table->foreignId('output_id')->nullable(false)->change();
            $table->dropIndex(['status_kehadiran']);
            $table->dropColumn('status_kehadiran');
        });
        Schema::table('perhitungan_tpp', function (Blueprint $table) {
            $table->dropColumn(['tunkin_manual', 'um_manual']);
        });
    }
};
