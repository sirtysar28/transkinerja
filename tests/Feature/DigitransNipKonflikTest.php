<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DigitransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Reproduksi kasus produksi: login via DigiTrans → provision memperbarui akun
 * tertaut, tetapi baris lokal LAMA (belum tertaut) masih memegang NIP sama →
 * tadinya UniqueConstraintViolationException (users_nip_unique) / HTTP 500.
 */
class DigitransNipKonflikTest extends TestCase
{
    use RefreshDatabase;

    /** Panggil helper privat tetapkanNip() untuk simulasi penetapan NIP. */
    private function tetapkanNip(User $user, ?string $nip): void
    {
        $m = new ReflectionMethod(DigitransService::class, 'tetapkanNip');
        $m->setAccessible(true);
        $m->invoke(null, $user, $nip);
    }

    public function test_nip_diserahkan_dari_baris_lama_belum_tertaut(): void
    {
        $lama = User::create([
            'name' => 'Adityo Wisnu S (akun lama manual)',
            'nip' => '198409192009011003',
            'username' => 'adityo.lama',
            'password' => Hash::make('rahasia-lama'),
            'role' => 'pegawai',
        ]);

        $tertaut = User::create([
            'name' => 'Adityo Wisnu S',
            'nip' => null,
            'username' => '198409192009011003-2',
            'password' => Hash::make('rahasia-lama'),
            'role' => 'pegawai',
        ]);
        $tertaut->digitrans_id = 55;
        $tertaut->save();

        $this->tetapkanNip($tertaut, '198409192009011003');
        $tertaut->save();

        $this->assertSame('198409192009011003', $tertaut->fresh()->nip);
        // Akun lama tetap ada (riwayat utuh), hanya NIP-nya dilepas
        $this->assertNull($lama->fresh()->nip);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_nip_tidak_diubah_bila_dipakai_akun_digitrans_lain(): void
    {
        $pemilikLain = User::create([
            'name' => 'Pemilik NIP lain di DigiTrans',
            'nip' => '198409192009011003',
            'username' => 'pemilik-lain',
            'password' => Hash::make('x'),
            'role' => 'pegawai',
        ]);
        $pemilikLain->digitrans_id = 77;
        $pemilikLain->save();

        $tertaut = User::create([
            'name' => 'Akun tertaut lain',
            'nip' => '111111111111111111',
            'username' => 'tertaut-lain',
            'password' => Hash::make('x'),
            'role' => 'pegawai',
        ]);
        $tertaut->digitrans_id = 55;
        $tertaut->save();

        $this->tetapkanNip($tertaut, '198409192009011003');

        $this->assertSame('111111111111111111', $tertaut->nip); // tidak ditimpa
        $this->assertSame('198409192009011003', $pemilikLain->fresh()->nip);
    }

    public function test_provision_penuh_tidak_lagi_500_saat_nip_bentrok(): void
    {
        // Baris lokal lama belum tertaut memegang NIP milik akun DigiTrans
        User::create([
            'name' => 'Adityo Wisnu S, S.H., M.M',
            'nip' => '198409192009011003',
            'username' => '198409192009011003-1',
            'password' => Hash::make('password-lama'),
            'role' => 'pegawai',
        ]);

        // Akun tertaut (hasil sync sebelumnya) dengan NIP kosong — persis
        // kondisi yang memicu "Duplicate entry ... users_nip_unique" di prod
        $shell = User::create([
            'name' => 'Adityo (shell)',
            'nip' => null,
            'username' => 'shell-adityo',
            'password' => Hash::make('password-lama'),
            'role' => 'pegawai',
        ]);
        $shell->digitrans_id = 123;
        $shell->save();

        $hash = Hash::make('password-digitrans');
        $akun = (object) [
            '__id' => '123',
            '__nip' => '198409192009011003',
            '__nama' => 'Adityo Wisnu S, S.H., M.M',
            '__email' => 'adityo@setjen.go.id',
            '__password' => $hash,
        ];

        $user = DigitransService::provision($akun, $hash);

        $this->assertNotNull($user);
        $this->assertSame(123, (int) $user->digitrans_id);
        $this->assertSame('198409192009011003', $user->nip);
        $this->assertSame($hash, $user->password); // password ikut DigiTrans
        $this->assertSame(2, User::count()); // tidak ada baris ganda
    }
}
