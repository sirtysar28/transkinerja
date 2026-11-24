<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Update TRANSKINERJA 21 November 2026
|--------------------------------------------------------------------------
| 1. Modul Rekapitulasi Kehadiran (E-Presensi) — tabel kehadiran_tpp:
|    data hasil import file Excel "REKAPITULASI KEHADIRAN TPP" per hari
|    (jadwal, check-in/out, kode D/CT/S/A/TB/CB/CM/CAP, menit potongan).
| 2. Modul Kalkulasi Tunjangan Kinerja & Uang Makan — tabel perhitungan_tpp:
|    hasil hitung bulanan per pegawai TPP dari rekap kehadiran.
| 3. Modul Kategori Penerapan Buku Saku Pegawai — tabel buku_saku_kategoris
|    + buku_saku_entris (catatan buku saku pegawai per kategori).
*/

return new class extends Migration
{
    public function up(): void
    {
        // ---------- 1. Kehadiran harian TPP (hasil import E-Presensi) ----------
        Schema::create('kehadiran_tpp', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('bulan');
            $table->unsignedSmallInteger('tahun');
            $table->date('tanggal');
            $table->string('nip', 30)->index();
            $table->string('nama', 150);
            $table->string('unit_kerja', 100);
            $table->foreignId('unit_kerja_id')->nullable()->constrained('unit_kerja')->nullOnDelete();
            $table->time('jam_masuk_jadwal')->nullable();
            $table->time('jam_pulang_jadwal')->nullable();
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            // H | D | CT | S | A | TB | CB | CM | CAP (lihat KehadiranTpp::KODE)
            $table->string('kode', 5)->default('H')->index();
            $table->string('keterangan', 100)->nullable();
            $table->unsignedInteger('terlambat_menit')->default(0);
            $table->unsignedInteger('pulang_cepat_menit')->default(0);
            $table->unsignedInteger('menit_potongan')->default(0);
            $table->timestamps();
            $table->unique(['nip', 'tanggal']);
            $table->index(['bulan', 'tahun']);
        });

        // ---------- 2. Perhitungan tunjangan kinerja & uang makan bulanan ----------
        Schema::create('perhitungan_tpp', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('bulan');
            $table->unsignedSmallInteger('tahun');
            $table->string('nip', 30)->index();
            $table->string('nama', 150);
            $table->string('unit_kerja', 100);
            $table->foreignId('unit_kerja_id')->nullable()->constrained('unit_kerja')->nullOnDelete();
            $table->unsignedSmallInteger('hari_kerja')->default(0);
            $table->unsignedSmallInteger('hadir')->default(0);
            $table->unsignedSmallInteger('dinas')->default(0);
            $table->unsignedSmallInteger('cuti')->default(0);
            $table->unsignedSmallInteger('sakit')->default(0);
            $table->unsignedSmallInteger('alpa')->default(0);
            $table->unsignedSmallInteger('tugas_belajar')->default(0);
            $table->unsignedSmallInteger('terlambat_hari')->default(0);
            $table->unsignedInteger('total_menit_potongan')->default(0);
            $table->decimal('persen_potongan', 6, 3)->default(0);
            $table->decimal('tunkin_bruto', 15, 2)->default(0);
            $table->decimal('potongan_tunkin', 15, 2)->default(0);
            $table->decimal('uang_makan_per_hari', 15, 2)->default(0);
            $table->unsignedSmallInteger('hari_uang_makan')->default(0);
            $table->decimal('uang_makan_bruto', 15, 2)->default(0);
            $table->decimal('potongan_uang_makan', 15, 2)->default(0);
            $table->decimal('total_diterima', 15, 2)->default(0);
            $table->foreignId('dihitung_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['bulan', 'tahun', 'nip']);
            $table->index(['bulan', 'tahun']);
        });

        // ---------- 3. Buku Saku Pegawai: kategori & catatan ----------
        Schema::create('buku_saku_kategoris', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama', 100);
            $table->text('deskripsi')->nullable();
            $table->string('warna', 20)->default('navy');
            $table->boolean('is_aktif')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('buku_saku_entris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kategori_id')->constrained('buku_saku_kategoris')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('judul', 150);
            $table->text('isi');
            $table->date('tanggal')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buku_saku_entris');
        Schema::dropIfExists('buku_saku_kategoris');
        Schema::dropIfExists('perhitungan_tpp');
        Schema::dropIfExists('kehadiran_tpp');
    }
};
