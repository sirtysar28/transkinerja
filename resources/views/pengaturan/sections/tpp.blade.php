{{-- Pengaturan besaran & aturan potongan Tunjangan Kinerja dan Uang Makan (Update 21 Nov 2026) --}}
<form action="{{ route('pengaturan.tpp.store') }}" method="POST" class="space-y-6 max-w-3xl">
    @csrf

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="label" for="tunkin_bruto">Tunjangan kinerja bruto / bulan (Rp)</label>
            <input id="tunkin_bruto" type="number" name="tunkin_bruto" value="{{ $tpp['tunkin_bruto'] }}" min="0" step="1000" required class="input"/>
            <p class="text-xs text-slate-400 mt-1">Besaran default per pegawai — masih dapat diubah per pegawai pada menu Tunjangan &amp; Uang Makan.</p>
        </div>
        <div>
            <label class="label" for="uang_makan">Uang makan / hari (Rp)</label>
            <input id="uang_makan" type="number" name="uang_makan" value="{{ $tpp['uang_makan'] }}" min="0" step="500" required class="input"/>
            <p class="text-xs text-slate-400 mt-1">Dibayar untuk hari dengan kode pada kolom di bawah (default H &amp; D).</p>
        </div>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="label" for="um_kode">Kode hari berhak uang makan</label>
            <input id="um_kode" type="text" name="um_kode" value="{{ $tpp['um_kode'] }}" required class="input" placeholder="H,D"/>
            <p class="text-xs text-slate-400 mt-1">Pisah koma dari: H · D · CT · S · A · TB · CB · CM · CAP. Contoh: <code>H,D</code></p>
        </div>
        <div>
            <label class="label" for="alpa_persen">Potongan tunkin per hari ALPA (%)</label>
            <input id="alpa_persen" type="number" name="alpa_persen" value="{{ $tpp['alpa_persen'] }}" min="0" max="100" step="0.5" required class="input"/>
            <p class="text-xs text-slate-400 mt-1">Hari alpa juga tidak menerima uang makan hari itu.</p>
        </div>
    </div>

    <div>
        <p class="label">Tingkatan potongan tunkin berdasar menit keterlambatan / pulang cepat per hari</p>
        <p class="text-xs text-slate-400 mb-2">Sesuai legenda file rekap E-Presensi (0,5% · 1% · 1,5% · 2%). Batas menit terakhir dikosongkan = tanpa batas atas.</p>
        <div id="tier-container" class="space-y-2"></div>
        <input type="hidden" name="tier" id="tier-value"/>
        <button type="button" id="tier-add" class="btn-secondary btn-sm mt-2"><x-icon name="plus" class="w-4 h-4"/> Tambah Tingkatan</button>
    </div>

    <div class="flex justify-end">
        <button class="btn-primary"><x-icon name="check" class="w-4 h-4"/> Simpan Pengaturan</button>
    </div>
</form>

@section('scripts')
@parent
<script>
    (function () {
        const awal = @json($tpp['tier']);
        const wrap = document.getElementById('tier-container');
        const hidden = document.getElementById('tier-value');

        const baris = (maks, persen) => {
            const el = document.createElement('div');
            el.className = 'flex items-center gap-2 tier-row';
            el.innerHTML = `
                <span class="text-xs text-slate-500 w-28 shrink-0">Terlambat ≤</span>
                <input type="number" min="0" step="1" placeholder="tanpa batas" value="${maks === null || maks === undefined ? '' : maks}"
                       class="input !py-2 !w-28 text-xs tier-maks"/>
                <span class="text-xs text-slate-500">menit → potong</span>
                <input type="number" min="0" max="100" step="0.25" value="${persen ?? 0.5}"
                       class="input !py-2 !w-20 text-xs tier-persen"/>
                <span class="text-xs text-slate-500">% tunkin</span>
                <button type="button" class="btn-ghost btn-sm !text-rose-500 tier-hapus" title="Hapus baris">×</button>`;
            el.querySelector('.tier-hapus').addEventListener('click', () => { el.remove(); simpan(); });
            el.querySelectorAll('input').forEach(i => i.addEventListener('change', simpan));
            return el;
        };

        const simpan = () => {
            const data = [...wrap.querySelectorAll('.tier-row')].map(r => ({
                maks: r.querySelector('.tier-maks').value,
                persen: parseFloat(r.querySelector('.tier-persen').value || '0'),
            }));
            hidden.value = JSON.stringify(data);
        };

        document.getElementById('tier-add').addEventListener('click', () => {
            wrap.appendChild(baris('', 0.5));
            simpan();
        });

        (awal.length ? awal : [{maks: 30, persen: 0.5}, {maks: 60, persen: 1}, {maks: 90, persen: 1.5}, {maks: null, persen: 2}])
            .forEach(t => wrap.appendChild(baris(t.maks, t.persen)));
        simpan();
    })();
</script>
@endsection
