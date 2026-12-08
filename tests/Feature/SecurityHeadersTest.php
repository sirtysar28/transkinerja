<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Pembaruan 8 Desember 2026 — perbaikan temuan pentest 6–7 Des 2026
 * (Tambak7 scan-1796526924174 & Laporan Scan Trijaya SCN-000007):
 * semua respons wajib mengirim 6 security header.
 */
class SecurityHeadersTest extends TestCase
{
    public function test_halaman_login_mengirim_enam_security_header(): void
    {
        $response = $this->get('/login');

        $response->assertOk();

        // Temuan #2 Tambak7 [High] + Trijaya: CSP ada dan ketat (default-src 'self').
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline'", $csp);

        // Temuan #3 Tambak7 [Medium] + Trijaya: anti-clickjacking.
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));

        // Temuan #1 Tambak7 [Medium] + Trijaya: HSTS.
        $this->assertSame(
            'max-age=31536000; includeSubDomains',
            $response->headers->get('Strict-Transport-Security')
        );

        // Temuan #5 Tambak7 [Low] + Trijaya: MIME sniffing.
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        // Temuan #6 Tambak7 [Low] + Trijaya: referrer leakage.
        $this->assertSame(
            'strict-origin-when-cross-origin',
            $response->headers->get('Referrer-Policy')
        );

        // Temuan Trijaya: Permissions-Policy.
        $this->assertSame(
            'camera=(), microphone=(), geolocation=()',
            $response->headers->get('Permissions-Policy')
        );
    }

    public function test_security_txt_tersedia(): void
    {
        // Temuan #9 Tambak7 [Low]: /.well-known/security.txt.
        // Catatan: berkas statis dilayani web server langsung (tidak lewat
        // router Laravel), maka diverifikasi sebagai berkas fisik public/.
        $path = public_path('.well-known/security.txt');
        $this->assertFileExists($path);
        $this->assertStringContainsString('Contact: mailto:', file_get_contents($path));
    }

    public function test_robots_txt_memblokir_seluruh_crawler(): void
    {
        // Temuan #10 Tambak7 [Low]: robots.txt tidak boleh mengizinkan
        // pengindeksan aplikasi internal (sebelumnya "Disallow:" kosong).
        $path = public_path('robots.txt');
        $this->assertFileExists($path);
        $this->assertStringContainsString('Disallow: /', file_get_contents($path));
    }
}
