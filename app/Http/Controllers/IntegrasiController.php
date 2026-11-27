<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\KehadiranTpp;
use App\Models\PeriodeLaporan;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DigitransService;
use App\Services\KehadiranService;
use Illuminate\Http\Request;

/**
 * Modul Integrasi E-Presensi & DGT — Update 26 November 2026.
 *
 * Sesuai catatan masukan 26 Nov 2026 (KAK): "Pengembangan Modul Integrasi
 * E-Presensi dan DGT" menjadi modul tersendiri dengan menu sendiri —
 * basis data kehadiran pegawai masih menggunakan data Excel yang
 * disampaikan di grup (import rekap E-Presensi), sedangkan DGT (DigiTrans)
 * menyediakan data pegawai & akses login terpusat.
 *
 * - E-Presensi: import file Excel "REKAPITULASI KEHADIRAN TPP …"
 *   + statistik + riwayat import.
 * - DGT: status koneksi, sinkron manual, statistik & riwayat sinkron
 *   (sinkron otomatis tiap 15 menit lewat scheduler).
 */
class IntegrasiController extends Controller
{
    /** Halaman utama modul: status & statistik kedua integrasi + riwayat. */
    public function index()
    {
        $epresensiBaris = KehadiranTpp::count();
        $epresensiPegawai = KehadiranTpp::distinct('nip')->count('nip');
        $importTerakhir = AuditLog::where('modul', 'Kehadiran TPP')->where('aksi', 'import')->orderByDesc('created_at')->first();
        $sinkronTerakhir = AuditLog::where('aksi', 'digitrans-sync')->orderByDesc('created_at')->first();

        // Periode terdata terbaru (untuk info cakupan data E-Presensi)
        $periodeTerdata = KehadiranTpp::query()
            ->selectRaw('tahun, bulan, COUNT(*) AS baris, COUNT(DISTINCT nip) AS pegawai')
            ->groupBy('tahun', 'bulan')
            ->orderByDesc('tahun')->orderByDesc('bulan')
            ->get();

        // Riwayat import E-Presensi & sinkron DGT (audit log)
        $riwayat = AuditLog::with('aktor')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('aksi', 'import')->where('modul', 'Kehadiran TPP'))
                ->orWhere('aksi', 'digitrans-sync'))
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        // Pegawai terhubung DigiTrans (akun lokal bertaut database DGT)
        $digitransPegawai = DigitransService::aktif()
            ? User::whereNotNull('digitrans_id')->count()
            : 0;

        return view('integrasi.index', [
            'epresensi' => [
                'baris' => $epresensiBaris,
                'pegawai' => $epresensiPegawai,
                'import_terakhir' => $importTerakhir?->created_at,
                'periode_terdata' => $periodeTerdata,
            ],
            'digitrans' => [
                'aktif' => DigitransService::aktif(),
                'koneksi' => DigitransService::aktif() ? DigitransService::tesKoneksi() : null,
                'pegawai_tersinkron' => $digitransPegawai,
                'sinkron_terakhir' => $sinkronTerakhir?->created_at,
                'sinkron_otomatis' => (bool) config('digittrans.aktif'),
            ],
            'riwayat' => $riwayat,
            'kodeList' => KehadiranTpp::KODE,
            // Pimpinan memantau status integrasi (read-only); import & sinkron oleh admin unit & superadmin
            'bolehKelola' => auth()->user()->bolehKelolaPegawai(),
        ]);
    }

    /** Import file Excel rekapitulasi kehadiran E-Presensi (.xls/.xlsx). */
    public function import(Request $request)
    {
        $request->validate([
            'berkas' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2100'],
        ], [
            'berkas.required' => 'Pilih berkas Excel rekap kehadiran terlebih dahulu.',
            'berkas.mimes' => 'Berkas harus berformat .xlsx atau .xls (rekap E-Presensi).',
            'berkas.max' => 'Ukuran berkas maksimal 10 MB.',
        ]);

        $bulan = $request->filled('bulan') ? (int) $request->input('bulan') : null;
        $tahun = $request->filled('tahun') ? (int) $request->input('tahun') : null;

        [$baris, $kesalahan] = KehadiranService::bacaExcel($request->file('berkas')->getRealPath(), $bulan, $tahun);

        if ($kesalahan || $baris === []) {
            return back()->with('gagal', 'Import gagal: '.($kesalahan[0] ?? 'tidak ada baris data yang dikenali.'));
        }

        try { @set_time_limit(600); } catch (\Throwable) {}
        $hasil = KehadiranService::simpan($baris, $request->user()->id);

        $periodeTeks = $bulan !== null ? 'periode '.PeriodeLaporan::namaBulan($bulan).($tahun !== null ? ' '.$tahun : '') : 'seluruh periode pada berkas';

        return redirect()->route('integrasi.index')
            ->with('sukses', "Import rekap E-Presensi berhasil ({$periodeTeks}): {$hasil['pegawai']} pegawai, {$hasil['baris']} baris harian tersimpan. Data pegawai-periode yang sama otomatis diperbarui.");
    }

    /** Sinkron manual data pegawai & akun dari database DigiTrans (DGT). */
    public function sinkronDgt(Request $request)
    {
        if (! DigitransService::aktif()) {
            return back()->with('gagal', 'Integrasi DGT (DigiTrans) belum aktif. Superadmin dapat mengaktifkannya lewat konfigurasi DIGITRANS_AKTIF.');
        }

        if (! DigitransService::tesKoneksi()) {
            return back()->with('gagal', 'Koneksi ke database DigiTrans gagal. Periksa konfigurasi DIGITRANS_DB_* atau jalankan php artisan digitrans:cek.');
        }

        $stat = DigitransService::sinkronPegawai();
        AuditService::catat('digitrans-sync', 'Integrasi DGT', sprintf(
            'Sinkron manual dari modul Integrasi: %d diproses, %d dibuat, %d diperbarui, %d dinonaktifkan, %d gagal.',
            $stat['diproses'], $stat['dibuat'], $stat['diperbarui'], $stat['dinonaktifkan'], $stat['gagal']
        ));

        return back()->with('sukses', sprintf(
            'Sinkron DGT selesai: %d diproses · %d baru · %d diperbarui · %d dinonaktifkan · %d gagal.',
            $stat['diproses'], $stat['dibuat'], $stat['diperbarui'], $stat['dinonaktifkan'], $stat['gagal']
        ));
    }
}
