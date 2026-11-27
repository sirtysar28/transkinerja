{{-- Status integrasi E-Presensi & DigiTrans (Update 21 Nov 2026) --}}
<div class="grid md:grid-cols-2 gap-5 max-w-4xl">

    <div class="card p-5">
        <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 rounded-xl bg-navy-50 flex items-center justify-center">
                <x-icon name="calendar" class="w-5 h-5 text-navy-600"/>
            </div>
            <div>
                <p class="font-bold text-navy-800">E-Presensi — Rekap Kehadiran</p>
                <p class="text-xs text-slate-400">Import file Excel rekapitulasi kehadiran</p>
            </div>
        </div>
        <dl class="text-sm space-y-2">
            <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd><span class="badge-disetujui">Terhubung via import</span></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Pegawai terdata</dt><dd class="font-semibold">{{ number_format($integrasi['epresensi_pegawai'], 0, ',', '.') }} pegawai</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Baris harian tersimpan</dt><dd class="font-semibold">{{ number_format($integrasi['epresensi_baris'], 0, ',', '.') }} baris</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Import terakhir</dt><dd class="font-semibold">{{ $integrasi['epresensi_terakhir']?->translatedFormat('d M Y H:i') ?? 'belum pernah' }}</dd></div>
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('integrasi.index') }}" class="btn-primary btn-sm"><x-icon name="arrows" class="w-4 h-4"/> Buka Modul Integrasi</a>
            <a href="{{ route('kehadiran.index') }}" class="btn-secondary btn-sm"><x-icon name="upload" class="w-4 h-4"/> Import Rekap</a>
            <a href="{{ route('kehadiran.export', ['bulan' => 10, 'tahun' => 2026]) }}" class="btn-secondary btn-sm"><x-icon name="excel" class="w-4 h-4"/> Contoh Ekspor</a>
        </div>
        <p class="text-xs text-slate-400 mt-3">Format didukung: <em>REKAPITULASI KEHADIRAN TPP …</em> (.xls/.xlsx) dengan kolom Nama, NIP/NIK, Tanggal, Jam Masuk/Pulang, Check In/Out, Unit Kerja &amp; kode D/CT/S/A/TB/CB/CM/CAP.</p>
    </div>

    <div class="card p-5">
        <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 rounded-xl bg-navy-50 flex items-center justify-center">
                <x-icon name="refresh" class="w-5 h-5 text-navy-600"/>
            </div>
            <div>
                <p class="font-bold text-navy-800">DigiTrans (DGT)</p>
                <p class="text-xs text-slate-400">Login &amp; data pegawai terpusat</p>
            </div>
        </div>
        <dl class="text-sm space-y-2">
            <div class="flex justify-between"><dt class="text-slate-500">Status</dt>
                <dd>
                    @if ($integrasi['digitrans_aktif'])
                        <span class="badge-disetujui">Aktif</span>
                    @else
                        <span class="badge-draft">Nonaktif (login lokal)</span>
                    @endif
                </dd>
            </div>
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('integrasi.index') }}" class="btn-secondary btn-sm"><x-icon name="arrows" class="w-4 h-4"/> Buka Modul Integrasi</a>
            <a href="{{ route('pegawai.sinkronDigitrans') }}" onclick="event.preventDefault();document.getElementById('form-sinkron-dgt')?.submit();" class="btn-secondary btn-sm">
                <x-icon name="refresh" class="w-4 h-4"/> Sinkron DigiTrans
            </a>
        </div>
        <form id="form-sinkron-dgt" action="{{ route('pegawai.sinkronDigitrans') }}" method="POST" class="hidden">@csrf</form>
        <p class="text-xs text-slate-400 mt-3">Saat aktif, password &amp; data pegawai mengikuti database DigiTrans; TransKinerja hanya membaca (SELECT). Periksa koneksi: <code>php artisan digitrans:cek</code>.</p>
    </div>
</div>
