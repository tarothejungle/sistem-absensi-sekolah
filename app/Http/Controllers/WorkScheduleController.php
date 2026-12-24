<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkScheduleController extends Controller
{
    private const DAYS = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];

    public function index(Request $request)
    {
        $teachers = Teacher::with(['user', 'schedules.attendanceSession'])
            ->whereHas('user', fn ($query) => $query
                ->where('status', 'aktif')
                ->whereIn('role', User::ATTENDANCE_ROLES))
            ->orderBy('nama_lengkap')
            ->get();
        $sessions = AttendanceSession::where('status', 'aktif')->orderBy('jam_masuk')->get();
        $selectedTeacher = $teachers->firstWhere('id', (int) $request->integer('teacher_id'))
            ?? $teachers->first();

        return view('admin.work-schedules.index', compact('teachers', 'sessions', 'selectedTeacher'));
    }

    public function update(Request $request, Teacher $teacher)
    {
        abort_unless($teacher->user?->hasAttendanceAccess(), 404);

        $data = $request->validate([
            'assignments' => ['nullable', 'array'],
            'assignments.*' => ['array'],
            'assignments.*.*' => [
                'integer',
                Rule::exists('attendance_sessions', 'id')->where('status', 'aktif'),
            ],
        ]);

        $assignments = collect($data['assignments'] ?? [])
            ->only(self::DAYS)
            ->map(fn ($sessionIds) => collect($sessionIds)->map(fn ($id) => (int) $id)->unique()->values());
        $sessions = AttendanceSession::whereIn('id', $assignments->flatten()->all())->get()->keyBy('id');

        DB::transaction(function () use ($teacher, $assignments, $sessions): void {
            $keptIds = [];
            foreach ($assignments as $day => $sessionIds) {
                foreach ($sessionIds as $sessionId) {
                    $keptIds[] = $this->assign($teacher, $sessions->get($sessionId), $day)->id;
                }
            }
            WorkSchedule::where('teacher_id', $teacher->id)->whereNotIn('id', $keptIds)->delete();

            $this->syncSessions($teacher);
        });

        return redirect()->route('admin.work-schedules.index', ['teacher_id' => $teacher->id])
            ->with('success', 'Jadwal '.$teacher->nama_lengkap.' sudah disimpan.');
    }

    /** Menambah atau mengeluarkan satu sesi di hari tertentu untuk banyak guru. Jadwal lain tidak disentuh. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'remove'])],
            'attendance_session_id' => ['required', Rule::exists('attendance_sessions', 'id')->where('status', 'aktif')],
            'days' => ['required', 'array'],
            'days.*' => [Rule::in(self::DAYS)],
            'teacher_ids' => ['required', 'array'],
            'teacher_ids.*' => ['integer'],
        ]);
        $session = AttendanceSession::findOrFail($data['attendance_session_id']);
        $adding = $data['action'] === 'add';

        $count = DB::transaction(function () use ($data, $session, $adding): int {
            $teachers = Teacher::with(['schedules.attendanceSession', 'attendanceSessions'])
                ->whereIn('id', $data['teacher_ids'])
                ->whereHas('user', fn ($query) => $query->where('status', 'aktif')->whereIn('role', User::ATTENDANCE_ROLES))
                ->orderBy('nama_lengkap')
                ->lockForUpdate()
                ->get();

            foreach ($teachers as $teacher) {
                // Guru lama hanya punya daftar sesi tanpa hari, artinya berlaku setiap hari. Ditulis dulu supaya tidak hilang.
                if ($teacher->schedules->isEmpty()) {
                    foreach ($teacher->attendanceSessions as $legacy) {
                        foreach (self::DAYS as $day) {
                            $this->assign($teacher, $legacy, $day);
                        }
                    }
                    $teacher->load('schedules.attendanceSession');
                }
            }

            $clashes = $adding ? $teachers->flatMap(fn (Teacher $teacher) => $this->clashes($teacher, $session, $data['days'])) : collect();
            if ($clashes->isNotEmpty()) {
                throw ValidationException::withMessages(['teacher_ids' => 'Jamnya bentrok dengan sesi lain: '
                    .$clashes->take(5)->implode('; ').($clashes->count() > 5 ? '; dan '.($clashes->count() - 5).' lainnya' : '').'.']);
            }

            foreach ($teachers as $teacher) {
                if ($adding) {
                    foreach ($data['days'] as $day) {
                        $this->assign($teacher, $session, $day);
                    }
                } else {
                    $teacher->schedules()->where('attendance_session_id', $session->id)->whereIn('hari', $data['days'])->delete();
                }
                $this->syncSessions($teacher);
            }

            return $teachers->count();
        });

        return back()->with('success', $adding
            ? $session->nama_sesi.' ditambahkan ke jadwal '.$count.' orang.'
            : $session->nama_sesi.' dikeluarkan dari jadwal '.$count.' orang.');
    }

    /**
     * Baris yang sudah ada dipertahankan: created_at menandai awal kewajiban absen
     * dan attendances.work_schedule_id menunjuk ke baris ini.
     */
    private function assign(Teacher $teacher, AttendanceSession $session, string $day): WorkSchedule
    {
        return WorkSchedule::updateOrCreate([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'hari' => $day,
        ], [
            'jam_masuk' => $session->jam_masuk,
            'jam_pulang' => $session->jam_pulang,
            'toleransi_terlambat' => $session->toleransi_terlambat,
            'status' => 'aktif',
        ]);
    }

    /** Menyamakan daftar sesi guru dengan jadwalnya. Sesi utama dipertahankan selama masih dipakai. */
    private function syncSessions(Teacher $teacher): void
    {
        $sessionIds = AttendanceSession::whereIn('id', $teacher->schedules()->where('status', 'aktif')->select('attendance_session_id'))
            ->orderBy('jam_masuk')
            ->pluck('id');
        $currentPrimaryId = $teacher->attendanceSessions()
            ->wherePivot('is_primary', true)
            ->value('attendance_sessions.id');
        $primaryId = $sessionIds->contains($currentPrimaryId) ? $currentPrimaryId : $sessionIds->first();

        $teacher->attendanceSessions()->sync(
            $sessionIds->mapWithKeys(fn (int $id) => [$id => ['is_primary' => $id === $primaryId]])->all()
        );
    }

    /** @return array<int, string> sesi lain milik guru yang jamnya beririsan, termasuk yang lewat tengah malam */
    private function clashes(Teacher $teacher, AttendanceSession $session, array $days): array
    {
        $range = function (AttendanceSession $session, string $day): array {
            $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
            $start = array_search($day, self::DAYS, true) * 1440 + $minutes($session->jam_masuk);
            $length = ($minutes($session->jam_pulang) - $minutes($session->jam_masuk) + 1440) % 1440 ?: 1440;

            return [$start, $start + $length];
        };

        $clashes = [];
        foreach ($days as $day) {
            [$start, $end] = $range($session, $day);
            foreach ($teacher->schedules->where('status', 'aktif') as $schedule) {
                $other = $schedule->attendanceSession;
                if (! $other || $other->id === $session->id || $other->status !== 'aktif') {
                    continue;
                }
                [$otherStart, $otherEnd] = $range($other, $schedule->hari);
                // Minggu malam bisa beririsan dengan Senin pagi, jadi seminggu dianggap berputar.
                foreach ([-10080, 0, 10080] as $week) {
                    if ($start < $otherEnd + $week && $otherStart + $week < $end) {
                        $clashes[] = $teacher->nama_lengkap.' ('.ucfirst($day).', '.$other->nama_sesi.')';
                    }
                }
            }
        }

        return array_values(array_unique($clashes));
    }
}
