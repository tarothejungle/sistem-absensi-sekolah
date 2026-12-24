<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\DailyAttendanceStatusService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessFlowRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private const EVERY_DAY = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];

    public function test_principal_cannot_be_picked_as_substitute_because_they_cannot_respond(): void
    {
        $requester = $this->createTeacher('guru');
        $principal = $this->createTeacher('kepala_sekolah');

        $this->actingAs($requester->user)->get(route('leave.create'))
            ->assertOk()
            ->assertDontSee($principal->nama_lengkap);

        $this->actingAs($requester->user)->post(route('leave.store'), [
            'jenis_pengajuan' => 'izin',
            'tanggal_mulai' => '2037-05-11',
            'tanggal_selesai' => '2037-05-11',
            'alasan' => 'Keperluan keluarga.',
            'infal_teacher_ids' => [$principal->id],
        ])->assertSessionHasErrors('infal_teacher_ids.0');
    }

    public function test_teacher_on_approved_leave_cannot_accept_substitution_for_the_same_date(): void
    {
        $requester = $this->createTeacher('guru');
        $substitute = $this->createTeacher('guru');
        $leave = $this->createLeave($requester, '2037-05-11', '2037-05-13');
        $leave->infalTeachers()->attach($substitute->id, ['status_infal' => 'pending']);
        $ownLeave = $this->createLeave($substitute, '2037-05-13', '2037-05-14');

        $this->actingAs($substitute->user)->patch(route('leave.infal.approve', $leave))
            ->assertSessionHas('error');
        $this->assertSame('pending', $leave->infalTeachers()->first()->pivot->status_infal);

        $ownLeave->update(['tanggal_mulai' => '2037-05-14']);
        $this->actingAs($substitute->user)->patch(route('leave.infal.approve', $leave))
            ->assertSessionHas('success');
    }

    public function test_adding_a_past_holiday_removes_automatic_alpha_but_keeps_real_attendance(): void
    {
        $this->travelTo('2037-05-20 10:00:00');
        $admin = $this->createUser('super_admin');
        $session = $this->createSession();
        $absent = $this->createTeacher('guru');
        $present = $this->createTeacher('guru');
        $alpha = $this->createAlpha($absent, $session, '2037-05-11');
        $attendance = $this->createAlpha($present, $session, '2037-05-11');
        $attendance->update(['status_kehadiran' => 'hadir', 'check_in_time' => '2037-05-11 07:00:00']);

        $this->actingAs($admin)->post(route('admin.holidays.store'), [
            'tanggal' => '2037-05-11',
            'nama_libur' => 'Libur Mendadak',
            'status' => 'aktif',
        ])->assertSessionHas('success');

        $this->assertModelMissing($alpha);
        $this->assertSame('hadir', $attendance->fresh()->status_kehadiran);
    }

    public function test_new_schedule_does_not_create_alpha_for_sessions_before_it_was_assigned(): void
    {
        $this->travelTo('2037-05-12 09:00:00');
        $admin = $this->createUser('super_admin');
        $teacher = $this->createTeacher('guru');
        $session = $this->createSession();
        $payload = ['assignments' => array_fill_keys(self::EVERY_DAY, [$session->id])];

        $this->actingAs($admin)->put(route('admin.work-schedules.update', $teacher), $payload);
        $scheduleIds = WorkSchedule::where('teacher_id', $teacher->id)->orderBy('id')->pluck('id')->all();
        $service = app(DailyAttendanceStatusService::class);
        $service->syncTeacherForDate($teacher->fresh(), '2037-05-11');
        $service->syncTeacherForDate($teacher->fresh(), '2037-05-12');
        $this->assertSame(0, $teacher->attendances()->count());

        // Menyimpan ulang jadwal yang sama tidak boleh menghapus kewajiban yang sudah berjalan.
        $this->travelTo('2037-05-13 09:00:00');
        $this->actingAs($admin)->put(route('admin.work-schedules.update', $teacher), $payload);
        $this->assertSame($scheduleIds, WorkSchedule::where('teacher_id', $teacher->id)->orderBy('id')->pluck('id')->all());
        $service->syncTeacherForDate($teacher->fresh(), '2037-05-13');
        $this->assertSame(['alfa'], $teacher->attendances()->pluck('status_kehadiran')->all());

        $this->actingAs($admin)->put(route('admin.work-schedules.update', $teacher), ['assignments' => ['senin' => [$session->id]]]);
        $this->assertSame(['senin'], WorkSchedule::where('teacher_id', $teacher->id)->pluck('hari')->all());
    }

    public function test_session_with_attendance_history_cannot_be_deleted(): void
    {
        $admin = $this->createUser('super_admin');
        $session = $this->createSession();
        $attendance = $this->createAlpha($this->createTeacher('guru'), $session, '2037-05-11');

        $this->actingAs($admin)->delete(route('admin.attendance-sessions.destroy', $session))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.attendance-sessions.bulk-destroy'), ['session_ids' => [$session->id]])
            ->assertSessionHas('error');

        $this->assertSame($session->id, $attendance->fresh()->attendance_session_id);
    }

    public function test_changing_own_password_keeps_the_current_session(): void
    {
        $user = $this->createUser('guru');

        $this->actingAs($user)->postJson(route('session.heartbeat'))->assertNoContent();
        $this->post(route('profile.password'), [
            'old_password' => 'password',
            'password' => 'KataSandi-Baru-2037!',
            'password_confirmation' => 'KataSandi-Baru-2037!',
        ])->assertSessionHas('success');

        $this->postJson(route('session.heartbeat'))->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_archived_teacher_can_be_reactivated(): void
    {
        $admin = $this->createUser('super_admin');
        $teacher = $this->createTeacher('guru');
        $teacher->user->forceFill(['status' => 'nonaktif'])->save();

        $this->actingAs($admin)->get(route('admin.teachers', ['keyword' => $teacher->nama_lengkap]))
            ->assertOk()
            ->assertSee('Aktifkan');
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $teacher->user))->assertSessionHas('success');

        $this->assertSame('aktif', $teacher->user->fresh()->status);
    }

    public function test_school_location_rejects_impossible_coordinates(): void
    {
        $this->actingAs($this->createUser('super_admin'))->post(route('admin.location.update'), [
            'nama_lokasi' => ['bukan', 'teks'],
            'latitude' => 999,
            'longitude' => -999,
            'radius_meter' => 100,
            'max_gps_accuracy' => 100,
        ])->assertSessionHasErrors(['nama_lokasi', 'latitude', 'longitude']);
    }

    public function test_report_chart_includes_official_duty(): void
    {
        $this->createAlpha($this->createTeacher('guru'), $this->createSession(), '2037-05-11')
            ->update(['status_kehadiran' => 'tugas_luar']);

        $response = $this->actingAs($this->createUser('super_admin'))
            ->get(route('reports.index', ['start_date' => '2037-05-11', 'end_date' => '2037-05-11']));

        $this->assertSame(1, (int) $response->viewData('statusCounts')->sum());
        $this->assertTrue($response->viewData('statusCounts')->has('tugas_luar'));
    }

    private function createSession(): AttendanceSession
    {
        return AttendanceSession::create([
            'nama_sesi' => 'Sesi Regresi '.uniqid(),
            'jam_masuk' => '07:00',
            'jam_pulang' => '12:00',
            'toleransi_terlambat' => 15,
            'batas_check_in_mulai' => '06:30',
            'batas_check_in_selesai' => '07:30',
            'batas_check_out_mulai' => '12:00',
            'batas_check_out_selesai' => '13:00',
            'status' => 'aktif',
        ]);
    }

    private function createAlpha(Teacher $teacher, AttendanceSession $session, string $date): Attendance
    {
        return Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => $date,
            'status_kehadiran' => 'alfa',
            'verification_method' => 'system_auto',
            'device_info' => 'system-auto-status',
        ]);
    }

    private function createLeave(Teacher $teacher, string $start, string $end): LeaveRequest
    {
        return LeaveRequest::create([
            'teacher_id' => $teacher->id,
            'jenis_pengajuan' => 'izin',
            'tanggal_mulai' => $start,
            'tanggal_selesai' => $end,
            'alasan' => 'Data test izin.',
            'status_pengajuan' => 'disetujui',
        ]);
    }

    private function createTeacher(string $role): Teacher
    {
        return Teacher::create([
            'user_id' => $this->createUser($role)->id,
            'nama_lengkap' => 'PTK Regresi '.uniqid(),
        ]);
    }

    private function createUser(string $role): User
    {
        $user = User::create([
            'username' => uniqid('reg_'),
            'name' => 'User Regresi '.uniqid(),
            'email' => uniqid('regresi_', true).'@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['role' => $role, 'status' => 'aktif'])->save();

        return $user;
    }
}
