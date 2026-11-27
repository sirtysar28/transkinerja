<?php

namespace Tests\Feature;

use App\Models\KehadiranTpp;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Update 26 November 2026 (catatan masukan "Catatan Masukan 26 Nov - transkinerja"):
 * "Pengembangan Modul Integrasi E-Presensi dan DGT" menjadi modul tersendiri
 * dengan menu sendiri — import rekap E-Presensi & sinkron DGT (DigiTrans).
 */
class Update26NovTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role): User
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);

        return User::factory()->create([
            'role' => $role,
            'unit_kerja_id' => $unit->id,
            'username' => 'u-'.$role,
            'email' => 'u-'.$role.'@transmigrasi.go.id',
        ]);
    }

    /** Berkas Excel meniru format rekap E-Presensi (Oktober 2026). */
    private function berkasRekap(): string
    {
        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->fromArray([
            ['Nama', 'NIP/NIK', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Check in', 'Check Out', 'KET', 'Terlambat', 'Plg, Cepat', 'Unit Kerja'],
            // 46296 = 2026-10-01 · 0,3125 = 07.30 · 0,6667 = 16.00
            ['Pegawai Integrasi, S,T,', '19880909 201403 2 002', 46296, 0.3125, 0.6666666666666666, 0.3125, 0.6666666666666666, '', null, null, 'Setjen'],
            ['Pegawai Integrasi, S,T,', '19880909 201403 2 002', 46297, 0.3125, 0.6666666666666666, 0.3229166666666667, 0.6666666666666666, '', null, null, 'Setjen'],
        ], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'rekap-integrasi').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return $path;
    }

    public function test_menu_integrasi_tampil_sesuai_peran(): void
    {
        $super = $this->buatUser('superadmin');
        $adminUnit = $this->buatUser('admin_unit');
        $pimpinan = $this->buatUser('pimpinan');
        $pegawai = $this->buatUser('pegawai');

        // Menu tampil di sidebar admin bagian, pimpinan & superadmin
        $this->actingAs($super)->get('/dashboard')->assertOk()->assertSee('Integrasi E-Presensi');
        $this->actingAs($adminUnit)->get('/dashboard')->assertOk()->assertSee('Integrasi E-Presensi');
        $this->actingAs($pimpinan)->get('/dashboard')->assertOk()->assertSee('Integrasi E-Presensi');

        // Pegawai tidak melihat menu modul integrasi
        $this->actingAs($pegawai)->get('/dashboard')->assertOk()->assertDontSee('Integrasi E-Presensi');
    }

    public function test_halaman_integrasi_sesuai_kewenangan(): void
    {
        $super = $this->buatUser('superadmin');
        $adminUnit = $this->buatUser('admin_unit');
        $pimpinan = $this->buatUser('pimpinan');
        $pegawai = $this->buatUser('pegawai');

        // Halaman modul dapat dibuka admin bagian, pimpinan & superadmin
        $this->actingAs($super)->get(route('integrasi.index'))->assertOk()->assertSee('E-Presensi')->assertSee('DGT');
        $this->actingAs($adminUnit)->get(route('integrasi.index'))->assertOk();
        $this->actingAs($pimpinan)->get(route('integrasi.index'))->assertOk()->assertSee('Anda dapat memantau status');

        // Pegawai tidak berhak membuka modul integrasi
        $this->actingAs($pegawai)->get(route('integrasi.index'))->assertForbidden();
    }

    public function test_import_epresensi_via_modul_integrasi(): void
    {
        $super = $this->buatUser('superadmin');
        $path = $this->berkasRekap();

        $this->actingAs($super)
            ->post(route('integrasi.import'), [
                'berkas' => new \Illuminate\Http\UploadedFile($path, 'rekap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'bulan' => 10,
                'tahun' => 2026,
            ])
            ->assertRedirect(route('integrasi.index'))
            ->assertSessionHas('sukses');

        $this->assertSame(2, KehadiranTpp::where('bulan', 10)->where('tahun', 2026)->count(), 'Baris kehadiran tersimpan dari import modul integrasi.');
    }

    public function test_import_integrasi_dibatasi_admin_dan_superadmin(): void
    {
        $pimpinan = $this->buatUser('pimpinan');
        $path = $this->berkasRekap();

        // Pimpinan memantau read-only — tidak boleh import
        $this->actingAs($pimpinan)
            ->post(route('integrasi.import'), [
                'berkas' => new \Illuminate\Http\UploadedFile($path, 'rekap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                'bulan' => 10,
                'tahun' => 2026,
            ])
            ->assertForbidden();
    }

    public function test_sinkron_dgt_nonaktif_memberi_pesan_gagal(): void
    {
        $super = $this->buatUser('superadmin');

        // Integrasi DigiTrans tidak dikonfigurasi pada lingkungan uji → pesan gagal
        $this->actingAs($super)
            ->post(route('integrasi.sinkronDgt'))
            ->assertSessionHas('gagal');
    }
}
