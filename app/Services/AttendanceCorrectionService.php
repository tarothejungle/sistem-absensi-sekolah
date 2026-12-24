<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceCorrectionEvent;
use App\Models\PayrollPeriod;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceCorrectionService
{
    public function __construct(
        private readonly AttendanceWindowService $windowService,
        private readonly TemporaryLeaveAttendancePolicy $temporaryLeavePolicy,
    ) {}

    /** @return array{limit: int, pending: int, used: int, available: int} */
    public function quota(int $teacherId): array
    {
        $month = now()->startOfMonth()->toDateString();
        $limit = $this->limitFor($month);
        $counts = AttendanceCorrection::where('teacher_id', $teacherId)
            ->where('quota_month', $month)
            ->whereNull('quota_reset_at')
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $pending = (int) ($counts['pending'] ?? 0);
        $used = (int) ($counts['approved'] ?? 0);

        return ['limit' => $limit, 'pending' => $pending, 'used' => $used, 'available' => max(0, $limit - $pending - $used)];
    }

    /** @return array{enabled: bool, quota: int, next_quota: int} */
    public function settings(): array
    {
        return [
            'enabled' => (bool) DB::table('attendance_correction_settings')->where('id', 1)->value('enabled'),
            'quota' => $this->limitFor(now()->startOfMonth()->toDateString()),
            'next_quota' => $this->limitFor(now()->startOfMonth()->addMonth()->toDateString()),
        ];
    }

    /** Alfa bulan ini yang masih boleh diajukan. */
    public function eligibleFor(Teacher $teacher): Collection
    {
        return Attendance::with('attendanceSession')
            ->where('teacher_id', $teacher->id)
            ->where('status_kehadiran', 'alfa')
            ->whereBetween('tanggal', [now()->startOfMonth()->toDateString(), now()->toDateString()])
            ->whereNotIn('id', AttendanceCorrection::where('status', 'pending')->whereNotNull('attendance_id')->select('attendance_id'))
            ->orderByDesc('tanggal')
            ->get()
            ->filter(fn (Attendance $attendance) => $this->blockReason($attendance, $teacher) === null)
            ->values();
    }

    public function submit(User $actor, int $attendanceId, string $reason): void
    {
        $teacher = $actor->teacher;
        abort_unless($teacher && $actor->hasAttendanceAccess(), 403);

        $this->locked(function () use ($actor, $teacher, $attendanceId, $reason): void {
            if (! $this->settings()['enabled']) {
                $this->fail('Koreksi alfa sedang ditutup. Hubungi admin sekolah.');
            }

            $attendance = Attendance::where('teacher_id', $teacher->id)->lockForUpdate()->findOrFail($attendanceId);
            if ($message = $this->blockReason($attendance, $teacher)) {
                $this->fail($message);
            }
            if (AttendanceCorrection::where('attendance_id', $attendance->id)->where('status', 'pending')->exists()) {
                $this->fail('Tanggal ini sudah Anda ajukan. Tunggu jawaban admin.');
            }
            if ($this->quota($teacher->id)['available'] < 1) {
                $this->fail('Jatah koreksi Anda bulan ini sudah habis.');
            }

            $correction = AttendanceCorrection::create([
                'attendance_id' => $attendance->id,
                'teacher_id' => $teacher->id,
                'requested_by' => $actor->id,
                'quota_month' => $attendance->tanggal->copy()->startOfMonth()->toDateString(),
                'reason' => $reason,
                // Nama dan sesi disalin supaya riwayat tetap terbaca kalau data aslinya dihapus.
                'original' => $this->snapshot($attendance) + [
                    'employee_name' => $teacher->nama_lengkap,
                    'session_name' => $attendance->attendanceSession->nama_sesi,
                ],
                'attendance_fingerprint' => $this->fingerprint($attendance),
            ]);
            $this->record($correction, $actor, 'pending', $reason);
        });

        AppNotificationService::sendToRoles(
            ['super_admin'],
            'Koreksi alfa baru',
            $teacher->nama_lengkap.' mengajukan koreksi alfa.',
            'info',
            route('corrections.index', [], false),
        );
    }

    /** @param 'approved'|'rejected'|'revoked'|'cancelled' $action */
    public function decide(User $actor, AttendanceCorrection $correction, string $action, ?string $reason = null): string
    {
        $isRequester = $correction->requested_by === $actor->id;
        abort_unless($action === 'cancelled' ? $isRequester : $actor->role === 'super_admin', 403);
        abort_if($action === 'approved' && $isRequester, 403);

        if (in_array($action, ['rejected', 'revoked'], true) && blank($reason)) {
            $this->fail('Tulis alasannya supaya guru tahu.');
        }

        [$message, $decided] = $this->locked(function () use ($actor, $correction, $action, $reason): array {
            $attendance = Attendance::lockForUpdate()->find($correction->attendance_id);
            $correction = AttendanceCorrection::lockForUpdate()->findOrFail($correction->id);

            if ($this->invalidate($correction, $attendance)) {
                return ['Pengajuan ini tidak berlaku lagi karena catatan absennya sudah berubah.', false];
            }

            if ($correction->status !== ($action === 'revoked' ? 'approved' : 'pending')) {
                $this->fail('Pengajuan ini sudah ditanggapi. Muat ulang halaman.');
            }

            if ($action === 'approved') {
                $attendance->update([
                    'status_kehadiran' => 'hadir',
                    'keterlambatan_menit' => 0,
                    'device_info' => Attendance::CORRECTION_SOURCE.$correction->id,
                ]);
                $correction->attendance_fingerprint = $this->fingerprint($attendance);
            }

            if ($action === 'revoked') {
                if (! $attendance || ! hash_equals($correction->attendance_fingerprint, $this->fingerprint($attendance))) {
                    $this->fail('Persetujuan ini tidak bisa dicabut karena catatan absennya sudah berubah.');
                }
                $attendance->update([
                    'status_kehadiran' => 'alfa',
                    'keterlambatan_menit' => $correction->original['keterlambatan_menit'],
                    'device_info' => $correction->original['device_info'],
                ]);
            }

            $correction->status = $action;
            $correction->save();
            $this->record($correction, $actor, $action, $reason);

            $message = match ($action) {
                'approved' => 'Koreksi disetujui. Alfanya sudah jadi hadir.',
                'rejected' => 'Koreksi ditolak.',
                'revoked' => 'Persetujuan dicabut. Catatannya kembali jadi alfa.',
                'cancelled' => 'Pengajuan dibatalkan.',
            };
            if (in_array($action, ['approved', 'revoked'], true) && PayrollPeriod::existsFor($correction->quota_month)) {
                $message .= ' Gaji bulan itu sudah dihitung, jadi hitung ulang di menu Gaji.';
            }

            return [$message, true];
        });

        if ($decided && $action !== 'cancelled' && $correction->requested_by) {
            AppNotificationService::send(
                $correction->requested_by,
                match ($action) {
                    'approved' => 'Koreksi alfa disetujui',
                    'rejected' => 'Koreksi alfa ditolak',
                    'revoked' => 'Koreksi alfa dicabut',
                },
                $reason,
                $action === 'approved' ? 'success' : 'warning',
                route('corrections.index', [], false),
            );
        }

        return $message;
    }

    /** Melepas jatah dari pengajuan yang catatan absennya sudah berubah atau dihapus lewat jalan lain. */
    public function reconcile(): void
    {
        AttendanceCorrection::where('status', 'pending')->pluck('attendance_id', 'id')
            ->each(fn (?int $attendanceId, int $id) => $this->locked(function () use ($attendanceId, $id): void {
                $attendance = Attendance::lockForUpdate()->find($attendanceId);
                $this->invalidate(AttendanceCorrection::lockForUpdate()->findOrFail($id), $attendance);
            }));
    }

    public function configure(User $actor, bool $enabled, int $quota): void
    {
        $this->locked(function () use ($actor, $enabled, $quota): void {
            $month = now()->startOfMonth()->addMonth();
            DB::table('attendance_correction_settings')->where('id', 1)->update(['enabled' => $enabled]);
            DB::table('attendance_correction_limits')->updateOrInsert(['effective_month' => $month->toDateString()], ['quota' => $quota]);
            $this->record(null, $actor, 'settings', 'Koreksi '.($enabled ? 'dibuka' : 'ditutup').', jatah '.$quota.' kali mulai '.$month->translatedFormat('F Y').'.');
        });
    }

    public function resetQuota(User $actor): int
    {
        return $this->locked(function () use ($actor): int {
            $count = AttendanceCorrection::where('quota_month', now()->startOfMonth()->toDateString())
                ->where('status', 'approved')
                ->whereNull('quota_reset_at')
                ->update(['quota_reset_at' => now()]);
            $this->record(null, $actor, 'quota_reset', 'Jatah '.now()->translatedFormat('F Y').' dikembalikan, '.$count.' koreksi.');

            return $count;
        });
    }

    private function blockReason(Attendance $attendance, Teacher $teacher): ?string
    {
        if ($attendance->status_kehadiran !== 'alfa' || $attendance->check_in_time || $attendance->check_out_time) {
            return 'Yang bisa dikoreksi hanya catatan alfa.';
        }
        if (! $attendance->tanggal->isSameMonth(now()) || $attendance->tanggal->isFuture()) {
            return 'Yang bisa dikoreksi hanya alfa bulan ini.';
        }
        if (! $session = $attendance->attendanceSession) {
            return 'Sesi absennya sudah dihapus. Hubungi admin sekolah.';
        }

        $deadline = $this->temporaryLeavePolicy->resolve($teacher, $session, $attendance->tanggal)['effective_deadline']
            ?? $this->windowService->resolve($session, $attendance->tanggal)['check_in_selesai'];

        return now()->gt($deadline) ? null : 'Sesi ini masih bisa diabsen, jadi belum perlu koreksi.';
    }

    private function limitFor(string $month): int
    {
        return (int) DB::table('attendance_correction_limits')
            ->where('effective_month', '<=', $month)
            ->orderByDesc('effective_month')
            ->value('quota');
    }

    private function invalidate(AttendanceCorrection $correction, ?Attendance $attendance): bool
    {
        if ($correction->status !== 'pending'
            || ($attendance && hash_equals($correction->attendance_fingerprint, $this->fingerprint($attendance)))) {
            return false;
        }

        $correction->update(['status' => 'invalid']);
        $this->record($correction, null, 'invalid', 'Catatan absennya sudah berubah atau dihapus. Jatahnya dikembalikan.');

        return true;
    }

    private function snapshot(Attendance $attendance): array
    {
        return [
            ...$attendance->only([
                'attendance_session_id', 'work_schedule_id', 'temporary_leave_request_id', 'status_kehadiran',
                'check_in_time', 'check_out_time', 'device_info',
            ]),
            'keterlambatan_menit' => (int) $attendance->keterlambatan_menit,
            'tanggal' => $attendance->tanggal->toDateString(),
        ];
    }

    private function fingerprint(Attendance $attendance): string
    {
        return hash('sha256', json_encode($this->snapshot($attendance)));
    }

    /** Satu baris pengaturan dikunci supaya dua pengajuan bersamaan tidak melewati jatah. */
    private function locked(callable $work): mixed
    {
        return DB::transaction(function () use ($work) {
            DB::table('attendance_correction_settings')->where('id', 1)->lockForUpdate()->first();

            return $work();
        }, 3);
    }

    private function record(?AttendanceCorrection $correction, ?User $actor, string $action, ?string $reason): void
    {
        AttendanceCorrectionEvent::create([
            'correction_id' => $correction?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'reason' => $reason,
        ]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['correction' => $message]);
    }
}
