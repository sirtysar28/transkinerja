@extends('layouts.app')
@section('title', 'Integrasi E-Presensi & DGT')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">Integrasi E-Presensi &amp; DGT</h1>
        <p class="page-sub">Pusat pengelolaan integrasi kehadiran: import rekap E-Presensi (Excel) &amp; sinkronisasi DGT (DigiTrans) — sesuai modul KAK.</p>
    </div>
    @can('kelola-integrasi')
        <div class="flex items-center gap-2">
            <a href="{{ route('kehadiran.index') }}" class="btn-secondary btn-sm"><x-icon name="calendar" class="w-4 h-4"/> Rekap Kehadiran</a>
            <a href="{{ route('tunjangan.index') }}" class="btn-secondary btn-sm"><x-icon name="banknotes" class="w-4 h-4"/> Tunjangan &amp; Uang Makan</a>
        </div>
    @endcan
</div>

<div class="grid md:grid-cols-4 gap-4">
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Pegawai E-Presensi</p>
            <p class="stat-value">{{ number_format($epresensi['pegawai'], 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">punya data kehadiran terdata</p>
        </div>
        <x-icon name="users" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Baris Harian Tersimpan</p>
            <p class="stat-value">{{ number_format($epresensi['baris'], 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">hasil import rekap E-Presensi</p>
        </div>
        <x-icon name="calendar" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Akun Terhubung DGT</p>
            <p class="stat-value">{{ number_format($digitrans['pegawai_tersinkron'], 0, ',', '.') }}</p>
            <p class="text-xs text-slate-400 mt-0.5">akun bertaut database DigiTrans</p>
        </div>
        <x-icon name="key" class="w-9 h-9 text-navy-200"/>
    </div>
    <div class="card p-5 flex items-center justify-between">
        <div>
            <p class="stat-label">Status DGT</p>
            <p class="mt-1.5">
                @if ($digitrans['aktif'] && $digitrans['koneksi'])
                    <span class="badge-disetujui">Terhubung</span>
                @elseif ($digitrans['aktif'])
                    <span class="badge-revisi">Aktif — koneksi gagal</span>
                @else
                    <span class="badge-draft">Nonaktif</span>
                @endif
            </p>
            <p class="text-xs text-slate-400 mt-1.5">sinkron otomatis tiap 15 menit</p>
        </div>
        <x-icon name="refresh" class="w-9 h-9 text-navy-200"/>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-5 items-start">
    {{-- ============ E-PRESENSI ============ --}}
    <div class="card">
        <div class="card-header">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-navy-50 flex items-center justify-center shrink-0">
                    <x-icon name="calendar" class="w-5 h-5 text-navy-600"/>
                </div>
                <div>
                    <p class="card-title mb-0.5">E-Presensi — Rekap Kehadiran</p>
                    <p class="text-xs text-slate-500">Basis data kehadiran pegawai dari file Excel rekapitulasi (data disampaikan di grup)</p>
                </div>
            </div>
        </div>
        <div class="p-5 pt-0 space-y-4">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd><span class="badge-disetujui">Terhubung via import Excel</span></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Import terakhir</dt><dd class="font-semibold">{{ $epresensi['import_terakhir']?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}</dd></div>
            </dl>

            @can('kelola-integrasi')
                <form action="{{ route('integrasi.import') }}" method="POST" enctype="multipart/form-data" class="rounded-xl border border-navy-100 bg-navy-50/50 p-4 space-y-3">
                    @csrf
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label class="label" for="integrasi-bulan">Periode rekap</label>
                            <div class="flex items-center gap-2">
                                <select id="integrasi-bulan" name="bulan" class="select !py-2 !w-auto text-xs font-medium">
                                    @foreach (range(1, 12) as $b)
                                        <option value="{{ $b }}" @selected($b == now()->month)>{{ \App\Models\PeriodeLaporan::namaBulan($b) }}</option>
                                    @endforeach
                                </select>
                                <select name="tahun" class="select !py-2 !w-auto text-xs font-medium">
                                    @foreach (range(now()->year, 2024) as $t)
                                        <option value="{{ $t }}">{{ $t }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex-1 min-w-[200px]">
                            <label class="label" for="integrasi-berkas">Berkas rekap (.xls / .xlsx, maks 10 MB)</label>
                            <input id="integrasi-berkas" type="file" name="berkas" accept=".xls,.xlsx" required class="input"/>
                        </div>
                        <button class="btn-primary"><x-icon name="upload" class="w-4 h-4"/> Import Sekarang</button>
                    </div>
                    <p class="text-xs text-slate-500">Format didukung: <em>REKAPITULASI KEHADIRAN TPP …</em> — kolom Nama · NIP/NIK · Tanggal · Jam Masuk/Pulang · Check In/Out · KET · Terlambat · Plg. Cepat · Unit Kerja. Kode D/CT/S/A/TB/CB/CM/CAP pada kolom check-in/out dikenali otomatis; pecahan waktu &amp; tanggal serial Excel dikonversi; semua sheet dibaca; import periode sama bersifat idempoten (data lama diganti).</p>
                </form>
            @else
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-500">
                    Anda dapat memantau status &amp; riwayat integrasi. Import rekap E-Presensi dikelola Admin Bagian &amp; Superadmin.
                </div>
            @endcan

            <div>
                <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-2">Periode Terdata</p>
                @if ($epresensi['periode_terdata']->isNotEmpty())
                    <div class="table-wrap overflow-x-auto">
                        <table class="data-table text-sm">
                            <thead>
                            <tr><th>Periode</th><th class="text-center">Pegawai</th><th class="text-center">Baris Harian</th><th></th></tr>
                            </thead>
                            <tbody>
                            @foreach ($epresensi['periode_terdata'] as $p)
                                <tr>
                                    <td class="font-semibold text-navy-800">{{ \App\Models\PeriodeLaporan::namaBulan($p->bulan) }} {{ $p->tahun }}</td>
                                    <td class="text-center">{{ number_format($p->pegawai, 0, ',', '.') }}</td>
                                    <td class="text-center">{{ number_format($p->baris, 0, ',', '.') }}</td>
                                    <td>
                                        <a href="{{ route('kehadiran.index', ['bulan' => $p->bulan, 'tahun' => $p->tahun]) }}" class="btn-ghost btn-sm"><x-icon name="eye" class="w-4 h-4"/> Lihat Rekap</a>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty message="Belum ada data kehadiran. Import rekap E-Presensi untuk mengisi basis data kehadiran pegawai."/>
                @endif
            </div>
        </div>
    </div>

    {{-- ============ DGT (DIGITRANS) ============ --}}
    <div class="card">
        <div class="card-header">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-navy-50 flex items-center justify-center shrink-0">
                    <x-icon name="refresh" class="w-5 h-5 text-navy-600"/>
                </div>
                <div>
                    <p class="card-title mb-0.5">DGT — DigiTrans</p>
                    <p class="text-xs text-slate-500">Data pegawai &amp; akses login terpusat (TransKinerja hanya membaca)</p>
                </div>
            </div>
        </div>
        <div class="p-5 pt-0 space-y-4">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-slate-500">Status</dt>
                    <dd>
                        @if ($digitrans['aktif'] && $digitrans['koneksi'])
                            <span class="badge-disetujui">Terhubung</span>
                        @elseif ($digitrans['aktif'])
                            <span class="badge-revisi">Aktif — koneksi gagal</span>
                        @else
                            <span class="badge-draft">Nonaktif (login lokal)</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between"><dt class="text-slate-500">Akun tersinkron</dt><dd class="font-semibold">{{ number_format($digitrans['pegawai_tersinkron'], 0, ',', '.') }} akun</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Sinkron terakhir</dt><dd class="font-semibold">{{ $digitrans['sinkron_terakhir']?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Sinkron otomatis</dt><dd class="font-semibold">{{ $digitrans['sinkron_otomatis'] ? 'tiap 15 menit' : 'nonaktif' }}</dd></div>
            </dl>

            @can('kelola-integrasi')
                <form action="{{ route('integrasi.sinkronDgt') }}" method="POST" class="rounded-xl border border-navy-100 bg-navy-50/50 p-4 space-y-3">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-sm">
                            <p class="font-semibold text-navy-800">Tarik data pegawai &amp; akun DigiTrans</p>
                            <p class="text-xs text-slate-500">Nama, NIP, jabatan, unit, pangkat, status kepegawaian, dsb. diperbarui dari DGT.</p>
                        </div>
                        <button class="btn-primary" @unless($digitrans['aktif']) disabled @endunless><x-icon name="refresh" class="w-4 h-4"/> Sinkron Sekarang</button>
                    </div>
                    <p class="text-xs text-slate-500">Saat aktif, password &amp; data pegawai mengikuti database DigiTrans (akun dibuat otomatis saat login). Periksa koneksi &amp; mapping: <code>php artisan digitrans:cek</code>.</p>
                </form>
            @else
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-500">
                    Anda dapat memantau status sinkronisasi DGT. Sinkronisasi dikelola Admin Bagian &amp; Superadmin.
                </div>
            @endcan

            <div class="rounded-xl border border-slate-200 p-4 text-xs text-slate-500 space-y-1.5">
                <p class="font-semibold text-slate-600 text-sm">Keterangan integrasi</p>
                <p>• E-Presensi: data kehadiran TPP diimpor dari file Excel rekap yang disampaikan di grup — dari data tersebut tunjangan kinerja &amp; uang makan dikalkulasi pada menu <strong>Tunjangan &amp; Uang Makan</strong>.</p>
                <p>• DGT: TransKinerja hanya <em>membaca</em> (SELECT) database DigiTrans di server yang sama — status aktif akun mengikuti DigiTrans; role, atasan &amp; OTP tetap dikelola Superadmin.</p>
            </div>
        </div>
    </div>
</div>

{{-- ============ RIWAYAT INTEGRASI ============ --}}
<div class="card">
    <div class="card-header">
        <p class="card-title">Riwayat Integrasi</p>
        <p class="text-xs text-slate-500">15 aktivitas terakhir: import E-Presensi &amp; sinkron DGT</p>
    </div>
    @if ($riwayat->isNotEmpty())
        <div class="table-wrap overflow-x-auto">
            <table class="data-table text-sm">
                <thead>
                <tr><th>Waktu</th><th>Aktivitas</th><th>Sumber</th><th>Ringkasan</th><th>Oleh</th></tr>
                </thead>
                <tbody>
                @foreach ($riwayat as $log)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $log->created_at?->translatedFormat('d M Y H:i') }}</td>
                        <td>
                            @if ($log->aksi === 'import')
                                <span class="badge-diajukan">Import E-Presensi</span>
                            @elseif ($log->aksi === 'digitrans-sync')
                                <span class="badge-disetujui">Sinkron DGT</span>
                            @else
                                <span class="badge-draft">{{ $log->aksi }}</span>
                            @endif
                        </td>
                        <td class="text-xs text-slate-500">{{ $log->modul }}</td>
                        <td class="text-xs">{{ $log->deskripsi }}</td>
                        <td class="text-xs text-slate-600">{{ $log->aktor?->name ?? 'Sistem' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="p-5 pt-0"><x-empty message="Belum ada aktivitas import E-Presensi maupun sinkron DGT."/></div>
    @endif
</div>
@endsection
