<?php

namespace Tests\Feature;

use App\Models\OutputRef;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Poin 12 — jenis akun aplikasi: pegawai, admin bagian, pimpinan & superadmin.
 * Akun pimpinan dan superadmin dapat melihat laporan/data kinerja SEMUA pegawai.
 */
class JenisAkunTest extends TestCase
{
    use RefreshDatabase;

    public function test_label_jenis_akun_sesuai_dokumen(): void
    {
        // Empat jenis akun pada dokumen: pegawai, admin bagian, pimpinan, super admin.
        $this->assertSame('Pegawai ASN', User::ROLES[User::ROLE_PEGAWAI]);
        $this->assertSame('Admin Bagian / Unit Kerja', User::ROLES[User::ROLE_ADMIN_UNIT]);
        $this->assertSame('Pimpinan', User::ROLES[User::ROLE_PIMPINAN]);
        $this->assertSame('Superadmin', User::ROLES[User::ROLE_SUPERADMIN]);
        $this->assertTrue((new User(['role' => 'pimpinan']))->lihatSemuaPegawai());
        $this->assertTrue((new User(['role' => 'superadmin']))->lihatSemuaPegawai());
        $this->assertFalse((new User(['role' => 'pegawai']))->lihatSemuaPegawai());
    }

    public function test_pimpinan_lihat_semua_pegawai_pada_laporan(): void
    {
        $unitA = UnitKerja::firstOrCreate(['kode' => 'AAA'], ['nama' => 'Unit A']);
        $unitB = UnitKerja::firstOrCreate(['kode' => 'BBB'], ['nama' => 'Unit B']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unitB]);
        $pimpinan = User::factory()->create(['role' => 'pimpinan', 'unit_kerja_id' => $unitA]);

        // Daftar pilihan pegawai pada Laporan Kinerja memuat seluruh pegawai.
        $this->actingAs($pimpinan)->get('/laporan')
            ->assertOk()
            ->assertSee($pegawai->name);

        // Laporan milik pegawai unit lain dapat dibuka langsung.
        $this->actingAs($pimpinan)->get('/laporan?pegawai='.$pegawai->id)->assertOk();
        $this->actingAs($pimpinan)->get('/monitoring')->assertOk();
    }

    public function test_pimpinan_menemukan_seluruh_pegawai_lewat_pencarian_global(): void
    {
        $unitA = UnitKerja::firstOrCreate(['kode' => 'AAA'], ['nama' => 'Unit A']);
        $unitB = UnitKerja::firstOrCreate(['kode' => 'BBB'], ['nama' => 'Unit B']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unitB]);
        $output = OutputRef::firstOrCreate(['nama' => 'Dokumen']);
        $pegawai->logKegiatans()->create([
            'tanggal' => today()->toDateString(),
            'nama_kegiatan' => 'Rapat koordinasi lintas unit zebra',
            'output_id' => $output->id,
            'pengguna' => 'Biro OSDM',
            'status' => 'disetujui',
        ]);
        $pimpinan = User::factory()->create(['role' => 'pimpinan', 'unit_kerja_id' => $unitA]);

        // Kegiatan pegawai unit lain ditemukan…
        $this->actingAs($pimpinan)->get('/pencarian?q=zebra')
            ->assertOk()
            ->assertSee('Rapat koordinasi lintas unit zebra');

        // …begitu juga data pegawai & unit kerja.
        $this->actingAs($pimpinan)->get('/pencarian?q='.substr($pegawai->name, 0, 4))
            ->assertOk()
            ->assertSee($pegawai->name);
        $this->actingAs($pimpinan)->get('/pencarian?q=Unit B')->assertOk()->assertSee('Unit B');
    }

    public function test_semua_jenis_akun_bisa_presensi(): void
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'TEST'], ['nama' => 'Unit Testing']);
        $pimpinan = User::factory()->create(['role' => 'pimpinan', 'unit_kerja_id' => $unit]);
        $superadmin = User::factory()->create(['role' => 'superadmin', 'unit_kerja_id' => $unit]);
        $adminBagian = User::factory()->create(['role' => 'admin_unit', 'unit_kerja_id' => $unit]);

        $this->actingAs($pimpinan)->get('/presensi')->assertOk();
        $this->actingAs($superadmin)->get('/presensi')->assertOk();
        $this->actingAs($adminBagian)->get('/presensi')->assertOk();
    }
}
