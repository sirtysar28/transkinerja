<?php

namespace App\Http\Controllers;

use App\Models\KehadiranTpp;
use App\Models\PeriodeLaporan;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\AuditService;
use App\Services\KehadiranService;
use Illuminate\Http\Request;

/**
 * Modul Rekapitulasi Kehadiran (E-Presensi) — Update 21 November 2026.
 * Data harian TPP hasil import file Excel "REKAPITULASI KEHADIRAN TPP …"
 * beserta rekap bulanan per pegawai & ekspor Excel.
 */
class KehadiranController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);
        $q = $request->query('q');
        $unit = $request->query('unit');

        $rekap = KehadiranService::rekapBulan($bulan, $tahun, $this->queryCakupan($user))
            ->when($q, fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r->nama.' '.$r->nip), mb_strtolower($q))))
            ->when($unit, fn ($c) => $c->filter(fn ($r) => $r->unit_kerja_id == $unit))
            ->values();

        $hariKerja = $rekap->max('hari_kerja') ?? 0;
        $totalPotongan = $rekap->sum('total_menit_potongan');

        return view('kehadiran.index', [
            'rekap' => $rekap,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'hariKerja' => $hariKerja,
            'totalPotongan' => $totalPotongan,
            'unitList' => UnitKerja::where('is_aktif', true)->orderBy('nama')->get(),
            'bolehImport' => $user->bolehKelolaPegawai(),
            'kodeList' => KehadiranTpp::KODE,
            'filter' => $request->only(['q', 'unit']),
        ]);
    }

    /** Rincian harian seorang pegawai pada satu periode. */
    public function detail(Request $request)
    {
        $user = $request->user();
        $nip = (string) $request->query('nip', '');
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);

        $baris = KehadiranTpp::where('nip', $nip)->where('bulan', $bulan)->where('tahun', $tahun)
            ->orderBy('tanggal')->get();

        // Pegawai biasa hanya boleh melihat rincian NIP sendiri
        if ($baris->isNotEmpty() && $user->role === User::ROLE_PEGAWAI && $nip !== $user->nip) {
            abort(403, 'Anda tidak memiliki hak akses melihat kehadiran pegawai lain.');
        }

        $rekap = KehadiranService::rekapBulan($bulan, $tahun, KehadiranTpp::where('nip', $nip))->first();

        return view('kehadiran.detail', [
            'nip' => $nip,
            'baris' => $baris,
            'rekap' => $rekap,
            'bulan' => $bulan,
            'tahun' => $tahun,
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

        // Periode pada halaman (bulan/tahun) ikut dikirim form import: berkas rekap unit
        // kerja kerap memuat sisa blok bulan lain — hanya baris periode terpilih yang diambil.
        $bulan = $request->filled('bulan') ? (int) $request->input('bulan') : null;
        $tahun = $request->filled('tahun') ? (int) $request->input('tahun') : null;

        [$baris, $kesalahan] = KehadiranService::bacaExcel($request->file('berkas')->getRealPath(), $bulan, $tahun);

        if ($kesalahan || $baris === []) {
            return back()->with('gagal', 'Import gagal: '.($kesalahan[0] ?? 'tidak ada baris data yang dikenali.'));
        }

        try { @set_time_limit(600); } catch (\Throwable) {}
        $hasil = KehadiranService::simpan($baris, $request->user()->id);

        $periodeTeks = $bulan !== null ? 'periode '.\App\Models\PeriodeLaporan::namaBulan($bulan).($tahun !== null ? ' '.$tahun : '') : 'seluruh periode pada berkas';

        return back()->with('sukses', "Import rekap kehadiran berhasil ({$periodeTeks}): {$hasil['pegawai']} pegawai, {$hasil['baris']} baris harian tersimpan. Data pegawai-periode yang sama otomatis diperbarui.");
    }

    /** Unduh rekap bulanan sebagai Excel (.xlsx). */
    public function export(Request $request)
    {
        $user = $request->user();
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);
        $rekap = KehadiranService::rekapBulan($bulan, $tahun, $this->queryCakupan($user));

        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->setTitle('Rekap Kehadiran');

        $ws->setCellValue('A1', 'REKAPITULASI KEHADIRAN TPP');
        $ws->setCellValue('A2', 'BULAN '.mb_strtoupper(PeriodeLaporan::namaBulan($bulan)).' TAHUN '.$tahun);
        $ws->getStyle('A1:N2')->getFont()->setBold(true);
        $ws->mergeCells('A1:N1');
        $ws->mergeCells('A2:N2');

        $header = ['NO', 'NIP/NIK', 'NAMA', 'UNIT KERJA', 'HARI KERJA', 'HADIR (H)', 'DINAS (D)',
            'CUTI (CT/CB/CM/CAP)', 'SAKIT (S)', 'ALPA (A)', 'TUGAS BELAJAR (TB)',
            'TERLAMBAT (HARI)', 'TOTAL MENIT POTONGAN'];
        foreach ($header as $i => $h) {
            $kol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $ws->setCellValue($kol.'4', $h);
        }
        $ws->getStyle('A4:N4')->getFont()->setBold(true);
        $ws->getStyle('A4:N4')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('EEF3FA');

        foreach ($rekap->values() as $i => $r) {
            $n = $i + 5;
            $ws->setCellValue("A{$n}", $i + 1);
            $ws->setCellValue("B{$n}", "'".$r->nip);
            $ws->setCellValue("C{$n}", $r->nama);
            $ws->setCellValue("D{$n}", $r->unit_kerja);
            foreach (['E' => 'hari_kerja', 'F' => 'hadir', 'G' => 'dinas', 'H' => 'cuti', 'I' => 'sakit', 'J' => 'alpa', 'K' => 'tugas_belajar', 'L' => 'terlambat_hari', 'M' => 'total_menit_potongan'] as $kol => $f) {
                $ws->setCellValue($kol.$n, (int) $r->{$f});
            }
        }
        foreach (['A' => 6, 'B' => 22, 'C' => 36, 'D' => 18] as $kol => $w) {
            $ws->getColumnDimension($kol)->setWidth($w);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'rekap-kehadiran').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($tmp);
        AuditService::catat('export', 'Kehadiran TPP', "Ekspor rekap kehadiran {$bulan}/{$tahun} ({$rekap->count()} pegawai).", KehadiranTpp::class, null);

        return response()->download($tmp, "Rekap-Kehadiran-TPP-{$bulan}-{$tahun}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** Batasan data sesuai peran: pegawai → NIP sendiri; admin unit → satu unit; pimpinan & superadmin → semua. */
    private function queryCakupan(User $user)
    {
        return KehadiranTpp::query()
            ->when($user->role === User::ROLE_PEGAWAI, fn ($q) => $q->where('nip', $user->nip ?? '-'))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($q) => $q->where(function ($w) use ($user) {
                $w->where('unit_kerja_id', $user->unit_kerja_id)->orWhere('nip', $user->nip ?? '-');
            }))
            ->when($user->role === User::ROLE_ATASAN, fn ($q) => $q->where(function ($w) use ($user) {
                $w->where('nip', $user->nip ?? '-')->orWhereIn('unit_kerja_id', $user->bawahan()->pluck('unit_kerja_id')->unique()->filter()->values()->all());
            }));
    }
}
