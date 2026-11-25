<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DigitransService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

/**
 * Fitur Lupa Password (Update 23 Nov 2026).
 *
 * Alur: masukkan username/NIP/email → kode OTP dikirim ke email terdaftar →
 * masukkan kode + password baru → akun pulih. Kode memakai modul OTP yang sama
 * dengan verifikasi dua langkah (sekali pakai, berkedaluwarsa, dibatasi percobaan).
 */
class PasswordController extends Controller
{
    // ---------- Langkah 1: form identitas ----------

    public function showLupa()
    {
        return view('auth.lupa-password', ['tahap' => 'identitas']);
    }

    public function kirimOtp(Request $request)
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
        ], [
            'login.required' => 'Username, NIP, atau email wajib diisi.',
        ]);

        // Batasi permintaan per kombinasi identitas + IP (anti spam email).
        $identifier = str_replace(' ', '', trim($credentials['login']));
        $key = 'reset-kirim|'.strtolower($identifier).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $detik = RateLimiter::availableIn($key);

            return back()->withInput($request->only('login'))
                ->withErrors(['login' => "Terlalu banyak permintaan reset. Coba lagi dalam {$detik} detik."]);
        }
        RateLimiter::hit($key, 120);

        $user = $this->cariUser($identifier);

        // Pesan digabung agar tidak membocorkan keberadaan akun satu per satu.
        if (! $user || ! $user->is_aktif) {
            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'Akun tidak ditemukan atau tidak aktif. Periksa kembali username/NIP Anda, atau hubungi administrator.']);
        }

        if (! $user->email) {
            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'Akun Anda belum memiliki email terdaftar sehingga kode tidak dapat dikirim. Hubungi administrator (menu Manajemen User / Pegawai) untuk melengkapi email.']);
        }

        if ($this->dikelolaDigitrans($user)) {
            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'Password akun ini dikelola terpusat di DigiTrans (Biro OSDMRB). Silakan ubah password melalui aplikasi DigiTrans, atau hubungi administrator.']);
        }

        $otp = OtpService::kirim($user, 'reset');
        if (! $otp) {
            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'Gagal mengirim kode ke email Anda. Hubungi administrator untuk memeriksa konfigurasi SMTP (Pengaturan → SMTP & Email).']);
        }

        $request->session()->put([
            'reset_user_id' => $user->id,
            'reset_kedaluwarsa' => $otp->kedaluwarsa_at->timestamp,
        ]);
        AuditService::catat('reset-minta', 'Autentikasi', "User {$user->username} meminta reset password — kode OTP dikirim ke email.");

        return redirect()->route('password.reset')->with('sukses', 'Kode verifikasi telah dikirim ke email terdaftar akun Anda.');
    }

    // ---------- Langkah 2: form kode OTP + password baru ----------

    private function resetUser(Request $request): ?User
    {
        $user = User::find($request->session()->get('reset_user_id'));

        if (! $user || ! $user->is_aktif) {
            $request->session()->forget(['reset_user_id', 'reset_kedaluwarsa']);

            return null;
        }

        return $user;
    }

    public function showReset(Request $request)
    {
        $user = $this->resetUser($request);
        if (! $user) {
            return redirect()->route('password.lupa')->withErrors(['login' => 'Sesi pemulihan tidak ditemukan — silakan mulai kembali.']);
        }

        return view('auth.lupa-password', [
            'tahap' => 'kode',
            'user' => $user,
            'email' => OtpService::sembunyikanEmail($user->email),
            'kedaluwarsa' => $request->session()->get('reset_kedaluwarsa'),
            'panjang' => OtpService::panjang(),
        ]);
    }

    public function reset(Request $request)
    {
        $user = $this->resetUser($request);
        if (! $user) {
            return redirect()->route('password.lupa')->withErrors(['login' => 'Sesi pemulihan tidak ditemukan — silakan mulai kembali.']);
        }

        $credentials = $request->validate([
            'kode' => ['required', 'string', 'digits_between:4,8'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [
            'kode.required' => 'Kode verifikasi wajib diisi.',
            'kode.digits_between' => 'Kode verifikasi harus 4–8 digit angka.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
            'password.min' => 'Password baru minimal 8 karakter.',
        ]);

        // Batasi percobaan memasukkan kode (anti brute force).
        $key = 'reset-coba|'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $detik = RateLimiter::availableIn($key);

            return back()->withErrors(['kode' => "Terlalu banyak percobaan. Coba lagi dalam {$detik} detik."]);
        }
        RateLimiter::hit($key, 300);

        [$sukses, $pesan] = OtpService::verifikasi($user, $credentials['kode']);
        if (! $sukses) {
            return back()->withErrors(['kode' => $pesan]);
        }

        $user->update(['password' => $credentials['password']]);
        RateLimiter::clear($key);
        $request->session()->forget(['reset_user_id', 'reset_kedaluwarsa']);
        AuditService::catat('reset-sukses', 'Autentikasi', "User {$user->username} berhasil mengubah password melalui fitur Lupa Password.");

        return redirect()->route('login')->with('sukses', 'Password berhasil diubah. Silakan masuk dengan password baru Anda.');
    }

    /** Kirim ulang kode reset — dibatasi 1x per menit per user+IP. */
    public function kirimUlang(Request $request)
    {
        $user = $this->resetUser($request);
        if (! $user) {
            return redirect()->route('password.lupa');
        }

        $key = 'reset-kirim|'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            $detik = RateLimiter::availableIn($key);

            return back()->withErrors(['kode' => "Mohon tunggu {$detik} detik sebelum meminta kode baru."]);
        }
        RateLimiter::hit($key, 60);

        $otp = OtpService::kirim($user, 'reset');
        if (! $otp) {
            return back()->withErrors(['kode' => 'Gagal mengirim ulang kode. Hubungi administrator.']);
        }

        $request->session()->put('reset_kedaluwarsa', $otp->kedaluwarsa_at->timestamp);

        return back()->with('sukses', 'Kode verifikasi baru telah dikirim ke '.$user->email.'.');
    }

    /** Batalkan proses reset dan kembali ke halaman login. */
    public function batalkan(Request $request)
    {
        $request->session()->forget(['reset_user_id', 'reset_kedaluwarsa']);

        return redirect()->route('login');
    }

    // ---------- Helper ----------

    private function cariUser(string $identifier): ?User
    {
        return User::where('username', $identifier)
            ->orWhere('nip', $identifier)
            ->orWhereRaw("REPLACE(nip, ' ', '') = ?", [$identifier])
            ->orWhere('email', $identifier)
            ->first();
    }

    /** Akun tertaut DigiTrans: password-nya dikunci terpusat, tidak boleh direset lokal. */
    private function dikelolaDigitrans(User $user): bool
    {
        return DigitransService::aktif()
            && config('digitrans.login_dari_digitrans')
            && $user->digitrans_id !== null;
    }
}
