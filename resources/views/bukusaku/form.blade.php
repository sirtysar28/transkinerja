@extends('layouts.app')
@section('title', $entri->exists ? 'Ubah Catatan Buku Saku' : 'Catatan Buku Saku Baru')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="page-title">{{ $entri->exists ? 'Ubah Catatan Buku Saku' : 'Catatan Buku Saku Baru' }}</h1>
        <p class="page-sub">Kelompokkan catatan penting pekerjaan Anda menurut kategori penerapan buku saku.</p>
    </div>
    <a href="{{ route('buku-saku.index') }}" class="btn-secondary btn-sm"><x-icon name="arrow-uturn" class="w-4 h-4"/> Kembali</a>
</div>

<div class="card max-w-3xl">
    <form action="{{ $entri->exists ? route('buku-saku.update', $entri) : route('buku-saku.store') }}" method="POST" class="p-5 sm:p-6 space-y-4">
        @csrf
        @if ($entri->exists)
            @method('PUT')
        @endif

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="judul">Judul catatan <span class="text-rose-500">*</span></label>
                <input id="judul" type="text" name="judul" value="{{ old('judul', $entri->judul) }}" required maxlength="150" class="input" placeholder="mis. Pengingat laporan bulanan Biro OSDM"/>
                @error('judul')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="tanggal">Tanggal <span class="text-rose-500">*</span></label>
                <input id="tanggal" type="date" name="tanggal" value="{{ old('tanggal', $entri->tanggal?->format('Y-m-d')) }}" required class="input"/>
                @error('tanggal')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label class="label" for="kategori_id">Kategori penerapan <span class="text-rose-500">*</span></label>
            <select id="kategori_id" name="kategori_id" required class="select">
                <option value="">— Pilih kategori —</option>
                @foreach ($kategoriList as $k)
                    <option value="{{ $k->id }}" @selected(old('kategori_id', $entri->kategori_id) == $k->id)>{{ $k->nama }}</option>
                @endforeach
            </select>
            @error('kategori_id')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="label" for="isi">Isi catatan <span class="text-rose-500">*</span></label>
            <textarea id="isi" name="isi" rows="7" required class="input" placeholder="Tuliskan pokok-pokok catatan: langkah, tenggat, pihak terkait, hasil…">{{ old('isi', $entri->isi) }}</textarea>
            @error('isi')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('buku-saku.index') }}" class="btn-secondary">Batal</a>
            <button class="btn-primary"><x-icon name="check" class="w-4 h-4"/> {{ $entri->exists ? 'Simpan Perubahan' : 'Simpan Catatan' }}</button>
        </div>
    </form>
</div>
@endsection
