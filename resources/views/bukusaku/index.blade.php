@extends('layouts.app')
@section('title', 'Buku Saku Pegawai')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">Buku Saku Pegawai</h1>
        <p class="page-sub">Catatan penting pekerjaan dikelompokkan menurut kategori penerapan buku saku pegawai.</p>
    </div>
    <a href="{{ route('buku-saku.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="w-4 h-4"/> Catatan Baru</a>
</div>

@if ($isSuperadmin)
<div class="card">
    <div class="card-header">
        <p class="card-title">Kategori Penerapan Buku Saku</p>
        <p class="text-xs text-slate-500 mt-0.5">Kelola kategori pengelompokan catatan buku saku pegawai (khusus Superadmin).</p>
    </div>
    <div class="p-5 pt-0 grid lg:grid-cols-3 gap-5">
        <form action="{{ route('buku-saku.kategori.store') }}" method="POST" class="card p-4 space-y-3 self-start">
            @csrf
            <p class="font-semibold text-sm text-navy-800">Tambah Kategori</p>
            <div>
                <label class="label" for="kat-nama">Nama kategori</label>
                <input id="kat-nama" type="text" name="nama" required maxlength="100" class="input" placeholder="mis. SOP &amp; Petunjuk Teknis"/>
            </div>
            <div>
                <label class="label" for="kat-warna">Warna jenis buku saku</label>
                <select id="kat-warna" name="warna" class="select">
                    @foreach (\App\Models\BukuSakuKategori::JENIS_WARNA as $w => $labelWarna)
                        <option value="{{ $w }}" @selected($w === 'hitam')>{{ $labelWarna }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="kat-desk">Deskripsi <span class="text-slate-400">(opsional)</span></label>
                <textarea id="kat-desk" name="deskripsi" rows="2" class="input" placeholder="Keterangan singkat kategori"></textarea>
            </div>
            <button class="btn-primary btn-sm w-full"><x-icon name="plus" class="w-4 h-4"/> Simpan Kategori</button>
        </form>

        <div class="lg:col-span-2 table-wrap">
            <table class="data-table">
                <thead><tr><th>Kategori</th><th>Jumlah Catatan</th><th class="text-center">Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($kategoriList as $k)
                    <tr>
                        <td>
                            <div class="flex items-center gap-2">
                                <span class="badge border {{ $k->kelasWarna() }}">{{ $k->kode }}</span>
                                <div>
                                    <p class="font-semibold text-navy-800">{{ $k->nama }}</p>
                                    <p class="text-xs text-slate-400">{{ $k->deskripsi ?? '—' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="text-center font-semibold">{{ $k->entris()->count() }}</td>
                        <td class="text-center">
                            <span class="{{ $k->is_aktif ? 'badge-disetujui' : 'badge-draft' }}">{{ $k->is_aktif ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td>
                            <form action="{{ route('buku-saku.kategori.toggle', $k) }}" method="POST">
                                @csrf
                                <button class="btn-ghost btn-sm" data-confirm="{{ $k->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }} kategori «{{ $k->nama }}»?">
                                    <x-icon name="{{ $k->is_aktif ? 'lock' : 'unlock' }}" class="w-4 h-4"/> {{ $k->is_aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-slate-400 py-6">Belum ada kategori — tambahkan di form samping.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

<div class="card">
    <div class="card-header">
        <div>
            <p class="card-title">Jenis-Jenis Buku Saku</p>
            <p class="text-xs text-slate-500 mt-0.5">Jenis penerapan buku saku pegawai menurut warna: Merah, Kuning, Hijau, Biru dan Hitam.</p>
        </div>
    </div>
    <div class="p-5 pt-0 grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
        @php
            /* Kelas badge per jenis warna — ditulis langsung di blade agar selalu
               terbaca Tailwind (file app/Models/*.php tidak dipindai saat build). */
            $badgeWarna = [
                'merah'  => 'bg-rose-100 text-rose-800 border-rose-300',
                'kuning' => 'bg-amber-100 text-amber-800 border-amber-300',
                'hijau'  => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'biru'   => 'bg-sky-100 text-sky-800 border-sky-300',
                'hitam'  => 'bg-slate-800 text-white border-slate-900',
            ];
        @endphp
        @foreach ($jenisWarna as $warna => $jenis)
            {{-- Semua kartu berlatar putih — warna jenis terlihat dari gambar buku saku --}}
            <div class="group rounded-xl border border-slate-200 bg-white overflow-hidden shadow-card transition hover:shadow-lg hover:-translate-y-0.5">
                {{-- Gambar buku saku sesuai jenis warna (Merah, Kuning, Hijau, Biru, Hitam) --}}
                <img src="{{ asset(\App\Models\BukuSakuKategori::gambarJenis($warna)) }}"
                     alt="Buku saku jenis {{ $jenis['label'] }}"
                     class="w-full aspect-[591/835] object-cover object-top bg-white"
                     loading="lazy"/>
                <div class="p-3 border-t border-slate-100 text-navy-800">
                    <div class="flex items-center justify-between gap-2">
                        <span class="badge border {{ $badgeWarna[$warna] ?? 'bg-navy-50 text-navy-700 border-navy-100' }}">{{ $jenis['label'] }}</span>
                        <span class="text-xs text-slate-500">catatan</span>
                    </div>
                    <p class="mt-2 text-2xl font-extrabold leading-none text-navy-900">{{ $jenis['jumlah'] }}</p>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="card">
    <div class="card-header">
        <p class="card-title">Daftar Catatan Buku Saku</p>
        <form method="GET" class="flex flex-wrap items-center gap-2" data-no-loader>
            <select name="kategori" data-autosubmit class="select !py-2 !w-auto text-xs font-medium">
                <option value="">Semua Kategori</option>
                @foreach ($kategoriList->where('is_aktif', true) as $k)
                    <option value="{{ $k->id }}" @selected(($filter['kategori'] ?? '') == $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
            <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Cari judul / isi…" class="input !py-2 !w-44 text-xs"/>
            <button class="btn-secondary btn-sm"><x-icon name="search" class="w-4 h-4"/> Cari</button>
        </form>
    </div>

    @if ($entris->isNotEmpty())
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Tanggal</th><th>Judul Catatan</th><th>Kategori</th><th>Pencatat</th><th></th></tr></thead>
                <tbody>
                @foreach ($entris as $e)
                    <tr>
                        <td class="font-semibold text-navy-800 whitespace-nowrap">{{ $e->tanggal->translatedFormat('d M Y') }}</td>
                        <td>
                            <a href="{{ route('buku-saku.show', $e) }}" class="font-semibold text-navy-800 hover:text-gold-600">{{ $e->judul }}</a>
                            <p class="text-xs text-slate-400 line-clamp-1">{{ Str::limit(strip_tags($e->isi), 90) }}</p>
                        </td>
                        <td><span class="badge border {{ $e->kategori?->kelasWarna() ?? 'bg-navy-50 text-navy-700 border-navy-100' }}">{{ $e->kategori?->nama ?? '—' }}</span></td>
                        <td class="text-xs text-slate-500">{{ $e->user?->name ?? '—' }}</td>
                        <td>
                            <div class="flex items-center gap-1">
                                <a href="{{ route('buku-saku.show', $e) }}" class="btn-ghost btn-sm" title="Lihat"><x-icon name="eye" class="w-4 h-4"/></a>
                                @if (auth()->user()->role === \App\Models\User::ROLE_SUPERADMIN || $e->user_id === auth()->id())
                                    <a href="{{ route('buku-saku.edit', $e) }}" class="btn-ghost btn-sm" title="Ubah"><x-icon name="edit" class="w-4 h-4"/></a>
                                    <form action="{{ route('buku-saku.destroy', $e) }}" method="POST">
                                        @csrf @method('DELETE')
                                        <button class="btn-ghost btn-sm !text-rose-500" data-confirm="Hapus catatan «{{ $e->judul }}»?" title="Hapus"><x-icon name="trash" class="w-4 h-4"/></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 sm:px-5 py-4">{{ $entris->links() }}</div>
    @else
        <x-empty icon="clipboard" teks="Belum ada catatan buku saku" sub="Catat hal penting pekerjaan Anda — klik «Catatan Baru» di kanan atas."/>
    @endif
</div>
@endsection
