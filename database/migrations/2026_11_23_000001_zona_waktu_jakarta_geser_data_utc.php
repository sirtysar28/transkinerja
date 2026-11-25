<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Update 23 Nov 2026 — zona waktu aplikasi diubah dari UTC ke Asia/Jakarta (WIB).
 *
 * Semua nilai datetime yang dibuat server (now()/timestamps: clock-in/out presensi,
 * riwayat persetujuan, notifikasi, OTP, audit log, dsb.) sebelumnya tersimpan
 * dalam UTC. Supaya riwayat lama tetap tampil benar setelah pindah ke WIB,
 * kolom-kolom tsb digeser +7 jam SEKALI saat migrasi ini berjalan.
 *
 * Kolom tanggal murni (tanggal, tanggal_buka, dll) TIDAK digeser — nilainya
 * diinput user dan sudah bermakna tanggal lokal.
 *
 * Catatan: migrasi ini aman diulang pada instalasi baru (tidak ada data lama
 * yang bergeser signifikan pada DB kosong).
 */
return new class extends Migration
{
    public function up(): void
    {
        // [tabel => [kolom datetime buatan-server]]
        $kolomGeser = [
            'presensis' => ['clock_in', 'clock_out', 'created_at', 'updated_at'],
            'log_kegiatans' => ['created_at', 'updated_at'],
            'log_lampirans' => ['created_at', 'updated_at'],
            'approval_logs' => ['created_at', 'updated_at'],
            'audit_logs' => ['created_at', 'updated_at'],
            'app_notifications' => ['created_at', 'dibaca_at', 'updated_at'],
            'otp_codes' => ['kedaluwarsa_at', 'dipakai_at', 'created_at', 'updated_at'],
            'users' => ['last_login_at', 'created_at', 'updated_at'],
            'kehadiran_tpps' => ['created_at', 'updated_at'],
            'perhitungan_tpps' => ['created_at', 'updated_at'],
            'buku_saku_entris' => ['created_at', 'updated_at'],
        ];

        foreach ($kolomGeser as $tabel => $koloms) {
            if (! Schema::hasTable($tabel)) {
                continue;
            }

            $ada = array_values(array_filter(
                $koloms,
                fn ($k) => Schema::hasColumn($tabel, $k)
            ));

            foreach ($ada as $kolom) {
                // Sintaks penambahan 7 jam mengikuti driver: MySQL (produksi) & SQLite (pengujian).
                $geser = DB::connection()->getDriverName() === 'sqlite'
                    ? DB::raw("datetime({$kolom}, '+7 hours')")
                    : DB::raw("DATE_ADD({$kolom}, INTERVAL 7 HOUR)");

                DB::table($tabel)
                    ->whereNotNull($kolom)
                    ->update([$kolom => $geser]);
            }
        }
    }

    public function down(): void
    {
        // Tidak dijalankan balik secara otomatis — menggeser ulang berisiko
        // merusak data yang sudah dicatat dalam WIB setelah migrasi 'up'.
    }
};
