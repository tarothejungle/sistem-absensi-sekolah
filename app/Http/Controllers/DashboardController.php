<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\LoginActivity;
use App\Models\Teacher;
use App\Services\DailyAttendanceStatusService;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    private const STATUS_GROUPS = [
        'belum' => 'belum',
        'alfa' => 'belum',
        'terlambat' => 'terlambat',
        'hadir_tidak_lengkap' => 'tidak_lengkap',
        'izin' => 'izin',
        'sakit' => 'izin',
        'cuti' => 'izin',
        'tugas_luar' => 'izin',
        'hadir' => 'hadir',
    ];

    public function index()
    {
        $user = auth()->user();
        $role = $user->role;

        // Halaman utama guru dan staf adalah Absen. Tanpa data guru, Absen tidak bisa dibuka.
        if (in_array($role, ['guru', 'bendahara', 'tenaga_kependidikan'], true)) {
            session()->reflash();

            return redirect()->route($user->teacher ? 'attendance.index' : 'profile.edit');
        }

        abort_unless(in_array($role, ['super_admin', 'kepala_sekolah'], true), 403);

        $dailyAttendance = app(DailyAttendanceStatusService::class);
        $today = now('Asia/Jakarta')->toDateString();
        $expectedTeachers = $dailyAttendance->expectedTeachersForDate($today);

        // Sekaligus membuat status otomatis untuk sakit/izin/cuti/tugas luar/alfa bila syaratnya terpenuhi.
        $rekapHariIni = $dailyAttendance->syncForDate($today);
        // Belum absen dihitung dari guru yang memang wajib absen hari ini, bukan total guru aktif.
        $guruBelumAbsenHariIni = $dailyAttendance->missingAttendanceTeachersForDate($today, $expectedTeachers, $rekapHariIni);

        return view('dashboard.index', [
            'wajibAbsen' => $rekapHariIni->pluck('teacher_id')->merge($expectedTeachers->pluck('id'))->unique()->count(),
            'sudahMasuk' => $rekapHariIni->whereNotNull('check_in_time')->unique('teacher_id')->count(),
            'hadirHariIni' => $rekapHariIni->where('status_kehadiran', 'hadir')->unique('teacher_id')->count(),
            'terlambatHariIni' => $rekapHariIni->where('status_kehadiran', 'terlambat')->unique('teacher_id')->count(),
            'tidakLengkapHariIni' => $rekapHariIni->where('status_kehadiran', 'hadir_tidak_lengkap')->unique('teacher_id')->count(),
            'izinHariIni' => $rekapHariIni->whereIn('status_kehadiran', ['izin', 'sakit', 'cuti', 'tugas_luar'])->unique('teacher_id')->count(),
            'belumAbsenHariIni' => $guruBelumAbsenHariIni->count(),
            'guruBelumAbsenHariIni' => $guruBelumAbsenHariIni,
            'rekapHariIni' => $rekapHariIni,
            'daftar' => $this->people($rekapHariIni, $guruBelumAbsenHariIni),
            'loginActivities' => $role === 'super_admin'
                ? LoginActivity::latest()->where('created_at', '>', now()->subHours(24))->limit(10)->get()
                : collect(),
        ]);
    }

    /**
     * Satu daftar untuk seluruh guru hari ini, yang perlu ditindak lebih dulu.
     */
    private function people(Collection $attendances, Collection $missing): Collection
    {
        $sessionNames = AttendanceSession::pluck('nama_sesi', 'id');
        // Satu baris per sesi, supaya guru yang sudah masuk pagi tidak terlihat belum absen sama sekali.
        $missingRows = $missing->toBase()->flatMap(fn (Teacher $teacher) => collect($teacher->missing_session_ids ?? [null])
            ->map(fn (?int $sessionId) => [
                'nama' => $teacher->nama_lengkap,
                'sesi' => $sessionNames->get($sessionId, 'Sesi belum diatur'),
                'status' => $attendances->contains(fn (Attendance $row) => $row->teacher_id === $teacher->id
                    && $row->status_kehadiran === 'alfa'
                    && (! $sessionId || $row->attendance_session_id === $sessionId)) ? 'alfa' : 'belum',
                'masuk' => null,
                'pulang' => null,
            ]));
        $attendanceRows = $attendances
            // Baris alfa milik guru yang belum absen sudah terwakili di atas.
            ->reject(fn (Attendance $row) => $row->status_kehadiran === 'alfa' && $missing->contains('id', $row->teacher_id))
            ->map(fn (Attendance $row) => [
                'nama' => $row->teacher?->nama_lengkap,
                'sesi' => $row->attendanceSession?->nama_sesi,
                'status' => $row->status_kehadiran,
                'masuk' => $row->check_in_time?->format('H:i'),
                'pulang' => $row->check_out_time?->format('H:i'),
            ]);
        $order = array_flip(array_values(array_unique(self::STATUS_GROUPS)));

        return $missingRows
            ->concat($attendanceRows)
            ->map(fn (array $row) => $row + ['grup' => self::STATUS_GROUPS[$row['status']] ?? 'hadir'])
            ->sortBy(fn (array $row) => $order[$row['grup']])
            ->values();
    }
}
