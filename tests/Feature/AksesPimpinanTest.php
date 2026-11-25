<?php

namespace Tests\Feature;

use App\Models\LogKegiatan;
use App\Models\OutputRef;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Update 23 Nov 2026 — keluhan Bayu (PKL):
 * dari dashboard, akun PIMPINAN menautkan ke /pegawai & /persetujuan namun
 * kedua halaman menolak akses (403 Forbidden).
 *
 * Perbaikan: pimpinan kini dapat MEMBACA daftar pegawai & memantau antrean
 * persetujuan (read-only); aksi menilai/mengelola tetap terbatas.
 */
class AksesPimpinanTest extends TestCase
{
    use RefreshDatabase;

    private function siapkanSkema(): array
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'PIM'], ['nama' => 'Sekretariat Jenderal']);
        $output = OutputRef::firstOrCreate(['nama' => 'Dokumen']);

        $pimpinan = User::factory()->create([
            'role' => 'pimpinan',
            'unit_kerja_id' => $unit,
            'email' => 'pimpinan@transmigrasi.go.id',
        ]);
        $pegawai = User::factory()->create([
            'role' => 'pegawai',
            'unit_kerja_id' => $unit,
            'email' => 'pegawai@transmigrasi.go.id',
        ]);
        $atasan = User::factory()->create([
            'role' => 'atasan',
            'unit_kerja_id' => $unit,
            'email' => 'atasan@transmigrasi.go.id',
        ]);
        $pegawai->update(['atasan_id' => $atasan->id]);

        $log = $pegawai->logKegiatans()->create([
            'tanggal' => today()->toDateString(),
            'nama_kegiatan' => 'Menyusun laporan monitoring kinerja zebra',
            'output_id' => $output->id,
            'pengguna' => 'Biro OSDM',
            'status' => LogKegiatan::STATUS_DIAJUKAN,
        ]);

        return [$pimpinan, $pegawai, $atasan, $log];
    }

    public function test_pimpinan_bisa_membuka_halaman_pegawai(): void
    {
        [$pimpinan, $pegawai] = $this->siapkanSkema();

        // Sebelumnya: 403 Forbidden. Kini: 200 dan memuat data pegawai lintas unit.
        $this->actingAs($pimpinan)->get('/pegawai')
            ->assertOk()
            ->assertSee($pegawai->name);

        // Sidebar dashboard pimpinan kini memuat menu Pegawai & Persetujuan.
        $this->actingAs($pimpinan)->get('/dashboard')->assertOk()->assertSee('Pegawai');
    }

    public function test_pimpinan_tidak_bisa_mengelola_pegawai(): void
    {
        [$pimpinan, , , ] = $this->siapkanSkema();

        // Rute kelola tetap tertutup bagi pimpinan.
        $this->actingAs($pimpinan)->get('/pegawai/create')->assertForbidden();
        $this->actingAs($pimpinan)->get('/pegawai/template-import')->assertForbidden();
        $this->actingAs($pimpinan)->post('/pegawai/import', [])->assertForbidden();
        $this->actingAs($pimpinan)->post('/pegawai/sinkron-digitrans')->assertForbidden();
    }

    public function test_pimpinan_bisa_memantau_persetujuan_dan_riwayatnya(): void
    {
        [$pimpinan, , , $log] = $this->siapkanSkema();

        $this->actingAs($pimpinan)->get('/persetujuan')
            ->assertOk()
            ->assertSee($log->nama_kegiatan);

        $this->actingAs($pimpinan)->get('/persetujuan/riwayat')->assertOk();

        // Detail laporan bisa dibuka (mode pantau), tanpa panel keputusan.
        $this->actingAs($pimpinan)->get('/persetujuan/'.$log->id)
            ->assertOk()
            ->assertDontSee('Setujui Laporan');
    }

    public function test_pimpinan_tidak_bisa_menyetujui_atau_merevisi(): void
    {
        [$pimpinan, , , $log] = $this->siapkanSkema();

        $this->actingAs($pimpinan)->post("/persetujuan/{$log->id}/setujui")->assertForbidden();
        $this->actingAs($pimpinan)->post("/persetujuan/{$log->id}/revisi", ['catatan' => 'x'])->assertForbidden();
        $this->actingAs($pimpinan)->post("/persetujuan/{$log->id}/buka-kembali", ['catatan' => 'x'])->assertForbidden();
    }

    public function test_pegawai_biasa_tetap_tak_bisa_akses_kedua_halaman(): void
    {
        [, $pegawai] = $this->siapkanSkema();

        $this->actingAs($pegawai)->get('/pegawai')->assertForbidden();
        $this->actingAs($pegawai)->get('/persetujuan')->assertForbidden();
    }
}
