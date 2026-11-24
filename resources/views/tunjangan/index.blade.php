@extends('layouts.app')
@section('title', 'Tunjangan & Uang Makan')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">Kalkulasi Tunjangan Kinerja &amp; Uang Makan</h1>
        <p class="page-sub">Dihitung otomatis dari rekap kehadiran E-Presensi sesuai aturan potongan (Pengaturan → Tunjangan &amp; Uang Makan).</p>
    </div>
    <div class="flex items-center gap-2">
        <x-period-filter :bulan="$bulan" :tahun="$tahun" :extra="['q' => $filter['q'] ?? null, 'unit' => $filter['unit'] ?? null]"/>
        <a href="{{ route('tunjangan.cetak', ['bulan' => $bulan, 'tahun' => $tahun]) }}" target="_blank" class="btn-secondary btn-sm"><x-icon name="print" class="w-4 h-4"/> Cetak</a>
    </div>
</div>

<div class="grid md:grid-cols-3 gap-4">
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Total Tunkin Dibayarkan</p>
            <p class="stat-value">Rp {{ number_format($totalTunkin, 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">setelah potongan keterlambatan/alpa</p>
        </div>
        <x-icon name="banknotes" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Total Uang Makan</p>
            <p class="stat-value">Rp {{ number_format($totalUm, 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">hari hadir &amp; dinas × tarif/hari</p>
        </div>
        <x-icon name="chart" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Total Diterima Pegawai</p>
            <p class="stat-value">Rp {{ number_format($totalDiterima, 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">{{ $data->count() }} pegawai periode ini</p>
        </div>
        <x-icon name="report" class="w-9 h-9 text-navy-200"/>
    </div>
</div>

<div class="card">
    <div class="card-header flex flex-wrap items-center justify-between gap-3">
        <p class="card-title">Perhitungan — {{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" class="flex flex-wrap items-center gap-2" data-no-loader>
                <input type="hidden" name="bulan" value="{{ $bulan }}"/>
                <input type="hidden" name="tahun" value="{{ $tahun }}"/>
                <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari nama / NIP…" class="input !py-2 !w-44 text-xs"/>
                <select name="unit" data-autosubmit class="select !py-2 !w-auto text-xs font-medium">
                    <option value="">Semua Unit</option>
                    @foreach ($unitList as $u)
                        <option value="{{ $u->id }}" @selected(($filter['unit'] ?? '') == $u->id)>{{ $u->nama }}</option>
                    @endforeach
                </select>
                <button class="btn-secondary btn-sm"><x-icon name="search" class="w-4 h-4"/> Cari</button>
            </form>
            @if ($bolehKelola)
                <form action="{{ route('tunjangan.generate') }}" method="POST" data-confirm="Hitung ulang kalkulasi seluruh pegawai periode {{ \App\Models\PeriodeLaporan::namaBulan($bulan) }} {{ $tahun }}?">
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $bulan }}"/>
                    <input type="hidden" name="tahun" value="{{ $tahun }}"/>
                    <button class="btn-success btn-sm"><x-icon name="refresh" class="w-4 h-4"/> Hitung Kalkulasi</button>
                </form>
                <a href="{{ route('tunjangan.export', ['bulan' => $bulan, 'tahun' => $tahun]) }}" class="btn-secondary btn-sm"><x-icon name="excel" class="w-4 h-4"/> Ekspor Excel</a>
            @endif
        </div>
    </div>

    @if ($data->isNotEmpty())
        <div class="table-wrap overflow-x-auto">
            <table class="data-table whitespace-nowrap">
                <thead>
                <tr>
                    <th>Pegawai</th><th>Unit</th>
                    <th class="text-center" title="Hadir / Hari Kerja">H / HK</th>
                    <th class="text-center" title="Dinas">D</th>
                    <th class="text-center" title="Cuti">CT</th>
                    <th class="text-center" title="Alpa">A</th>
                    <th class="text-center">Menit Pot.</th>
                    <th class="text-right">Tunkin Bruto</th>
                    <th class="text-right">Potongan</th>
                    <th class="text-right">Tunkin Dibayar</th>
                    <th class="text-center" title="Hari uang makan × tarif">Uang Makan</th>
                    <th class="text-right">Total Diterima</th>
                    @if ($bolehKelola)<th class="no-print"></th>@endif
                </tr>
                </thead>
                <tbody>
                @foreach ($data as $d)
                    <tr>
                        <td>
                            <p class="font-semibold text-navy-800">{{ $d->nama }}</p>
                            <p class="text-xs text-slate-400">{{ nip_format($d->nip) }}</p>
                        </td>
                        <td class="text-xs text-slate-500">{{ $d->unit_kerja }}</td>
                        <td class="text-center font-semibold">{{ $d->hadir }} / {{ $d->hari_kerja }}</td>
                        <td class="text-center text-sky-600 font-semibold">{{ $d->dinas }}</td>
                        <td class="text-center text-amber-600 font-semibold">{{ $d->cuti }}</td>
                        <td class="text-center {{ $d->alpa > 0 ? 'text-rose-600 font-bold' : 'text-slate-400' }}">{{ $d->alpa }}</td>
                        <td class="text-center {{ $d->total_menit_potongan > 0 ? 'text-amber-600 font-semibold' : 'text-slate-400' }}">{{ number_format($d->total_menit_potongan, 0, ',', '.') }}′</td>
                        <td class="text-right">Rp {{ number_format($d->tunkin_bruto, 0, ',', '.') }}</td>
                        <td class="text-right text-rose-600">− Rp {{ number_format($d->potongan_tunkin, 0, ',', '.') }} <span class="text-[10px] text-slate-400">({{ rtrim(rtrim(number_format($d->persen_potongan, 3, ',', '.'), '0'), ',') }}%)</span></td>
                        <td class="text-right font-semibold">Rp {{ number_format($d->tunkin_bruto - $d->potongan_tunkin, 0, ',', '.') }}</td>
                        <td class="text-center text-xs">{{ $d->hari_uang_makan }}×<br/><span class="font-semibold">Rp {{ number_format($d->uang_makan_bruto, 0, ',', '.') }}</span></td>
                        <td class="text-right font-bold text-emerald-700">Rp {{ number_format($d->total_diterima, 0, ',', '.') }}</td>
                        @if ($bolehKelola)
                        <td class="no-print">
                            <details class="relative">
                                <summary class="btn-ghost btn-sm cursor-pointer list-none"><x-icon name="edit" class="w-4 h-4"/> Besaran</summary>
                                <form action="{{ route('tunjangan.update', $d) }}" method="POST" class="absolute right-0 z-20 mt-2 card p-4 w-64 shadow-xl">
                                    @csrf
                                    <label class="label">Tunkin bruto / bulan (Rp)</label>
                                    <input type="number" name="tunkin_bruto" value="{{ $d->tunkin_bruto }}" min="0" step="1000" class="input"/>
                                    <p class="text-[10px] text-slate-400 mt-1">Ubah besaran lalu simpan — baris dihitung ulang otomatis.</p>
                                    <button class="btn-primary btn-sm w-full mt-3">Simpan</button>
                                </form>
                            </details>
                        </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 sm:px-5 py-3 text-xs text-slate-400">
            Aturan potongan per hari: ≤30′ = 0,5% · ≤60′ = 1% · ≤90′ = 1,5% · &gt;90′ = 2% dari tunkin bruto · tiap hari alpa memotong tunkin (default 5%) &amp; uang makan hari itu. Diubah di Pengaturan → Tunjangan &amp; Uang Makan.
        </div>
    @else
        <x-empty icon="banknotes"
                 teks="Belum ada kalkulasi periode ini"
                 sub="{{ $adaKehadiran ? 'Klik «Hitung Kalkulasi» untuk menghitung dari data kehadiran periode ini.' : 'Belum ada data kehadiran — import rekap E-Presensi dulu di menu Rekap Kehadiran.' }}"/>
    @endif
</div>
@endsection
