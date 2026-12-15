<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogKegiatan extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_DIAJUKAN = 'diajukan';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_REVISI = 'revisi';

    public const STATUS_LABEL = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_DIAJUKAN => 'Diajukan',
        self::STATUS_REVISI => 'Perlu Revisi',
        self::STATUS_DISETUJUI => 'Disetujui',
    ];

    /** Status kehadiran catatan kegiatan (Update 12 Des 2026). */
    public const PRESENSI_MASUK = 'masuk';
    public const PRESENSI_DINAS = 'dinas';
    public const PRESENSI_SAKIT = 'sakit';
    public const PRESENSI_CUTI = 'cuti';

    public const PRESENSI_LABEL = [
        self::PRESENSI_MASUK => 'Masuk',
        self::PRESENSI_DINAS => 'Dinas',
        self::PRESENSI_SAKIT => 'Sakit',
        self::PRESENSI_CUTI => 'Cuti',
    ];

    protected $fillable = [
        'user_id', 'tanggal', 'status_kehadiran', 'nama_kegiatan', 'output_id', 'pengguna',
        'jam_mulai', 'jam_selesai', 'status', 'catatan_revisi',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function output()
    {
        return $this->belongsTo(OutputRef::class);
    }

    public function taskTypes()
    {
        return $this->belongsToMany(TaskType::class, 'log_task_type');
    }

    public function lampirans()
    {
        return $this->hasMany(LogLampiran::class);
    }

    public function approvals()
    {
        return $this->hasMany(ApprovalLog::class)->latest();
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }

    /** Label status kehadiran (Masuk / Dinas / Sakit / Cuti). */
    public function statusKehadiranLabel(): string
    {
        return self::PRESENSI_LABEL[$this->status_kehadiran] ?? $this->status_kehadiran;
    }

    /** Kegiatan non-kinerja (Sakit / Cuti): tidak perlu rincian kegiatan. */
    public function isNonKinerja(): bool
    {
        return in_array($this->status_kehadiran, [self::PRESENSI_SAKIT, self::PRESENSI_CUTI], true);
    }

    /** Kelas warna badge sesuai status kehadiran. */
    public function kelasWarnaKehadiran(): string
    {
        return match ($this->status_kehadiran) {
            self::PRESENSI_MASUK => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            self::PRESENSI_DINAS => 'bg-sky-50 text-sky-700 border-sky-200',
            self::PRESENSI_SAKIT => 'bg-amber-50 text-amber-700 border-amber-200',
            self::PRESENSI_CUTI => 'bg-violet-50 text-violet-700 border-violet-200',
            default => 'bg-navy-50 text-navy-700 border-navy-100',
        };
    }

    /** Durasi dalam menit berdasarkan jam mulai-selesai. */
    public function durasiMenit(): ?int
    {
        if (! $this->jam_mulai || ! $this->jam_selesai) {
            return null;
        }
        $mulai = \Carbon\Carbon::parse($this->jam_mulai);
        $selesai = \Carbon\Carbon::parse($this->jam_selesai);
        if ($selesai->lt($mulai)) {
            $selesai->addDay(); // melewati tengah malam
        }

        return (int) $mulai->diffInMinutes($selesai);
    }

    public function bolehEdit(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISI], true);
    }
}
