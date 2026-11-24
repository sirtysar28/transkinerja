<?php

namespace Tests\Feature;

use App\Models\LogKegiatan;
use App\Models\OutputRef;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Grafik batang "Kinerja per Unit" pada dashboard Superadmin/Pimpinan:
 * dipaginasi 8 unit per halaman supaya tidak memanjang ke bawah saat
 * jumlah unit kerja banyak.
 */
class DashboardPerUnitPaginasiTest extends TestCase
{
    use RefreshDatabase;

    private function buatOutput(): int
    {
        return OutputRef::firstOrCreate(['kode' => 'OUT-1'], ['nama' => 'Output Testing'])->id;
    }

    public function test_grafik_per_unit_dipaginasi_delapan_per_halaman(): void
    {
        $output = $this->buatOutput();
        $bulan = now()->month;
        $tahun = now()->year;

        // 12 unit aktif, masing-masing 1 pegawai dengan kegiatan ≥ 1
        // (nama unit pendek ≤16 kar. — label grafik dipotong Str::limit 16)
        foreach (range(1, 12) as $i) {
            $unit = UnitKerja::create(['kode' => "U{$i}", 'nama' => "Unit-{$i}"]);
            $pegawai = User::factory()->create([
                'unit_kerja_id' => $unit->id,
                'role' => 'pegawai',
            ]);
            foreach (range(1, $i) as $j) {
                LogKegiatan::create([
                    'user_id' => $pegawai->id,
                    'tanggal' => now()->create($tahun, $bulan, min($j, 28)),
                    'nama_kegiatan' => "Kegiatan {$j}",
                    'output_id' => $output,
                    'pengguna' => 'Internal',
                ]);
            }
        }

        $superadmin = User::factory()->create(['role' => 'superadmin']);

        // Halaman 1: 8 unit teratas (paling banyak kegiatan) + navigasi halaman
        $respon = $this->actingAs($superadmin)->get('/dashboard');
        $respon->assertOk()
            ->assertSee('Kinerja per Unit')
            ->assertSee('"Unit-12"', false)   // label grafik halaman 1 (JSON chart)
            ->assertSee('"Unit-5"', false)    // urutan ke-8 (top 8)
            ->assertDontSee('"Unit-4"', false) // unit-4 aduh — ada di halaman 2
            ->assertSee('Menampilkan')           // info paginasi
            ->assertSee('dari');                 // "dari 12 item"

        // Halaman 2: 4 unit tersisa, query bulan/tahun tetap terjaga
        $this->actingAs($superadmin)
            ->get("/dashboard?page=2&bulan={$bulan}&tahun={$tahun}")
            ->assertOk()
            ->assertSee('"Unit-4"', false)
            ->assertSee('"Unit-1"', false)
            ->assertDontSee('"Unit-12"', false);
    }

    public function test_hanya_satu_halaman_tanpa_navigasi(): void
    {
        $unit = UnitKerja::create(['kode' => 'U1', 'nama' => 'Unit-Tunggal']);
        $pegawai = User::factory()->create(['unit_kerja_id' => $unit->id, 'role' => 'pegawai']);
        LogKegiatan::create([
            'user_id' => $pegawai->id,
            'tanggal' => today(),
            'nama_kegiatan' => 'Kegiatan tunggal',
            'output_id' => $this->buatOutput(),
            'pengguna' => 'Internal',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'superadmin']))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Unit-Tunggal')
            ->assertDontSee('Menampilkan');
    }
}
