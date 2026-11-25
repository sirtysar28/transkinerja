<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Update 23 Nov 2026 — temuan: teks "Lupa password?" di halaman login bukan link.
 * Kini menjadi alur pemulihan: identitas → kode OTP ke email terdaftar → password baru.
 */
class LupaPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_lupa_password_ada_di_halaman_login(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Lupa password?')
            ->assertSee(route('password.lupa'));
    }

    public function test_alur_lupa_password_lengkap(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'username' => 'budi',
            'email' => 'budi@transmigrasi.go.id',
            'password' => 'password-lama',
        ]);

        // 1) Halaman form identitas.
        $this->get('/lupa-password')->assertOk()->assertSee('Pulihkan akun Anda');

        // 2) Kirim kode ke email terdaftar.
        $this->post('/lupa-password', ['login' => 'budi'])
            ->assertRedirect('/reset-password');
        Mail::assertSent(\App\Mail\ResetPasswordOtp::class, 1);

        // 3) Halaman kode + password baru.
        $this->get('/reset-password')->assertOk()->assertSee('Cek email Anda');

        // Kode diambil dari hash yang tersimpan — ambil kode asli lewat mail.
        // (OtpService menyimpan hash; pada uji kita tangkap kodePlain via mailable.)
        $mail = collect(Mail::sent(\App\Mail\ResetPasswordOtp::class))->first();
        $kode = $mail->kodeTampil();

        // 4) Simpan password baru.
        $this->post('/reset-password', [
            'kode' => $kode,
            'password' => 'password-baru-2026',
            'password_confirmation' => 'password-baru-2026',
        ])->assertRedirect('/login');

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('password-baru-2026', $user->fresh()->password),
            'Password baru belum tersimpan.'
        );
    }

    public function test_kode_salah_ditolak(): void
    {
        Mail::fake();
        $user = User::factory()->create(['username' => 'sari', 'email' => 'sari@transmigrasi.go.id']);

        $this->post('/lupa-password', ['login' => 'sari'])->assertRedirect('/reset-password');

        $this->post('/reset-password', [
            'kode' => '000000',
            'password' => 'password-baru-2026',
            'password_confirmation' => 'password-baru-2026',
        ])->assertSessionHasErrors('kode');

        $this->assertTrue(
            \Illuminate\Support\Facades\Hash::check('password', $user->fresh()->password)
        );
    }

    public function test_identitas_tak_dikenal_ditolak(): void
    {
        $this->post('/lupa-password', ['login' => 'hantu'])
            ->assertSessionHasErrors('login');
    }

    public function test_akun_tanpa_email_diberi_pesanan_jelas(): void
    {
        Mail::fake();
        User::factory()->create(['username' => 'tanpaemail', 'email' => null]);

        $this->post('/lupa-password', ['login' => 'tanpaemail'])
            ->assertSessionHasErrors('login');
    }
}
