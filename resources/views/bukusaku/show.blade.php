@extends('layouts.app')
@section('title', $entri->judul)

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">Catatan Buku Saku</h1>
        <p class="page-sub">{{ $entri->kategori?->nama }} · {{ $entri->tanggal->translatedFormat('d F Y') }}</p>
    </div>
    <div class="flex items-center gap-2">
        @if (auth()->user()->role === \App\Models\User::ROLE_SUPERADMIN || $entri->user_id === auth()->id())
            <a href="{{ route('buku-saku.edit', $entri) }}" class="btn-secondary btn-sm"><x-icon name="edit" class="w-4 h-4"/> Ubah</a>
            <form action="{{ route('buku-saku.destroy', $entri) }}" method="POST">
                @csrf @method('DELETE')
                <button class="btn-danger btn-sm" data-confirm="Hapus catatan «{{ $entri->judul }}»?"><x-icon name="trash" class="w-4 h-4"/> Hapus</button>
            </form>
        @endif
        <a href="{{ route('buku-saku.index') }}" class="btn-secondary btn-sm"><x-icon name="arrow-uturn" class="w-4 h-4"/> Kembali</a>
    </div>
</div>

<div class="card max-w-3xl">
    <div class="card-header flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="badge border {{ $entri->kategori?->kelasWarna() ?? 'bg-navy-50 text-navy-700 border-navy-100' }}">{{ $entri->kategori?->nama ?? 'Tanpa Kategori' }}</span>
            <span class="text-xs text-slate-400"><x-icon name="user" class="w-3.5 h-3.5 inline"/> {{ $entri->user?->name ?? '—' }}</span>
        </div>
        <span class="text-xs text-slate-400">{{ $entri->tanggal->translatedFormat('l, d F Y') }}</span>
    </div>
    <div class="p-5 sm:p-6">
        <h2 class="font-bold text-navy-800 text-lg mb-3">{{ $entri->judul }}</h2>
        <div class="prose prose-sm max-w-none text-slate-700 whitespace-pre-line">{{ $entri->isi }}</div>
    </div>
    @if ($entri->kategori?->deskripsi)
        <div class="px-5 sm:px-6 pb-5 text-xs text-slate-400">Kategori «{{ $entri->kategori->nama }}» — {{ $entri->kategori->deskripsi }}</div>
    @endif
</div>
@endsection
