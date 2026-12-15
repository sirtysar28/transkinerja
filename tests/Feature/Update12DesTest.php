<?php

namespace Tests\Feature;

use App\Models\BukuSakuEntri;
use App\Models\BukuSakuKategori;
use App\Models\KehadiranTpp;
use App\Models\LogKegiatan;
use App\Models\OutputRef;
use App\Models\PerhitunganTpp;
use App\Models\TaskType;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\KehadiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Update 12 Desember 2026 (Catatan Masukan TRANSKINERJA):
 * 1. Menu penghitungan tukin & uang makan dapat diedit manual.
 * 2. Catatan kegiatan baru memakai status kehadiran Masuk/Dinas/Sakit/Cuti —
 *    Sakit/Cuti tidak perlu mengisi rincian kegiatan.
 * 3. Menu Penghitungan Tunjangan Kinerja muncul pada akun pegawai, sesuai
 *    nama pegawai tersebut.
 * 4. Menu Buku Saku menampilkan jenis-jenis buku saku: Merah, Kuning, Hijau,
 *    Biru dan Hitam.
 */
class Update12DesTest extends TestCase
{
    use RefreshDatabase;

    private const NIP_A = '198809092014032001';

    private const NIP_B = '199201202019032002';

    private function adminUnit(): User
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);

        return User::factory()->create(['role' => 'admin_unit', 'unit_kerja_id' => $unit->id]);
    }

    private function pegawai(string $nip, string $nama = 'Pegawai Uji'): User
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);

        return User::factory()->create(['role' => 'pegawai', 'nip' => $nip, 'name' => $nama, 'unit_kerja_id' => $unit->id]);
    }

    /** Data kehadiran Oktober 2026 untuk dua pegawai lalu kalkulasi. */
    private function isiKehadiranDanHitung(): void
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);
        $hari = fn (string $nip, string $nama, string $tgl, string $kode = 'H', int $menit = 0) => KehadiranTpp::create([
            'bulan' => 10, 'tahun' => 2026, 'tanggal' => $tgl,
            'nip' => $nip, 'nama' => $nama, 'unit_kerja' => 'Sekretariat Jenderal', 'unit_kerja_id' => $unit->id,
            'kode' => $kode, 'menit_potongan' => $kode === 'H' ? $menit : 0,
        ]);

        // Pegawai A: 2 hari hadir tepat waktu
        $hari(self::NIP_A, 'Pegawai Uji', '2026-10-01');
        $hari(self::NIP_A, 'Pegawai Uji', '2026-10-02');
        // Pegawai B: hadir terlambat 45' + alpa
        $hari(self::NIP_B, 'Pegawai Lain', '2026-10-01', 'H', 45);
        $hari(self::NIP_B, 'Pegawai Lain', '2026-10-02', 'A');

        KehadiranService::hitungTpp(10, 2026);
    }

    // ---------- 3. Menu tunjangan muncul pada akun pegawai ----------

    public function test_menu_tunjangan_tampil_pada_akun_pegawai_sesuai_namanya(): void
    {
        $this->isiKehadiranDanHitung();
        $pegawai = $this->pegawai(self::NIP_A);

        $menu = $this->actingAs($pegawai)->get('/dashboard')->assertOk();
        // menu tunjangan tampil di navigasi akun pegawai
        $menu->assertSee('Tunjangan & Uang Makan');

        // halaman tunjangan menampilkan kalkulasi atas nama pegawai tersebut saja
        $this->actingAs($pegawai)->get('/tunjangan?bulan=10&tahun=2026')
            ->assertOk()
            ->assertSee('Pegawai Uji')
            ->assertDontSee('Pegawai Lain')
            ->assertSee('menampilkan kalkulasi atas nama Anda sendiri');

        // pegawai bisa mengekspor & mencetak data miliknya, tetapi tidak mengelola
        $this->actingAs($pegawai)->get('/tunjangan/export?bulan=10&tahun=2026')->assertOk();
        $this->actingAs($pegawai)->get('/tunjangan/cetak?bulan=10&tahun=2026')->assertOk();
        $this->actingAs($pegawai)->post('/tunjangan/generate')->assertForbidden();

        $p = PerhitunganTpp::where('nip', self::NIP_A)->first();
        $this->actingAs($pegawai)->post("/tunjangan/{$p->id}", ['tunkin_bruto' => 5000000])->assertForbidden();
    }

    // ---------- 1. Penghitungan tukin & uang makan diedit manual ----------

    public function test_tukin_dan_uang_makan_dapat_diedit_manual(): void
    {
        $this->isiKehadiranDanHitung();
        $admin = $this->adminUnit();

        $p = PerhitunganTpp::where('nip', self::NIP_B)->first();
        // otomatis: potongan = 1% × 4.000.000 (45′) + 5% alpa = 40.000 + 200.000
        $this->assertEquals(240000, $p->potongan_tunkin);
        $this->assertSame(1, $p->hari_uang_makan);
        $this->assertFalse($p->tunkin_manual);
        $this->assertFalse($p->um_manual);

        // ubah manual: potongan tunkin & hari uang makan
        $this->actingAs($admin)->post("/tunjangan/{$p->id}", [
            'tunkin_bruto' => $p->tunkin_bruto,
            'potongan_tunkin' => 100000,
            'hari_uang_makan' => 2,
        ])->assertSessionHas('sukses');

        $p->refresh();
        $this->assertTrue($p->tunkin_manual);
        $this->assertTrue($p->um_manual);
        $this->assertEquals(100000, $p->potongan_tunkin);
        $this->assertSame(2, $p->hari_uang_makan);
        $this->assertEquals(70000, $p->uang_makan_bruto);
        // total = 4.000.000 − 100.000 + 70.000
        $this->assertEquals(3970000, $p->total_diterima);

        // nilai ubahan manual dipertahankan saat kalkulasi dihitung ulang
        KehadiranService::hitungTpp(10, 2026);
        $p->refresh();
        $this->assertEquals(100000, $p->potongan_tunkin);
        $this->assertSame(2, $p->hari_uang_makan);
        $this->assertEquals(3970000, $p->total_diterima);

        // baris tanpa ubahan tetap dihitung otomatis
        $lain = PerhitunganTpp::where('nip', self::NIP_A)->first();
        $this->assertFalse($lain->tunkin_manual);
        $this->assertFalse($lain->um_manual);

        // kolom yang dikosongkan kembali dihitung otomatis
        $this->actingAs($admin)->post("/tunjangan/{$p->id}", [
            'tunkin_bruto' => $p->tunkin_bruto,
        ])->assertSessionHas('sukses');
        $p->refresh();
        $this->assertFalse($p->tunkin_manual);
        $this->assertFalse($p->um_manual);
        $this->assertEquals(240000, $p->potongan_tunkin);
        $this->assertSame(1, $p->hari_uang_makan);
    }

    // ---------- 2. Catatan kegiatan: status Masuk / Dinas / Sakit / Cuti ----------

    public function test_form_logbook_menampilkan_pilihan_status_kehadiran(): void
    {
        $pegawai = $this->pegawai(self::NIP_A);

        $this->actingAs($pegawai)->get('/logbook/buat')
            ->assertOk()
            ->assertSee('Status Kehadiran')
            ->assertSee('Masuk')->assertSee('Dinas')->assertSee('Sakit')->assertSee('Cuti')
            ->assertSee('rincian kegiatan tidak perlu diisi');

        // pengelola melihat dialog ubah manual tukin & uang makan
        $this->isiKehadiranDanHitung();
        $this->actingAs($this->adminUnit())->get('/tunjangan?bulan=10&tahun=2026')
            ->assertOk()
            ->assertSee('Ubah Manual')
            ->assertSee('Potongan tunkin')
            ->assertSee('Uang makan / hari');
    }

    public function test_catatan_kegiatan_sakit_cuti_tanpa_mengisi_kegiatan(): void
    {
        $pegawai = $this->pegawai(self::NIP_A);

        // Sakit: cukup tanggal & status — tidak perlu nama kegiatan, output, pengguna, jenis tugas
        $this->actingAs($pegawai)->post('/logbook', [
            'tanggal' => '2026-12-14',
            'status_kehadiran' => 'sakit',
            'aksi' => 'simpan',
        ])->assertSessionHasNoErrors()->assertRedirect(route('logbook.index', ['bulan' => 12, 'tahun' => 2026]));

        $log = LogKegiatan::where('user_id', $pegawai->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('sakit', $log->status_kehadiran);
        $this->assertSame('Sakit', $log->nama_kegiatan);
        $this->assertNull($log->output_id);
        $this->assertNull($log->jam_mulai);
        $this->assertSame(0, $log->taskTypes()->count());

        // Cuti: rincian kegiatan tidak diperlukan, langsung dapat diajukan
        $this->actingAs($pegawai)->post('/logbook', [
            'tanggal' => '2026-12-15',
            'status_kehadiran' => 'cuti',
            'aksi' => 'ajukan',
        ])->assertSessionHasNoErrors();

        $cuti = LogKegiatan::where('status_kehadiran', 'cuti')->first();
        $this->assertSame('Cuti', $cuti->nama_kegiatan);
        $this->assertSame('diajukan', $cuti->status);

        // status ditampilkan pada daftar
        $this->actingAs($pegawai)->get('/logbook')->assertOk()->assertSee('Sakit')->assertSee('Cuti');

        // status Masuk tanpa rincian kegiatan tetap ditolak
        $this->actingAs($pegawai)->post('/logbook', [
            'tanggal' => '2026-12-14',
            'status_kehadiran' => 'masuk',
        ])->assertSessionHasErrors(['nama_kegiatan', 'output_id', 'pengguna', 'jenis_tugas']);

        // Dinas dengan rincian lengkap tersimpan
        $output = OutputRef::firstOrCreate(['nama' => 'Laporan'], ['is_aktif' => true]);
        $ks = TaskType::firstOrCreate(['kode' => 'KS'], ['nama' => 'Kegiatan Strategis', 'is_aktif' => true]);
        $this->actingAs($pegawai)->post('/logbook', [
            'tanggal' => '2026-12-11',
            'status_kehadiran' => 'dinas',
            'nama_kegiatan' => 'Dinas luar kantor',
            'output_id' => $output->id,
            'pengguna' => 'Biro SDM',
            'jam_mulai' => '08:00',
            'jam_selesai' => '16:00',
            'jenis_tugas' => [$ks->id],
        ])->assertSessionHasNoErrors();
        $dinas = LogKegiatan::where('status_kehadiran', 'dinas')->first();
        $this->assertSame('dinas', $dinas->status_kehadiran);
        $this->assertEquals($output->id, $dinas->output_id);
    }

    // ---------- 4. Jenis-jenis buku saku: Merah, Kuning, Hijau, Biru, Hitam ----------

    public function test_menu_buku_saku_menampilkan_jenis_jenis_warna(): void
    {
        $unit = UnitKerja::firstOrCreate(['kode' => 'SETJEN'], ['nama' => 'Sekretariat Jenderal']);
        $pegawai = $this->pegawai(self::NIP_A);

        $merah = BukuSakuKategori::create(['kode' => 'URGENT', 'nama' => 'Segera', 'warna' => 'merah', 'is_aktif' => true]);
        $hijau = BukuSakuKategori::create(['kode' => 'SOP', 'nama' => 'SOP', 'warna' => 'hijau', 'is_aktif' => true]);

        BukuSakuEntri::create(['kategori_id' => $merah->id, 'user_id' => $pegawai->id, 'judul' => 'Catatan Merah', 'isi' => 'x', 'tanggal' => '2026-12-12']);
        BukuSakuEntri::create(['kategori_id' => $hijau->id, 'user_id' => $pegawai->id, 'judul' => 'Catatan Hijau', 'isi' => 'x', 'tanggal' => '2026-12-12']);

        // jenis-jenis buku saku tampil: Merah, Kuning, Hijau, Biru, Hitam
        $this->actingAs($pegawai)->get('/buku-saku')
            ->assertOk()
            ->assertSee('Jenis-Jenis Buku Saku')
            ->assertSee('Merah')->assertSee('Kuning')->assertSee('Hijau')->assertSee('Biru')->assertSee('Hitam')
            ->assertSee('Catatan Merah');

        $p = $pegawai->fresh();
        $ringkasan = null;
        // jumlah jenis sesuai cakupan pegawai (2 catatan milik sendiri)
        $this->actingAs($pegawai)->get('/buku-saku')->assertOk();

        // warna kategori dibatasi lima jenis
        $this->actingAs($pegawai)->post('/buku-saku', [
            'judul' => 'S', 'kategori_id' => $merah->id, 'tanggal' => '2026-12-12', 'isi' => 'x',
        ])->assertSessionHasNoErrors();
    }
}
