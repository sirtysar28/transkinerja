<?php

namespace App\Http\Controllers;

use App\Models\KehadiranTpp;
use App\Models\PerhitunganTpp;
use App\Models\PeriodeLaporan;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\AuditService;
use App\Services\KehadiranService;
use Illuminate\Http\Request;

/**
 * Modul Kalkulasi Tunjangan Kinerja dan Uang Makan — Update 21 November 2026.
 * Dihitung otomatis dari rekap kehadiran E-Presensi dengan besaran & aturan
 * potongan yang dikelola Superadmin (Pengaturan → Tunjangan & Uang Makan).
 */
class TunjanganController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);
        $q = $request->query('q');
        $unit = $request->query('unit');

        $query = PerhitunganTpp::where('bulan', $bulan)->where('tahun', $tahun)
            ->when($user->role === User::ROLE_PEGAWAI, fn ($qq) => $qq->where('nip', $user->nip ?? '-'))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($qq) => $qq->where(function ($w) use ($user) {
                $w->where('unit_kerja_id', $user->unit_kerja_id)->orWhere('nip', $user->nip ?? '-');
            }))
            ->when($q, fn ($qq) => $qq->where(fn ($w) => $w->where('nama', 'like', "%{$q}%")->orWhere('nip', 'like', "%{$q}%")))
            ->when($unit, fn ($qq) => $qq->where('unit_kerja_id', $unit));

        $data = (clone $query)->orderBy('nama')->get();
        $adaKehadiran = KehadiranTpp::where('bulan', $bulan)->where('tahun', $tahun)->exists();

        return view('tunjangan.index', [
            'data' => $data,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'adaKehadiran' => $adaKehadiran,
            'totalTunkin' => $data->sum(fn ($d) => $d->tunkin_bruto - $d->potongan_tunkin),
            'totalUm' => $data->sum('uang_makan_bruto'),
            'totalDiterima' => $data->sum('total_diterima'),
            'unitList' => UnitKerja::where('is_aktif', true)->orderBy('nama')->get(),
            'bolehKelola' => in_array($user->role, [User::ROLE_ADMIN_UNIT, User::ROLE_SUPERADMIN], true),
            'filter' => $request->only(['q', 'unit']),
        ]);
    }

    /** Generate / hitung ulang kalkulasi seluruh pegawai pada periode. */
    public function generate(Request $request)
    {
        $bulan = (int) $request->input('bulan', 10);
        $tahun = (int) $request->input('tahun', 2026);

        if (! KehadiranTpp::where('bulan', $bulan)->where('tahun', $tahun)->exists()) {
            return back()->with('gagal', "Belum ada data kehadiran periode {$bulan}/{$tahun}. Import rekap E-Presensi terlebih dahulu pada menu Rekap Kehadiran.");
        }

        $hasil = KehadiranService::hitungTpp($bulan, $tahun, $request->user()->id);

        return back()->with('sukses', "Kalkulasi selesai untuk {$hasil['pegawai']} pegawai pada periode ".PeriodeLaporan::namaBulan($bulan)." {$tahun}.");
    }

    /**
     * Ubah besaran tunjangan kinerja & uang makan satu pegawai secara manual,
     * lalu hitung ulang barisnya (Update 12 Des 2026).
     *
     * Nilai yang diisi berbeda dari nilai terhitung ditandai "manual" dan
     * dipertahankan saat kalkulasi dihitung ulang; kolom yang dikosongkan
     * dihitung ulang otomatis dari data kehadiran.
     */
    public function update(Request $request, PerhitunganTpp $tunjangan)
    {
        $valid = $request->validate([
            'tunkin_bruto' => ['required', 'numeric', 'min:0'],
            'potongan_tunkin' => ['nullable', 'numeric', 'min:0'],
            'uang_makan_per_hari' => ['nullable', 'numeric', 'min:0'],
            'hari_uang_makan' => ['nullable', 'integer', 'min:0', 'max:31'],
            'potongan_uang_makan' => ['nullable', 'numeric', 'min:0'],
        ], [
            'tunkin_bruto.required' => 'Besaran tunjangan wajib diisi.',
            'tunkin_bruto.numeric' => 'Besaran harus berupa angka.',
            'hari_uang_makan.integer' => 'Hari uang makan harus berupa angka.',
        ]);

        $bruto = (float) $valid['tunkin_bruto'];
        $potonganTunkin = $valid['potongan_tunkin'] ?? null;
        $tarifUm = $valid['uang_makan_per_hari'] ?? null;
        $hariUmManual = $valid['hari_uang_makan'] ?? null;
        $potonganUm = $valid['potongan_uang_makan'] ?? null;

        // Kolom yang berubah dari nilai terhitung → ditandai manual & dipertahankan;
        // kolom yang dikosongkan/tidak diubah → dihitung ulang otomatis dari kehadiran.
        $tunkinManual = $potonganTunkin !== null
            && (float) $potonganTunkin != (float) $tunjangan->potongan_tunkin;
        $umManual = ($tarifUm !== null && (float) $tarifUm != (float) $tunjangan->uang_makan_per_hari)
            || ($hariUmManual !== null && (int) $hariUmManual !== (int) $tunjangan->hari_uang_makan)
            || ($potonganUm !== null && (float) $potonganUm != (float) $tunjangan->potongan_uang_makan);

        $tunjangan->update([
            'tunkin_bruto' => $bruto,
            'tunkin_manual' => $tunkinManual,
            'um_manual' => $umManual,
        ]);
        if ($tunkinManual) {
            $tunjangan->fill(['potongan_tunkin' => (float) $potonganTunkin])->save();
        }
        if ($umManual) {
            $tunjangan->fill([
                'uang_makan_per_hari' => (float) ($tarifUm ?? $tunjangan->uang_makan_per_hari),
                'hari_uang_makan' => (int) ($hariUmManual ?? $tunjangan->hari_uang_makan),
                'potongan_uang_makan' => (float) ($potonganUm ?? $tunjangan->potongan_uang_makan),
            ])->save();
        }

        KehadiranService::hitungUlangSatu($tunjangan->refresh());

        $bagian = array_filter([
            $tunkinManual ? 'tunjangan kinerja' : null,
            $umManual ? 'uang makan' : null,
        ]);
        $rincian = $bagian === [] ? 'dihitung ulang otomatis' : 'diubah manual ('.implode(' & ', $bagian).')';
        AuditService::catat('ubah', 'Tunjangan TPP', "Ubah manual {$rincian} {$tunjangan->nama} menjadi Rp ".number_format($tunjangan->tunkin_bruto, 0, ',', '.').'.', PerhitunganTpp::class, $tunjangan->id);

        return back()->with('sukses', 'Besaran tunjangan & uang makan '.$tunjangan->nama.' diperbarui dan dihitung ulang.');
    }

    /** Ekspor daftar kalkulasi ke Excel (.xlsx). */
    public function export(Request $request)
    {
        $user = $request->user();
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);

        $data = PerhitunganTpp::where('bulan', $bulan)->where('tahun', $tahun)
            ->when($user->role === User::ROLE_PEGAWAI, fn ($q) => $q->where('nip', $user->nip ?? '-'))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($q) => $q->where('unit_kerja_id', $user->unit_kerja_id))
            ->orderBy('nama')->get();

        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->setTitle('Kalkulasi TPP');

        $ws->setCellValue('A1', 'KALKULASI TUNJANGAN KINERJA DAN UANG MAKAN TPP');
        $ws->setCellValue('A2', 'BULAN '.mb_strtoupper(PeriodeLaporan::namaBulan($bulan)).' TAHUN '.$tahun);
        $ws->getStyle('A1:T2')->getFont()->setBold(true);
        $ws->mergeCells('A1:T1');
        $ws->mergeCells('A2:T2');

        $header = ['NO', 'NIP/NIK', 'NAMA', 'UNIT KERJA', 'HARI KERJA', 'HADIR', 'DINAS', 'CUTI', 'SAKIT', 'ALPA',
            'TUGAS BELAJAR', 'MENIT POTONGAN', '% POTONGAN', 'TUNKIN BRUTO', 'POTONGAN TUNKIN', 'TUNKIN DIBAYAR',
            'HARI UANG MAKAN', 'UANG MAKAN', 'POTONGAN UANG MAKAN', 'TOTAL DITERIMA'];
        foreach ($header as $i => $h) {
            $kol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $ws->setCellValue($kol.'4', $h);
        }
        $ws->getStyle('A4:T4')->getFont()->setBold(true);
        $ws->getStyle('A4:T4')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('EEF3FA');

        $rupiah = fn ($v) => (float) $v;
        foreach ($data->values() as $i => $d) {
            $n = $i + 5;
            $ws->setCellValue("A{$n}", $i + 1);
            $ws->setCellValue("B{$n}", "'".$d->nip);
            $ws->setCellValue("C{$n}", $d->nama);
            $ws->setCellValue("D{$n}", $d->unit_kerja);
            foreach (['E' => 'hari_kerja', 'F' => 'hadir', 'G' => 'dinas', 'H' => 'cuti', 'I' => 'sakit', 'J' => 'alpa', 'K' => 'tugas_belajar', 'L' => 'total_menit_potongan'] as $kol => $f) {
                $ws->setCellValue($kol.$n, (int) $d->{$f});
            }
            $ws->setCellValue("M{$n}", $d->persen_potongan);
            foreach (['N' => 'tunkin_bruto', 'O' => 'potongan_tunkin'] as $kol => $f) {
                $ws->setCellValue($kol.$n, $rupiah($d->{$f}))->getStyle($kol.$n)->getNumberFormat()->setFormatCode('#,##0');
            }
            $ws->setCellValue("P{$n}", $rupiah($d->tunkin_bruto - $d->potongan_tunkin))->getStyle("P{$n}")->getNumberFormat()->setFormatCode('#,##0');
            $ws->setCellValue("Q{$n}", (int) $d->hari_uang_makan);
            $ws->setCellValue("R{$n}", $rupiah($d->uang_makan_bruto))->getStyle("R{$n}")->getNumberFormat()->setFormatCode('#,##0');
            $ws->setCellValue("S{$n}", $rupiah($d->potongan_uang_makan))->getStyle("S{$n}")->getNumberFormat()->setFormatCode('#,##0');
            $ws->setCellValue("T{$n}", $rupiah($d->total_diterima))->getStyle("T{$n}")->getNumberFormat()->setFormatCode('#,##0');
        }
        foreach (['A' => 6, 'B' => 22, 'C' => 36, 'D' => 18, 'N' => 16, 'O' => 16, 'P' => 16, 'Q' => 12, 'R' => 14, 'S' => 16, 'T' => 16] as $kol => $w) {
            $ws->getColumnDimension($kol)->setWidth($w);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'tpp-').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($tmp);
        AuditService::catat('export', 'Tunjangan TPP', "Ekspor kalkulasi tunjangan {$bulan}/{$tahun} ({$data->count()} pegawai).", PerhitunganTpp::class, null);

        return response()->download($tmp, "Kalkulasi-Tunkin-UangMakan-{$bulan}-{$tahun}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** Tampilan cetak (browser → Simpan sebagai PDF). */
    public function cetak(Request $request)
    {
        $user = $request->user();
        $bulan = (int) $request->query('bulan', 10);
        $tahun = (int) $request->query('tahun', 2026);

        $data = PerhitunganTpp::with('unitKerja')->where('bulan', $bulan)->where('tahun', $tahun)
            ->when($user->role === User::ROLE_PEGAWAI, fn ($q) => $q->where('nip', $user->nip ?? '-'))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($q) => $q->where('unit_kerja_id', $user->unit_kerja_id))
            ->orderBy('nama')->get();

        return view('tunjangan.cetak', [
            'data' => $data,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'dicetak' => now()->translatedFormat('d F Y H:i'),
        ]);
    }
}
