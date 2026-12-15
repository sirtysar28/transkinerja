<?php

namespace App\Http\Controllers;

use App\Models\BukuSakuEntri;
use App\Models\BukuSakuKategori;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;

/**
 * Modul Kategori Penerapan Buku Saku Pegawai — Update 21 November 2026.
 * Setiap pegawai mencatat hal penting pekerjaan pada "buku saku" digitalnya
 * dan mengelompokkannya per kategori penerapan (dikelola Superadmin).
 */
class BukuSakuController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $q = $request->query('q');
        $kategori = $request->query('kategori');

        $entris = BukuSakuEntri::with(['kategori', 'user'])
            ->when($user->role === User::ROLE_PEGAWAI, fn ($qq) => $qq->where('user_id', $user->id))
            ->when($user->role === User::ROLE_ATASAN, fn ($qq) => $qq->where(fn ($w) => $w->where('user_id', $user->id)->orWhereIn('user_id', $user->bawahan()->pluck('id'))))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($qq) => $qq->where(fn ($w) => $w->where('user_id', $user->id)->orWhereHas('user', fn ($u) => $u->where('unit_kerja_id', $user->unit_kerja_id))))
            ->when($q, fn ($qq) => $qq->where(fn ($w) => $w->where('judul', 'like', "%{$q}%")->orWhere('isi', 'like', "%{$q}%")))
            ->when($kategori, fn ($qq) => $qq->where('kategori_id', $kategori))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->paginate(10)->withQueryString();

        return view('bukusaku.index', [
            'entris' => $entris,
            'kategoriList' => BukuSakuKategori::orderBy('nama')->get(),
            'isSuperadmin' => $user->role === User::ROLE_SUPERADMIN,
            'filter' => $request->only(['q', 'kategori']),
            // Jenis-jenis buku saku: Merah, Kuning, Hijau, Biru & Hitam (Update 12 Des 2026)
            'jenisWarna' => $this->jenisWarna($user),
        ]);
    }

    public function create()
    {
        return view('bukusaku.form', [
            'entri' => new BukuSakuEntri(['tanggal' => today()->format('Y-m-d')]),
            'kategoriList' => BukuSakuKategori::where('is_aktif', true)->orderBy('nama')->get(),
        ]);
    }

    /**
     * Ringkasan jenis-jenis buku saku menurut warna baku — Merah, Kuning, Hijau,
     * Biru & Hitam — dengan jumlah catatan sesuai cakupan peran pengguna.
     */
    private function jenisWarna(User $user): array
    {
        $cakupan = BukuSakuEntri::query()
            ->when($user->role === User::ROLE_PEGAWAI, fn ($q) => $q->where('user_id', $user->id))
            ->when($user->role === User::ROLE_ATASAN, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $user->id)->orWhereIn('user_id', $user->bawahan()->pluck('id'))))
            ->when($user->role === User::ROLE_ADMIN_UNIT && $user->unit_kerja_id, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $user->id)->orWhereHas('user', fn ($u) => $u->where('unit_kerja_id', $user->unit_kerja_id))));

        $ringkasan = [];
        foreach (BukuSakuKategori::JENIS_WARNA as $warna => $label) {
            $ringkasan[$warna] = [
                'label' => $label,
                'jumlah' => (clone $cakupan)->whereHas('kategori', fn ($q) => $q->where('warna', $warna))->count(),
            ];
        }

        return $ringkasan;
    }

    public function store(Request $request)
    {
        $valid = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'kategori_id' => ['required', 'exists:buku_saku_kategoris,id'],
            'tanggal' => ['required', 'date'],
            'isi' => ['required', 'string'],
        ], [
            'judul.required' => 'Judul catatan wajib diisi.',
            'kategori_id.required' => 'Pilih kategori penerapan.',
            'tanggal.required' => 'Tanggal wajib diisi.',
            'isi.required' => 'Isi catatan wajib diisi.',
        ]);

        $entri = BukuSakuEntri::create($valid + ['user_id' => $request->user()->id]);
        AuditService::catat('tambah', 'Buku Saku', "Tambah catatan buku saku \"{$entri->judul}\".", BukuSakuEntri::class, $entri->id);

        return redirect()->route('buku-saku.show', $entri)->with('sukses', 'Catatan buku saku tersimpan.');
    }

    public function show(BukuSakuEntri $bukuSaku)
    {
        $this->cekAkses($bukuSaku);

        return view('bukusaku.show', ['entri' => $bukuSaku->load(['kategori', 'user'])]);
    }

    public function edit(Request $request, BukuSakuEntri $bukuSaku)
    {
        $this->cekAkses($bukuSaku);
        if (! $this->bolehUbah($request->user(), $bukuSaku)) {
            abort(403, 'Hanya pemilik catatan atau Superadmin yang dapat mengubah.');
        }

        return view('bukusaku.form', [
            'entri' => $bukuSaku,
            'kategoriList' => BukuSakuKategori::where('is_aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function update(Request $request, BukuSakuEntri $bukuSaku)
    {
        $this->cekAkses($bukuSaku);
        if (! $this->bolehUbah($request->user(), $bukuSaku)) {
            abort(403, 'Hanya pemilik catatan atau Superadmin yang dapat mengubah.');
        }

        $valid = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'kategori_id' => ['required', 'exists:buku_saku_kategoris,id'],
            'tanggal' => ['required', 'date'],
            'isi' => ['required', 'string'],
        ], [
            'judul.required' => 'Judul catatan wajib diisi.',
            'kategori_id.required' => 'Pilih kategori penerapan.',
            'tanggal.required' => 'Tanggal wajib diisi.',
            'isi.required' => 'Isi catatan wajib diisi.',
        ]);

        $bukuSaku->update($valid);
        AuditService::catat('ubah', 'Buku Saku', "Ubah catatan buku saku \"{$bukuSaku->judul}\".", BukuSakuEntri::class, $bukuSaku->id);

        return redirect()->route('buku-saku.show', $bukuSaku)->with('sukses', 'Catatan buku saku diperbarui.');
    }

    public function destroy(Request $request, BukuSakuEntri $bukuSaku)
    {
        $this->cekAkses($bukuSaku);
        if (! $this->bolehUbah($request->user(), $bukuSaku)) {
            abort(403, 'Hanya pemilik catatan atau Superadmin yang dapat menghapus.');
        }

        AuditService::catat('hapus', 'Buku Saku', "Hapus catatan buku saku \"{$bukuSaku->judul}\".", BukuSakuEntri::class, $bukuSaku->id);
        $bukuSaku->delete();

        return redirect()->route('buku-saku.index')->with('sukses', 'Catatan buku saku dihapus.');
    }

    // ---------- Kategori penerapan (Superadmin) ----------

    public function kategoriStore(Request $request)
    {
        $valid = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string'],
            'warna' => ['nullable', 'in:'.implode(',', array_keys(BukuSakuKategori::JENIS_WARNA))],
        ], [
            'nama.required' => 'Nama kategori wajib diisi.',
            'warna.in' => 'Warna jenis buku saku harus salah satu dari: Merah, Kuning, Hijau, Biru, Hitam.',
        ]);

        $kode = mb_strtoupper(substr(preg_replace('/[^A-Za-z0-9]+/u', '', $valid['nama']), 0, 20));
        $kategori = BukuSakuKategori::updateOrCreate(
            ['kode' => $kode],
            $valid + ['is_aktif' => true]
        );
        AuditService::catat('tambah', 'Buku Saku', "Tambah kategori penerapan \"{$kategori->nama}\".", BukuSakuKategori::class, $kategori->id);

        return back()->with('sukses', 'Kategori penerapan "'.$kategori->nama.'" tersimpan.');
    }

    public function kategoriToggle(Request $request, BukuSakuKategori $kategori)
    {
        $kategori->update(['is_aktif' => ! $kategori->is_aktif]);
        AuditService::catat($kategori->is_aktif ? 'aktifkan' : 'nonaktifkan', 'Buku Saku', "Ubah status kategori \"{$kategori->nama}\".", BukuSakuKategori::class, $kategori->id);

        return back()->with('sukses', 'Kategori "'.$kategori->nama.'" '.($kategori->is_aktif ? 'diaktifkan' : 'dinonaktifkan').'.');
    }

    // ---------- Pembantu ----------

    private function bolehUbah(User $user, BukuSakuEntri $entri): bool
    {
        return $user->role === User::ROLE_SUPERADMIN || $entri->user_id === $user->id;
    }

    /** Pegawai hanya melihat catatan sendiri; peran lain sesuai cakupan (dijalankan di index). */
    private function cekAkses(BukuSakuEntri $entri): void
    {
        $user = request()->user();
        if ($user->role === User::ROLE_PEGAWAI && $entri->user_id !== $user->id) {
            abort(403, 'Anda tidak memiliki hak akses ke catatan ini.');
        }
    }
}
