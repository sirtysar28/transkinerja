<?php

namespace Tests\Feature;

use App\Models\BukuSakuEntri;
use App\Models\BukuSakuKategori;
use App\Models\KehadiranTpp;
use App\Models\PerhitunganTpp;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\KehadiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Update TRANSKINERJA 21 November 2026:
 * modul Rekap Kehadiran (import E-Presensi), Kalkulasi Tunjangan Kinerja &
 * Uang Makan, dan Kategori Penerapan Buku Saku Pegawai.
 */
class Update21NovTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);

        return User::factory()->create(['role' => 'superadmin', 'unit_kerja_id' => $unit]);
    }

    /** Buat berkas Excel meniru format "REKAPITULASI KEHADIRAN TPP …" (nilai mentah serial Excel). */
    private function berkasRekap(): string
    {
        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->fromArray([
            ['Nama', 'NIP/NIK', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Check in', 'Check Out', 'KET', 'Terlambat', 'Plg, Cepat', 'Unit Kerja'],
            // hadir tepat waktu (46296 = 2026-10-01, 0.3125 = 07:30, 0.6667 = 16:00)
            ['Contoh Pegawai, S,I,A,', '19880909 201403 2 002', 46296, 0.3125, 0.6666666666666666, 0.3107638888888889, 0.9103472222222222, '', null, null, 'Setjen'],
            // hadir terlambat 15 menit (0.3229 ≈ 07:45)
            ['Contoh Pegawai, S,I,A,', '19880909 201403 2 002', 46297, 0.3125, 0.6875, 0.3229166666666667, 0.6875, '', null, null, 'Setjen'],
            // dinas (kode D pada kolom check-in)
            ['Contoh Pegawai, S,I,A,', '19880909 201403 2 002', 46300, 0.3125, 0.6666666666666666, 'D', '', '', null, null, 'Setjen'],
            // blok pegawai kedua — header berulang harus tetap dikenali
            ['Nama', 'NIP/NIK', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Check in', 'Check Out', 'KET', 'Terlambat', 'Plg, Cepat', 'Unit Kerja'],
            ['Pegawai Dua, S:Si:', '199201202019032008', 46296, 0.3125, 0.6666666666666666, 0.3125, 0.6666666666666666, '', null, null, 'PPKTrans'],
        ], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'rekap-test').'.xlsx';
        (new Xlsx($sheet))->save($path);

        return $path;
    }

    public function test_import_rekap_kehadiran_dari_excel(): void
    {
        $admin = $this->admin();
        $path = $this->berkasRekap();

        $r = $this->actingAs($admin)->post('/kehadiran/import', [
            'berkas' => new \Illuminate\Http\UploadedFile($path, 'REKAPITULASI-KEHADIRAN-TPP.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
        $r->assertSessionHas('sukses');

        // 4 baris tersimpan untuk 2 pegawai
        $this->assertSame(4, KehadiranTpp::count());
        $this->assertSame(2, KehadiranTpp::distinct()->count('nip'));

        // NIP dirapikan (tanpa spasi) & gelar dibakukan
        $this->assertTrue(KehadiranTpp::where('nip', '198809092014032002')->exists());
        $this->assertTrue(KehadiranTpp::where('nama', 'Contoh Pegawai, S.I.A.')->exists());
        $this->assertTrue(KehadiranTpp::where('nama', 'Pegawai Dua, S.Si.')->exists());

        // waktu & tanggal dikonversi dari serial Excel
        $h1 = KehadiranTpp::whereDate('tanggal', '2026-10-01')->first();
        $this->assertSame('07:30', $h1->jam_masuk_jadwal->format('H:i'));
        $this->assertSame('07:28', $h1->check_in->format('H:i'));

        // terlambat 15 menit terdeteksi pada hari kedua
        $h2 = KehadiranTpp::whereDate('tanggal', '2026-10-02')->first();
        $this->assertSame('H', $h2->kode);
        $this->assertSame(15, $h2->terlambat_menit);
        $this->assertSame(15, $h2->menit_potongan);

        // kode D (Dinas/Diklat) dikenali & tidak dihitung menit potongan
        $h3 = KehadiranTpp::whereDate('tanggal', '2026-10-05')->first();
        $this->assertSame('D', $h3->kode);
        $this->assertNull($h3->check_in);
        $this->assertSame(0, $h3->menit_potongan);

        // rekap bulanan tampil di halaman (menu Rekap Kehadiran)
        $this->actingAs($admin)->get('/kehadiran?bulan=10&tahun=2026')
            ->assertOk()
            ->assertSee('Contoh Pegawai')
            ->assertSee('Pegawai Dua');

        // import ulang idempoten: tidak menduplikasi data
        $this->post('/kehadiran/import', [
            'berkas' => new \Illuminate\Http\UploadedFile($path, 'REKAPITULASI-KEHADIRAN-TPP.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
        $this->assertSame(4, KehadiranTpp::count());

        unlink($path);
    }

    public function test_pegawai_tidak_bisa_import_kehadiran(): void
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'TEST'], ['nama' => 'Unit Testing']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unit]);

        $path = $this->berkasRekap();
        $this->actingAs($pegawai)->post('/kehadiran/import', [
            'berkas' => new \Illuminate\Http\UploadedFile($path, 'rekap.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertForbidden();

        unlink($path);
    }

    public function test_kalkulasi_tunjangan_dan_uang_makan(): void
    {
        $admin = $this->admin();

        // kehadiran: 3 hari hadir (1 terlambat 45 menit) + 1 hari alpa
        $baris = [
            ['nip' => '111111111111111111', 'nama' => 'Pegawai Uji', 'tanggal' => '2026-10-01', 'unit_kerja' => 'Setjen', 'jam_masuk_jadwal' => '07:30', 'jam_pulang_jadwal' => '16:00', 'check_in' => '07:30', 'check_out' => '16:00', 'kode' => 'H', 'keterangan' => null],
            ['nip' => '111111111111111111', 'nama' => 'Pegawai Uji', 'tanggal' => '2026-10-02', 'unit_kerja' => 'Setjen', 'jam_masuk_jadwal' => '07:30', 'jam_pulang_jadwal' => '16:00', 'check_in' => '08:15', 'check_out' => '16:00', 'kode' => 'H', 'keterangan' => null],
            ['nip' => '111111111111111111', 'nama' => 'Pegawai Uji', 'tanggal' => '2026-10-05', 'unit_kerja' => 'Setjen', 'jam_masuk_jadwal' => '07:30', 'jam_pulang_jadwal' => '16:00', 'check_in' => null, 'check_out' => null, 'kode' => 'A', 'keterangan' => null],
        ];
        foreach ($baris as $b) {
            $atr = $b + ['bulan' => 10, 'tahun' => 2026, 'unit_kerja_id' => KehadiranService::unitId($b['unit_kerja'])];
            KehadiranService::derivasi($atr);
            KehadiranTpp::create($atr);
        }

        $this->actingAs($admin)->post('/tunjangan/generate', ['bulan' => 10, 'tahun' => 2026])
            ->assertSessionHas('sukses');

        $p = PerhitunganTpp::where('nip', '111111111111111111')->first();
        $this->assertNotNull($p);
        $this->assertSame(3, $p->hari_kerja);
        $this->assertSame(2, $p->hadir);
        $this->assertSame(1, $p->alpa);
        $this->assertSame(45, $p->total_menit_potongan);

        // Brutto 4.000.000: potongan hari-2 (45′ ≤ 60′ → 1% = 40.000) + alpa (5% = 200.000) = 240.000
        $this->assertEquals(240000, $p->potongan_tunkin);
        // Uang makan: 2 hari hadir (H saja, default H,D — tidak ada D) × 35.000
        $this->assertSame(2, $p->hari_uang_makan);
        $this->assertEquals(70000, $p->uang_makan_bruto);
        $this->assertEquals(4000000 - 240000 + 70000, $p->total_diterima);

        // menu tunjangan tampil untuk admin
        $this->actingAs($admin)->get('/tunjangan?bulan=10&tahun=2026')
            ->assertOk()->assertSee('Pegawai Uji');

        // Update 12 Des 2026: menu tunjangan juga tampil pada akun pegawai
        // (kalkulasi atas nama pegawai tersebut sendiri)
        $unit = UnitKerja::firstOrCreate(['kode' => 'TEST2'], ['nama' => 'Unit Testing 2']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unit]);
        $this->actingAs($pegawai)->get('/tunjangan')->assertOk();

        // pegawai tidak berhak menghitung ulang / mengubah kalkulasi
        $this->actingAs($pegawai)->post('/tunjangan/generate')->assertForbidden();
    }

    public function test_buku_saku_kategori_dan_catatan(): void
    {
        $admin = $this->admin();
        $kat = BukuSakuKategori::create(['kode' => 'SOP', 'nama' => 'SOP & Petunjuk Teknis', 'warna' => 'navy', 'is_aktif' => true]);

        // pegawai mencatat buku saku
        $unit = UnitKerja::firstOrCreate(['kode' => 'TEST'], ['nama' => 'Unit Testing']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unit]);
        $this->actingAs($pegawai)->post('/buku-saku', [
            'judul' => 'Alur pelaporan bulanan',
            'kategori_id' => $kat->id,
            'tanggal' => '2026-11-21',
            'isi' => 'Laporan diajukan paling lambat tanggal 25 setiap bulan.',
        ])->assertRedirect();

        $entri = BukuSakuEntri::first();
        $this->assertSame($pegawai->id, $entri->user_id);

        // muncul di daftar & bisa dibuka
        $this->actingAs($pegawai)->get('/buku-saku')->assertOk()->assertSee('Alur pelaporan bulanan');
        $this->actingAs($pegawai)->get("/buku-saku/{$entri->id}")->assertOk()->assertSee('tanggal 25');

        // pegawai lain tidak bisa melihat/mengubah catatan milik orang lain
        $lain = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unit]);
        $this->actingAs($lain)->get("/buku-saku/{$entri->id}")->assertForbidden();
        $this->actingAs($lain)->put("/buku-saku/{$entri->id}", [
            'judul' => 'Serakah', 'kategori_id' => $kat->id, 'tanggal' => '2026-11-21', 'isi' => 'x',
        ])->assertForbidden();

        // hanya superadmin yang mengelola kategori penerapan
        $this->actingAs($pegawai)->post('/buku-saku/kategori', ['nama' => 'Kategori Baru'])->assertForbidden();
        // Update 12 Des 2026: warna jenis buku saku = Merah/Kuning/Hijau/Biru/Hitam
        $this->actingAs($admin)->post('/buku-saku/kategori', ['nama' => 'Kategori Baru', 'warna' => 'kuning'])
            ->assertSessionHas('sukses');
        $this->assertTrue(BukuSakuKategori::where('nama', 'Kategori Baru')->exists());
        $this->actingAs($admin)->post('/buku-saku/kategori', ['nama' => 'Warna Dilarang', 'warna' => 'amber'])
            ->assertSessionHasErrors('warna');
    }

    public function test_pengaturan_tpp_hanya_superadmin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/pengaturan/tpp', [
            'tunkin_bruto' => 4500000,
            'uang_makan' => 40000,
            'um_kode' => 'H,D',
            'alpa_persen' => 5,
            'tier' => '[{"maks":"30","persen":0.5},{"maks":"","persen":2}]',
        ])->assertSessionHas('sukses');

        $this->assertSame(4500000.0, KehadiranService::tunkinBruto());
        $this->assertSame(40000.0, KehadiranService::uangMakanPerHari());
        $this->assertEquals(0.5, KehadiranService::persenPotongan(20));
        $this->assertEquals(2.0, KehadiranService::persenPotongan(999));

        $unit = UnitKerja::firstOrCreate(['kode' => 'TEST'], ['nama' => 'Unit Testing']);
        $pegawai = User::factory()->create(['role' => 'pegawai', 'unit_kerja_id' => $unit]);
        $this->actingAs($pegawai)->post('/pengaturan/tpp', [
            'tunkin_bruto' => 1, 'uang_makan' => 1, 'um_kode' => 'H', 'alpa_persen' => 1, 'tier' => '[{"maks":"30","persen":0.5}]',
        ])->assertForbidden();
    }
}
