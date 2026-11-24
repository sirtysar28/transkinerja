@extends('layouts.app')
@section('title', 'Rekapitulasi Kehadiran')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">Rekapitulasi Kehadiran</h1>
        <p class="page-sub">Data kehadiran harian hasil import rekap E-Presensi (TPP) — kode H · D · CT · S · A · TB · CB · CM · CAP.</p>
    </div>
    <div class="flex items-center gap-2">
        <x-period-filter :bulan="$bulan" :tahun="$tahun" :extra="['q' => $filter['q'] ?? null, 'unit' => $filter['unit'] ?? null]"/>
    </div>
</div>

<div class="grid md:grid-cols-3 gap-4">
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Pegawai Tercatat</p>
            <p class="stat-value">{{ $rekap->count() }}</p>
            <p class="text-xs text-slate-400 mt-0.5">punya data kehadiran periode ini</p>
        </div>
        <x-icon name="users" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Hari Kerja Terdata</p>
            <p class="stat-value">{{ $hariKerja }}</p>
            <p class="text-xs text-slate-400 mt-0.5">hari efektif per pegawai (maksimum)</p>
        </div>
        <x-icon name="calendar" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Total Menit Potongan</p>
            <p class="stat-value">{{ number_format($totalPotongan, 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">akumulasi terlambat + pulang cepat</p>
        </div>
        <x-icon name="clock" class="w-9 h-9 text-navy-200"/>
    </div>
</div>

@if ($bolehImport)
<div class="card">
    <div class="card-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="card-title">Import Rekap E-Presensi</p>
            <p class="text-xs text-slate-500 mt-0.5">Unggah file Excel hasil unduhan E-Presensi (format <em>REKAPITULASI KEHADIRAN TPP …</em>, .xls/.xlsx) — kolom Nama, NIP/NIK, Tanggal, Jam Masuk/Pulang, Check In/Out &amp; Unit Kerja dikenali otomatis, termasuk kode D/CT/S/A/TB/CB/CM/CAP. Data pegawai pada periode yang sama akan diganti dengan yang terbaru.</p>
        </div>
        <a href="{{ route('kehadiran.export', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn-secondary btn-sm">
            <x-icon name="excel" class="w-4 h-4"/> Ekspor Excel
        </a>
    </div>
    <form action="{{ route('kehadiran.import') }}" method="POST" enctype="multipart/form-data" class="p-5 pt-0 flex flex-wrap items-end gap-3">
        @csrf
        <input type="hidden" name="bulan" value="{{ $bulan }}"/>
        <input type="hidden" name="tahun" value="{{ $tahun }}"/>
        <div class="flex-1 min-w-[240px]">
            <label class="label" for="berkas-kehadiran">Berkas rekap (.xls / .xlsx, maks 10 MB)</label>
            <input id="berkas-kehadiran" type="file" name="berkas" accept=".xls,.xlsx" required class="input"/>
        </div>
        <button class="btn-primary"><x-icon name="upload" class="w-4 h-4"/> Import Kehadiran</button>
    </form>
</div>
@endif

<div class="card">
    <div class="card-header">
        <p class="card-title">Rekapitulasi — {{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }}</p>
        <form method="GET" class="flex flex-wrap items-center gap-2" data-no-loader>
            <input type="hidden" name="bulan" value="{{ $bulan }}"/>
            <input type="hidden" name="tahun" value="{{ $tahun }}"/>
            <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari nama / NIP…" class="input !py-2 !w-48 text-xs"/>
            <select name="unit" data-autosubmit class="select !py-2 !w-auto text-xs font-medium">
                <option value="">Semua Unit</option>
                @foreach ($unitList as $u)
                    <option value="{{ $u->id }}" @selected(($filter['unit'] ?? '') == $u->id)>{{ $u->nama }}</option>
                @endforeach
            </select>
            <button class="btn-secondary btn-sm"><x-icon name="search" class="w-4 h-4"/> Cari</button>
        </form>
    </div>

    @if ($rekap->isNotEmpty())
        <div class="table-wrap overflow-x-auto">
            <table class="data-table whitespace-nowrap">
                <thead>
                <tr>
                    <th>Pegawai</th><th>Unit</th>
                    <th class="text-center" title="Hari kerja terdata">HK</th>
                    <th class="text-center" title="Hadir">H</th>
                    <th class="text-center" title="Dinas / Diklat">D</th>
                    <th class="text-center" title="Cuti (CT/CB/CM/CAP)">CT</th>
                    <th class="text-center" title="Sakit">S</th>
                    <th class="text-center" title="Alpa">A</th>
                    <th class="text-center" title="Tugas Belajar">TB</th>
                    <th class="text-center">Terlambat</th>
                    <th class="text-center">Menit Potongan</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($rekap as $r)
                    <tr>
                        <td>
                            <p class="font-semibold text-navy-800">{{ $r->nama }}</p>
                            <p class="text-xs text-slate-400">{{ nip_format($r->nip) }}</p>
                        </td>
                        <td class="text-xs text-slate-500">{{ $r->unit_kerja }}</td>
                        <td class="text-center font-semibold">{{ $r->hari_kerja }}</td>
                        <td class="text-center text-emerald-600 font-semibold">{{ $r->hadir }}</td>
                        <td class="text-center text-sky-600 font-semibold">{{ $r->dinas }}</td>
                        <td class="text-center text-amber-600 font-semibold">{{ $r->cuti }}</td>
                        <td class="text-center text-violet-600 font-semibold">{{ $r->sakit }}</td>
                        <td class="text-center {{ $r->alpa > 0 ? 'text-rose-600 font-bold' : 'text-slate-400' }}">{{ $r->alpa }}</td>
                        <td class="text-center text-cyan-600 font-semibold">{{ $r->tugas_belajar }}</td>
                        <td class="text-center">{{ $r->terlambat_hari }} hari</td>
                        <td class="text-center font-semibold {{ $r->total_menit_potongan > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ number_format($r->total_menit_potongan, 0, ',', '.') }}′</td>
                        <td>
                            <a href="{{ route('kehadiran.detail', ['nip' => $r->nip, 'bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn-ghost btn-sm"><x-icon name="eye" class="w-4 h-4"/> Rincian</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 sm:px-5 py-3 text-xs text-slate-400">
            Legenda: H Hadir · D Dinas/Diklat · CT Cuti Tahunan · S Sakit · A Alpa · TB Tugas Belajar · CB Cuti Besar · CM Cuti Melahirkan · CAP Cuti Alasan Penting · R Rapat (keterangan).
        </div>
    @else
        <x-empty icon="calendar" teks="Belum ada data kehadiran periode ini" sub="Import file rekap E-Presensi (.xls/.xlsx) di atas — contoh: REKAPITULASI KEHADIRAN TPP BULAN OKTOBER TAHUN 2026."/>
    @endif
</div>
@endsection
