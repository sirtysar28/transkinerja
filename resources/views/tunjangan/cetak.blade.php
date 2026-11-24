@extends('layouts.app')
@section('title', 'Cetak Kalkulasi TPP')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3 no-print">
    <div>
        <h1 class="page-title">Cetak Kalkulasi Tunjangan &amp; Uang Makan</h1>
        <p class="page-sub">{{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }} — gunakan Ctrl/Cmd+P lalu simpan sebagai PDF.</p>
    </div>
    <button onclick="window.print()" class="btn-primary btn-sm"><x-icon name="print" class="w-4 h-4"/> Cetak Sekarang</button>
</div>

<div class="card p-6 sm:p-8">
    <div class="text-center border-b-2 border-navy-800 pb-4 mb-6">
        <p class="font-extrabold text-navy-900 text-lg">KEMENTERIAN TRANSMIGRASI REPUBLIK INDONESIA</p>
        <p class="font-bold text-navy-800 mt-2">KALKULASI TUNJANGAN KINERJA DAN UANG MAKAN TPP</p>
        <p class="text-sm text-slate-600">BULAN {{ mb_strtoupper(\App\Models\PeriodeLaporan::namaBulan($bulan)) }} TAHUN {{ $tahun }}</p>
    </div>

    @if ($data->isNotEmpty())
        <table class="w-full text-[11px] border-collapse">
            <thead>
            <tr class="bg-navy-50">
                <th class="border border-slate-400 px-2 py-1.5">NO</th>
                <th class="border border-slate-400 px-2 py-1.5 text-left">NAMA / NIP</th>
                <th class="border border-slate-400 px-2 py-1.5">UNIT</th>
                <th class="border border-slate-400 px-2 py-1.5">HK</th>
                <th class="border border-slate-400 px-2 py-1.5">H</th>
                <th class="border border-slate-400 px-2 py-1.5">D</th>
                <th class="border border-slate-400 px-2 py-1.5">CT</th>
                <th class="border border-slate-400 px-2 py-1.5">S</th>
                <th class="border border-slate-400 px-2 py-1.5">A</th>
                <th class="border border-slate-400 px-2 py-1.5">TB</th>
                <th class="border border-slate-400 px-2 py-1.5">MENIT<br/>POT.</th>
                <th class="border border-slate-400 px-2 py-1.5">TUNKIN<br/>BRUTO</th>
                <th class="border border-slate-400 px-2 py-1.5">POT.<br/>TUNKIN</th>
                <th class="border border-slate-400 px-2 py-1.5">TUNKIN<br/>DIBAYAR</th>
                <th class="border border-slate-400 px-2 py-1.5">HARI<br/>UM</th>
                <th class="border border-slate-400 px-2 py-1.5">UANG<br/>MAKAN</th>
                <th class="border border-slate-400 px-2 py-1.5">TOTAL<br/>DITERIMA</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($data->values() as $i => $d)
                <tr>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $i + 1 }}</td>
                    <td class="border border-slate-400 px-2 py-1">{{ $d->nama }}<br/><span class="text-[9px]">{{ $d->nip }}</span></td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->unit_kerja }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->hari_kerja }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->hadir }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->dinas }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->cuti }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->sakit }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->alpa }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->tugas_belajar }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ number_format($d->total_menit_potongan, 0, ',', '.') }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-right">{{ number_format($d->tunkin_bruto, 0, ',', '.') }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-right">{{ number_format($d->potongan_tunkin, 0, ',', '.') }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-right">{{ number_format($d->tunkin_bruto - $d->potongan_tunkin, 0, ',', '.') }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-center">{{ $d->hari_uang_makan }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-right">{{ number_format($d->uang_makan_bruto, 0, ',', '.') }}</td>
                    <td class="border border-slate-400 px-2 py-1 text-right font-bold">{{ number_format($d->total_diterima, 0, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="bg-slate-100 font-bold">
                <td class="border border-slate-400 px-2 py-1.5 text-center" colspan="16">JUMLAH TOTAL</td>
                <td class="border border-slate-400 px-2 py-1.5 text-right">{{ number_format($data->sum('total_diterima'), 0, ',', '.') }}</td>
            </tr>
            </tbody>
        </table>
    @else
        <p class="text-center text-slate-400 py-10">Belum ada data kalkulasi periode ini.</p>
    @endif

    <div class="flex justify-end mt-10">
        <div class="text-center text-xs">
            <p>Jakarta, {{ now()->translatedFormat('d F Y') }}</p>
            <p class="font-semibold">Pejabat Pembuat Komitmen</p>
            <div class="h-16"></div>
            <p class="font-bold underline">……………………………………</p>
        </div>
    </div>

    <p class="text-[9px] text-slate-400 mt-6">Dicetak dari aplikasi TRANSKINERJA — {{ $dicetak }} · Kode: H Hadir, D Dinas/Diklat, CT/CB/CM/CAP Cuti, S Sakit, A Alpa, TB Tugas Belajar.</p>
</div>
@endsection
