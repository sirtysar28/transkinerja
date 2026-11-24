@extends('layouts.app')
@section('title', 'Rincian Kehadiran')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3 no-print">
    <div>
        <h1 class="page-title">Rincian Kehadiran Harian</h1>
        <p class="page-sub">{{ $rekap?->nama ?? 'Pegawai' }} · {{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }}</p>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('kehadiran.index', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn-secondary btn-sm">
            <x-icon name="arrow-uturn" class="w-4 h-4"/> Kembali
        </a>
        <button onclick="window.print()" class="btn-secondary btn-sm"><x-icon name="print" class="w-4 h-4"/> Cetak</button>
    </div>
</div>

@if ($rekap)
<div class="grid md:grid-cols-4 gap-4">
    <div class="card p-5 md:col-span-2">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-full bg-gradient-to-br from-gold-400 to-gold-500 flex items-center justify-center text-navy-900 font-bold text-lg shrink-0">
                {{ strtoupper(substr($rekap->nama, 0, 1)) }}
            </div>
            <div class="min-w-0">
                <p class="font-bold text-navy-800 truncate">{{ $rekap->nama }}</p>
                <p class="text-xs text-slate-400">{{ nip_format($rekap->nip) }} · {{ $rekap->unit_kerja }}</p>
            </div>
        </div>
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 mt-4 text-center">
            <div class="rounded-xl bg-navy-50 p-2"><p class="text-lg font-extrabold text-navy-700">{{ $rekap->hari_kerja }}</p><p class="text-[10px] text-slate-500">Hari Kerja</p></div>
            <div class="rounded-xl bg-emerald-50 p-2"><p class="text-lg font-extrabold text-emerald-600">{{ $rekap->hadir }}</p><p class="text-[10px] text-slate-500">Hadir</p></div>
            <div class="rounded-xl bg-sky-50 p-2"><p class="text-lg font-extrabold text-sky-600">{{ $rekap->dinas }}</p><p class="text-[10px] text-slate-500">Dinas</p></div>
            <div class="rounded-xl bg-amber-50 p-2"><p class="text-lg font-extrabold text-amber-600">{{ $rekap->cuti }}</p><p class="text-[10px] text-slate-500">Cuti</p></div>
            <div class="rounded-xl bg-violet-50 p-2"><p class="text-lg font-extrabold text-violet-600">{{ $rekap->sakit }}</p><p class="text-[10px] text-slate-500">Sakit</p></div>
            <div class="rounded-xl bg-rose-50 p-2"><p class="text-lg font-extrabold text-rose-600">{{ $rekap->alpa }}</p><p class="text-[10px] text-slate-500">Alpa</p></div>
        </div>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Hari Terlambat</p>
            <p class="stat-value">{{ $rekap->terlambat_hari }}</p>
            <p class="text-xs text-slate-400 mt-0.5">dari {{ $rekap->hadir }} hari hadir</p>
        </div>
        <x-icon name="clock" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Total Menit Potongan</p>
            <p class="stat-value">{{ number_format($rekap->total_menit_potongan, 0, ',', '.') }}′</p>
            <p class="text-xs text-slate-400 mt-0.5">terlambat + pulang cepat</p>
        </div>
        <x-icon name="chart" class="w-9 h-9 text-navy-200"/>
    </div>
</div>
@else
<div class="card"><x-empty icon="calendar" teks="Data tidak ditemukan" sub="Rincian kehadiran pegawai periode ini tidak tersedia."/></div>
@endif

<div class="card">
    <div class="card-header">
        <p class="card-title">Catatan Harian — {{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }}</p>
    </div>
    @if ($baris->isNotEmpty())
        <div class="table-wrap overflow-x-auto">
            <table class="data-table whitespace-nowrap">
                <thead>
                <tr>
                    <th>Tanggal</th><th class="text-center">Jadwal</th><th class="text-center">Check In</th>
                    <th class="text-center">Check Out</th><th class="text-center">Status</th>
                    <th class="text-center">Terlambat</th><th class="text-center">Pulang Cepat</th>
                    <th class="text-center">Menit Potongan</th><th>Keterangan</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($baris as $b)
                    <tr>
                        <td>
                            <p class="font-semibold text-navy-800">{{ $b->tanggal->translatedFormat('d M Y') }}</p>
                            <p class="text-xs text-slate-400">{{ $b->tanggal->translatedFormat('l') }}</p>
                        </td>
                        <td class="text-center text-xs text-slate-500">{{ $b->jam_masuk_jadwal?->format('H:i') ?? '—' }} – {{ $b->jam_pulang_jadwal?->format('H:i') ?? '—' }}</td>
                        <td class="text-center {{ $b->terlambat_menit > 0 ? 'text-amber-600 font-bold' : 'text-emerald-600 font-semibold' }}">{{ $b->check_in?->format('H:i') ?? '—' }}</td>
                        <td class="text-center text-slate-600">{{ $b->check_out?->format('H:i') ?? '—' }}</td>
                        <td class="text-center">
                            <span class="badge border {{ \App\Models\KehadiranTpp::warnaKode($b->kode) }}" title="{{ $b->kodeLabel() }}">{{ $b->kode }}</span>
                        </td>
                        <td class="text-center {{ $b->terlambat_menit > 0 ? 'text-amber-600 font-semibold' : 'text-slate-400' }}">{{ $b->terlambat_menit ? $b->terlambat_menit.'′' : '—' }}</td>
                        <td class="text-center {{ $b->pulang_cepat_menit > 0 ? 'text-amber-600 font-semibold' : 'text-slate-400' }}">{{ $b->pulang_cepat_menit ? $b->pulang_cepat_menit.'′' : '—' }}</td>
                        <td class="text-center font-semibold {{ $b->menit_potongan > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ $b->menit_potongan ? $b->menit_potongan.'′' : '—' }}</td>
                        <td class="text-xs text-slate-500">{{ $b->keterangan ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-empty icon="calendar" teks="Belum ada catatan harian" sub="Data kehadiran periode ini belum tersedia untuk pegawai tersebut."/>
    @endif
</div>
@endsection
