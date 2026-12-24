<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceReminderService
{
    private const EXCUSED_STATUSES = ['izin', 'sakit', 'cuti', 'tugas_luar'];

    public function __construct(
        private readonly WorkScheduleResolver $scheduleResolver,
        private readonly AttendanceWindowService $windowService,
        private readonly DailyAttendanceStatusService $statusService,
        private readonly TemporaryLeaveAttendancePolicy $temporaryLeavePolicy,
    ) {}

    public function candidates(User $user): Collection
    {
        if ($user->status !== 'aktif' || ! $user->hasAttendanceAccess() || ! $user->teacher) {
            return collect();
        }

        $teacher = $user->teacher;
        $now = now(config('app.timezone'));
        $dates = [$now->copy()->startOfDay(), $now->copy()->subDay()->startOfDay(), $now->copy()->addDay()->startOfDay()];
        $deadlineMinutes = max(1, (int) config('pwa.deadline_reminder_minutes', 10));
        $candidates = collect();

        foreach ($dates as $date) {
            if ($this->statusService->approvedFullDayLeaveForTeacherDate($teacher, $date)) {
                continue;
            }

            foreach ($this->scheduleResolver->sessionsForDate($teacher, $date) as $session) {
                $attendance = Attendance::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('attendance_session_id', $session->id)
                    ->whereDate('tanggal', $date->toDateString())
                    ->first();

                if ($attendance && in_array($attendance->status_kehadiran, self::EXCUSED_STATUSES, true)) {
                    continue;
                }

                $window = $this->windowService->resolve($session, $date);
                $temporaryLeave = $this->temporaryLeavePolicy->resolve($teacher, $session, $date, $now);
                $checkInStart = $temporaryLeave
                    ? $window['check_in_mulai']->max($temporaryLeave['leave_ends_at'])
                    : $window['check_in_mulai'];
                $checkInEnd = $temporaryLeave['effective_deadline'] ?? $window['check_in_selesai'];

                if ((! $attendance || ! $attendance->check_in_time) && $now->betweenIncluded($checkInStart, $checkInEnd)) {
                    $this->addStages($candidates, $session, $date, 'check_in', $checkInEnd, $deadlineMinutes);
                }

                if ($attendance?->check_in_time && ! $attendance->check_out_time
                    && $now->betweenIncluded($window['check_out_mulai'], $window['check_out_selesai'])) {
                    $this->addStages($candidates, $session, $date, 'check_out', $window['check_out_selesai'], $deadlineMinutes);
                }
            }
        }

        return $candidates->unique(fn (object $item) => implode(':', [
            $item->session_id,
            $item->reminder_date,
            $item->reminder_type,
            $item->reminder_stage,
        ]))->values();
    }

    public function find(User $user, int $sessionId, string $date, string $type, string $stage): ?object
    {
        return $this->candidates($user)->first(fn (object $candidate): bool => $candidate->session_id === $sessionId
            && $candidate->reminder_date === $date
            && $candidate->reminder_type === $type
            && $candidate->reminder_stage === $stage
        );
    }

    private function addStages(
        Collection $candidates,
        object $session,
        Carbon $date,
        string $type,
        Carbon $deadline,
        int $deadlineMinutes
    ): void {
        if (now(config('app.timezone'))->gte($deadline->copy()->subMinutes($deadlineMinutes))) {
            $candidates->push($this->candidate($session, $date, $type, 'deadline', $deadline));

            return;
        }

        $candidates->push($this->candidate($session, $date, $type, 'opening', $deadline));
    }

    private function candidate(object $session, Carbon $date, string $type, string $stage, Carbon $deadline): object
    {
        $action = $type === 'check_out' ? 'absen pulang' : 'absen masuk';
        $nearDeadline = $stage === 'deadline';

        return (object) [
            'id' => null,
            'session_id' => (int) $session->id,
            'reminder_date' => $date->toDateString(),
            'reminder_type' => $type,
            'reminder_stage' => $stage,
            'title' => $nearDeadline ? ucfirst($action).' sebentar lagi ditutup' : 'Waktunya '.$action,
            'message' => $nearDeadline
                ? "Anda belum {$action} {$session->nama_sesi}. Ditutup pukul {$deadline->format('H:i')}."
                : ucfirst($action)." {$session->nama_sesi} sudah dibuka.",
            'type' => 'attendance',
            'url' => route('attendance.index', [], false),
            'read_at' => null,
            'created_at' => now(),
            'is_dynamic' => true,
        ];
    }
}
