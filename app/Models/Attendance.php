<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    /** Satu daftar nama status untuk halaman, PDF, dan Excel. */
    public const STATUS_LABELS = [
        'hadir' => 'Hadir',
        'terlambat' => 'Terlambat',
        'hadir_tidak_lengkap' => 'Tidak absen pulang',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'cuti' => 'Cuti',
        'tugas_luar' => 'Tugas luar',
        'alfa' => 'Alfa',
    ];

    /** Awalan device_info untuk catatan yang tidak dibuat lewat kamera; diikuti nomor pengajuannya. */
    public const CORRECTION_SOURCE = 'attendance-correction:';

    public const RECOVERY_SOURCE = 'attendance-recovery:';

    protected $fillable = [
        'teacher_id',
        'attendance_session_id',
        'work_schedule_id',
        'temporary_leave_request_id',
        'tanggal',
        'check_in_time',
        'check_out_time',
        'check_in_latitude',
        'check_in_longitude',
        'check_out_latitude',
        'check_out_longitude',
        'check_in_face_photo',
        'check_in_face_match_score',
        'check_in_liveness_challenge_id',
        'check_out_face_photo',
        'check_out_face_match_score',
        'check_out_liveness_challenge_id',
        'verification_method',
        'status_kehadiran',
        'keterlambatan_menit',
        'device_info',
    ];

    protected $casts = ['tanggal' => 'date', 'check_in_time' => 'datetime', 'check_out_time' => 'datetime'];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status_kehadiran] ?? (string) $this->status_kehadiran;
    }

    public function isCorrected(): bool
    {
        return str_starts_with((string) $this->device_info, self::CORRECTION_SOURCE);
    }

    /** Keterangan asal catatan yang ditulis di samping status, di halaman maupun berkas unduhan. */
    public function originNote(): ?string
    {
        return match (true) {
            $this->isCorrected() => 'lewat koreksi alfa',
            str_starts_with((string) $this->device_info, self::RECOVERY_SOURCE) => 'diisi admin lewat pemulihan',
            $this->temporaryLeaveRequest !== null => 'memakai izin sementara #'.$this->temporary_leave_request_id,
            default => null,
        };
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function temporaryLeaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'temporary_leave_request_id');
    }

    public function attendanceSession()
    {
        return $this->belongsTo(AttendanceSession::class);
    }
}
