<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Lupa Password — TransKinerja</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}"/>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { background: #f1f5f9; }
        .brand-pattern {
            background:
                radial-gradient(ellipse 80% 60% at 80% -10%, rgba(232,161,60,.20), transparent),
                radial-gradient(ellipse 60% 50% at 0% 110%, rgba(43,95,120,.40), transparent),
                linear-gradient(160deg, #0E2A37 0%, #123446 55%, #081C26 100%);
        }
    </style>
</head>
<body class="min-h-screen">
    <div class="min-h-screen flex flex-col lg:flex-row">

        {{-- Panel identitas (kiri) --}}
        <div class="brand-pattern relative lg:w-[46%] xl:w-[42%] px-8 md:px-14 py-12 lg:py-10 flex flex-col justify-between text-white overflow-hidden">
            <div class="absolute inset-0 opacity-[0.04] pointer-events-none"
                 style="background-image:url('{{ asset('images/logo.png') }}');background-size:78%;background-position:120% 90%;background-repeat:no-repeat;"></div>

            <div class="relative flex items-center gap-4">
                <img src="{{ asset('images/logo.png') }}" alt="Logo Kementerian Transmigrasi" class="w-14 h-14 md:w-16 md:h-16 rounded-2xl bg-white/95 p-1 shadow-lg"/>
                <div>
                    <p class="font-bold text-lg md:text-xl tracking-wide">TRANSKINERJA</p>
                    <p class="text-navy-200/90 text-[11px] md:text-xs leading-snug">Kementerian Transmigrasi RI</p>
                </div>
            </div>

            <div class="relative mt-10 lg:mt-0 max-w-md">
                <h1 class="text-2xl md:text-[2rem] font-extrabold leading-tight">
                    Lupa password?<br/>Tidak perlu panik.
                </h1>
                <p class="mt-4 text-navy-100/85 text-sm md:text-[15px] leading-relaxed">
                    Masukkan username, NIP, atau email akun Anda. Kami akan mengirimkan kode
                    verifikasi ke email terdaftar untuk mengatur password baru — aman dan tercatat.
                </p>
                <ul class="mt-6 space-y-2.5 text-[13px] text-navy-100/75">
                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-gold-400"></span> Kode verifikasi hanya dikirim ke email resmi yang terdaftar</li>
                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-gold-400"></span> Kode berlaku terbatas & hanya sekali pakai</li>
                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-gold-400"></span> Akun terintegrasi DigiTrans mengubah password melalui DigiTrans</li>
                </ul>
            </div>

            <p class="relative mt-10 lg:mt-0 text-[11px] text-navy-300/70">
                &copy; {{ date('Y') }} Kementerian Transmigrasi Republik Indonesia — Semua hak dilindungi.
            </p>
        </div>

        {{-- Panel form (kanan) --}}
        <div class="flex-1 flex items-center justify-center p-6 md:p-10">
            <div class="w-full max-w-md">
                <div class="lg:hidden flex flex-col items-center gap-3 mb-8 pt-2">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo" class="w-12 h-12 rounded-xl bg-white p-1 shadow"/>
                    <div class="text-center">
                        <p class="font-extrabold text-navy-900">TRANSKINERJA</p>
                        <p class="text-[10px] text-slate-500">Kementerian Transmigrasi RI</p>
                    </div>
                </div>

                <div class="card p-7 md:p-9">
                    <nav class="text-xs text-slate-400 mb-2 flex items-center gap-1.5">
                        <a href="{{ route('login') }}" class="hover:text-navy-600 transition">Masuk</a>
                        <span>→</span>
                        <span class="text-navy-700 font-semibold">Lupa Password</span>
                    </nav>

                    @if ($tahap === 'identitas')
                        <h2 class="text-xl font-extrabold text-navy-900">Pulihkan akun Anda</h2>
                        <p class="text-sm text-slate-500 mt-1 mb-6">Masukkan username, NIP, atau email akun TransKinerja Anda.</p>

                        @if ($errors->any())
                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 mb-5">
                                <ul class="list-disc list-inside space-y-0.5 text-[13px]">
                                    @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                                </ul>
                            </div>
                        @endif

                        <form action="{{ route('password.otp') }}" method="POST" class="space-y-5">
                            @csrf
                            <div>
                                <label for="login" class="label">Username / NIP / Email <span class="req">*</span></label>
                                <input id="login" name="login" type="text" required autofocus value="{{ old('login') }}"
                                       placeholder="cth: anggit, 199010202018031001, atau nama@kemen.go.id"
                                       class="input {{ $errors->has('login') ? 'input-error' : '' }}"/>
                            </div>

                            <button type="submit" class="btn-primary w-full !py-3">
                                <x-icon name="mail" class="w-4 h-4"/> Kirim Kode Verifikasi
                            </button>
                        </form>
                    @else
                        <h2 class="text-xl font-extrabold text-navy-900">Cek email Anda</h2>
                        <p class="text-sm text-slate-500 mt-1 mb-6">
                            Kode verifikasi telah dikirim ke <b>{{ $email }}</b> (akun {{ $user->username }}).
                            Masukkan kode tersebut beserta password baru Anda.
                        </p>

                        @if ($errors->any())
                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 mb-5">
                                <ul class="list-disc list-inside space-y-0.5 text-[13px]">
                                    @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                                </ul>
                            </div>
                        @endif

                        <form action="{{ route('password.reset') }}" method="POST" class="space-y-5">
                            @csrf
                            <div>
                                <label for="kode" class="label">Kode verifikasi ({{ $panjang }} digit) <span class="req">*</span></label>
                                <input id="kode" name="kode" type="text" required inputmode="numeric" autofocus autocomplete="one-time-code"
                                       maxlength="8" placeholder="cth: 123456"
                                       class="input tracking-[0.35em] font-bold uppercase text-center {{ $errors->has('kode') ? 'input-error' : '' }}"/>
                            </div>

                            <div>
                                <label for="password" class="label">Password baru <span class="req">*</span></label>
                                <div class="relative">
                                    <input id="password" name="password" type="password" required minlength="8"
                                           placeholder="Minimal 8 karakter" class="input pr-12 {{ $errors->has('password') ? 'input-error' : '' }}"/>
                                    <button type="button" data-password-toggle="password"
                                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-navy-600 transition"
                                            aria-label="Tampilkan password" title="Tampilkan password">
                                        <x-icon name="eye" class="icon-eye-open w-5 h-5"/>
                                        <x-icon name="eye-closed" class="icon-eye-closed w-5 h-5 hidden"/>
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label for="password_confirmation" class="label">Ulangi password baru <span class="req">*</span></label>
                                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8"
                                       placeholder="Ketik ulang password baru" class="input"/>
                            </div>

                            <button type="submit" class="btn-primary w-full !py-3">
                                <x-icon name="check-badge" class="w-4 h-4"/> Simpan Password Baru
                            </button>
                        </form>

                        <div class="flex flex-wrap items-center justify-between gap-3 mt-5 text-[13px]">
                            <form action="{{ route('password.ulang') }}" method="POST">
                                @csrf
                                <button type="submit" class="text-navy-600 font-semibold hover:underline">Kirim ulang kode</button>
                            </form>
                            <form action="{{ route('password.batalkan') }}" method="POST">
                                @csrf
                                <button type="submit" class="text-slate-400 hover:text-rose-500 font-semibold">Batalkan</button>
                            </form>
                        </div>
                    @endif

                    <p class="text-center text-[11px] text-slate-400 mt-6">
                        Kendala pemulihan? Hubungi admin unit / Biro SDM (OSDMRB).
                    </p>
                </div>

                <p class="text-center mt-6 text-[13px] text-slate-500">
                    Sudah ingat password Anda?
                    <a href="{{ route('login') }}" class="font-bold text-navy-700 hover:underline">Kembali ke halaman masuk</a>
                </p>
            </div>
        </div>
    </div>
</body>
</html>
