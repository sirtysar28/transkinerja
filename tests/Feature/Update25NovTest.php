<?php

namespace Tests\Feature;

use App\Models\PeriodeLaporan;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\KehadiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Update 25 November 2026 — perbaikan temuan pengguna + import absensi per unit kerja:
 * 1. Tombol "Kelola Periode" hanya tampil untuk admin bagian & superadmin
 *    (tidak untuk pegawai/atasan/pimpinan); admin bagian boleh MELIHAT tab periode.
 * 2. Halaman presensi menampilkan jam WIB (Asia/Jakarta, GMT+7).
 * 3. Import kehadiran membaca semua sheet, mewarisi nama/NIP sel gabungan,
 *    memfilter blok bulan lain, dan memetakan unit secara aman (kata utuh).
 */
class Update25NovTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role): User
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'UT'], ['nama' => 'Unit Testing']);

        return User::factory()->create(['role' => $role, 'unit_kerja_id' => $unit]);
    }

    private function aktifkanPeriode(): void
    {
        PeriodeLaporan::create([
            'bulan' => 10, 'tahun' => 2026, 'is_aktif' => true,
            'tanggal_buka' => '2026-10-01', 'tanggal_tutup' => '2026-10-31',
        ]);
    }

    // ---------- 1. Tombol "Kelola Periode" ----------

    public function test_tombol_kelola_periode_hanya_admin_bagian_dan_superadmin(): void
    {
        $this->aktifkanPeriode();

        // Pegawai & Pimpinan: kartu periode boleh tampil, tombol TIDAK
        foreach (['pegawai', 'atasan', 'pimpinan'] as $role) {
            $r = $this->actingAs($this->buatUser($role))->get('/dashboard');
            $r->assertOk();
            $this->assertFalse(false !== strpos($r->getContent(), 'Kelola Periode'), "tombol tampil untuk {$role}");
        }

        // Admin bagian & Superadmin: tombol tampil
        foreach (['admin_unit', 'superadmin'] as $role) {
            $r = $this->actingAs($this->buatUser($role))->get('/dashboard');
            $r->assertOk()->assertSee('Kelola Periode');
        }
    }

    public function test_admin_bagian_bisa_melihat_tab_periode_tanpa_mengubah(): void
    {
        $this->aktifkanPeriode();
        PeriodeLaporan::create([
            'bulan' => 11, 'tahun' => 2026, 'is_aktif' => false,
            'tanggal_buka' => '2026-11-01', 'tanggal_tutup' => '2026-11-30',
        ]);

        $r = $this->actingAs($this->buatUser('admin_unit'))->get('/pengaturan?tab=periode');
        $r->assertOk()->assertSee('Daftar Periode')->assertSee('hanya lihat');
        $this->assertFalse(false !== strpos($r->getContent(), 'Tambah Periode'));

        // Mutasi periode tetap superadmin saja
        $this->actingAs($this->buatUser('admin_unit'))
            ->post('/pengaturan/periode', ['bulan' => 12, 'tahun' => 2026, 'tanggal_buka' => '2026-12-01', 'tanggal_tutup' => '2026-12-31'])
            ->assertForbidden();
    }

    // ---------- 2. Jam WIB pada presensi ----------

    public function test_halaman_presensi_menampilkan_jam_wib(): void
    {
        $r = $this->actingAs($this->buatUser('pegawai'))->get('/presensi');
        $r->assertOk()->assertSee('data-jam-wib')->assertSee('WIB');
    }

    // ---------- 3. Import kehadiran ----------

    /** Buat berkas .xlsx rekap mini menyerupai file unit (sel gabungan + sheet ganda). */
    private function berkasRekap(): UploadedFile
    {
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet PNS — header + 3 baris (2 terakhir tanpa nama/NIP: sel gabungan)
        $ws = $sheet->getActiveSheet()->setTitle('PNS');
        $ws->fromArray([
            ['Nama', 'NIP/NIK', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Check in', 'Check Out', 'KET', 'Unit Kerja'],
            ['Budi, S:T', '198001012010011001', '01/10/2026', 0.3125, 0.66666666666667, 0.32986111111111, 0.70833333333333, '', 'Setjen'],
            ['', '', '02/10/2026', 0.3125, 0.66666666666667, 'D', '', 'Dinas', ''],
            ['', '', '05/10/2026', 0.3125, 0.66666666666667, 0.3125, 0.68055555555556, '', ''],
            ['', '', '05/01/2026', 0.3125, 0.66666666666667, 0.3125, 0.68, '', ''], // blok sisa bulan lain
        ], null, 'A1');

        // Sheet PPPK — pegawai kedua
        $ws2 = $sheet->createSheet()->setTitle('PPPK');
        $ws2->fromArray([
            ['Nama', 'NIP/NIK', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Check in', 'Check Out', 'KET', 'Unit Kerja'],
            ['Siti, A:MD', '199203152024212001', 46296, 0.3125, 0.66666666666667, 0.31597222222222, 0.71527777777778, '', 'Setjen'],
            ['', '', 46297, 0.3125, 0.66666666666667, 'CT', '', '', ''],
        ], null, 'A1');

        $tmp = tempnam(sys_get_temp_dir(), 'rekap-uji').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($tmp);

        return new UploadedFile($tmp, 'rekap-oktober.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_import_membaca_semua_sheet_dan_memfilter_bulan(): void
    {
        [$baris, $err] = KehadiranService::bacaExcel($this->berkasRekap()->getRealPath(), 10, 2026);

        $this->assertSame([], $err);
        // 3 baris Budi (Oktober) + 2 baris Siti — baris Januari dibuang
        $this->assertCount(5, $baris);
        $this->assertSame('2026-10-01', $baris[0]['tanggal']);
        $this->assertSame('198001012010011001', $baris[1]['nip'], 'baris sel gabungan mewarisi NIP');
        $this->assertSame('D', $baris[1]['kode']);
        $this->assertSame('Sekretariat Jenderal Kementerian Transmigrasi', $baris[2]['unit_kerja'], 'unit mewarisi & alias Setjen berlaku');
        $this->assertSame(25, $baris[0]['terlambat_menit'], '07:55 - 07:30 = 25 menit');
    }

    public function test_unit_kata_utuh_tidak_nyasar_ke_unit_lain(): void
    {
        UnitKerja::create(['kode' => 'DITJENPEMK', 'nama' => 'Ditjen PEMK', 'is_aktif' => true]);

        // 'Itjen' TIDAK boleh cocok dengan 'Ditjen PEMK' (substring 'itjen') —
        // boleh membuat unit baru bernama persis 'Itjen', tidak menempel ke unit lain.
        $id = KehadiranService::unitId('Itjen');
        $this->assertNotNull($id);
        $this->assertSame('Itjen', UnitKerja::find($id)?->nama);

        // nama persis tetap cocok
        $this->assertSame('Ditjen PEMK', UnitKerja::find(KehadiranService::unitId('Ditjen PEMK'))?->nama);
    }

    public function test_import_melalui_halaman_dengan_periode(): void
    {
        $admin = $this->buatUser('admin_unit');
        $r = $this->actingAs($admin)->post('/kehadiran/import', [
            'berkas' => $this->berkasRekap(),
            'bulan' => 10,
            'tahun' => 2026,
        ]);
        $r->assertRedirect()->assertSessionHas('sukses');

        $this->assertSame(2, DB::table('kehadiran_tpp')->distinct()->count('nip'));
        $this->assertSame(5, DB::table('kehadiran_tpp')->count());
    }
}
