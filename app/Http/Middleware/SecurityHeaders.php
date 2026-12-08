<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers — perbaikan temuan pentest 6–7 Des 2026.
 *
 * Sumber temuan:
 * 1. Tambak7 Security Report (scan-1796526924174, 6 Des 2026):
 *    - Finding #1 [Medium] Missing HSTS Header
 *    - Finding #2 [High]   Missing CSP Header
 *    - Finding #3 [Medium] Missing X-Frame-Options
 *    - Finding #5 [Low]    Missing X-Content-Type-Options
 *    - Finding #6 [Low]    Missing Referrer-Policy
 * 2. Laporan Scan Trijaya Solution (SCN-000007, 7 Des 2026):
 *    - 6 "Missing Security Header" (CSP, X-Frame-Options, X-Content-Type-Options,
 *      Strict-Transport-Security, Referrer-Policy, Permissions-Policy).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            // Finding #2 (High) — CSP ketat. Layout memakai Google Fonts
            // (fonts.googleapis.com/fonts.gstatic.com) dan beberapa Blade view
            // memakai <script>/<style> inline, sesuai rekomendasi scanner:
            // script-src 'self' 'unsafe-inline'.
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline'",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "font-src 'self' https://fonts.gstatic.com data:",
                "img-src 'self' data:",
                "connect-src 'self'",
                "frame-ancestors 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
            ]),

            // Finding #3 (Medium) — proteksi clickjacking.
            'X-Frame-Options' => 'SAMEORIGIN',

            // Finding #5 (Low) — cegah MIME-sniffing.
            'X-Content-Type-Options' => 'nosniff',

            // Finding #1 (Medium) — paksa HTTPS, kedaluwarsa 1 tahun.
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',

            // Finding #6 (Low) — batasi kebocoran referrer.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',

            // Temuan scanner Trijaya — matikan API browser yang tidak dipakai.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }
}
