<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceSession;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceCorrectionService;
use App\Services\AttendanceRecoveryService;
use App\Services\DailyAttendanceStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Koreksi alfa, pemulihan absensi, maintenance, pengumuman, jadwal massal, dan kode QR. */
class ProductionParityTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Teacher $teacher;

    private AttendanceSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        // Selasa siang; Senin 9 Juni 2025 dipakai sebagai hari yang sudah lewat.
        Carbon::setTestNow(Carbon::parse('2025-06-10 14:00:00', config('app.timezone')));
        $this->admin = $this->user('super_admin');
        $this->session = $this->makeSession('Pagi', '07:00:00', '12:00:00');
        $this->teacher = $this->makeTeacher([$this->session]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_approved_correction_turns_alfa_into_hadir_and_survives_daily_sync(): void
    {
        $alfa = $this->alfa();
        $this->submit($alfa)->assertSessionHasNoErrors();
        $correction = AttendanceCorrection::where('attendance_id', $alfa->id)->firstOrFail();

        $this->actingAs($this->admin)->get('/attendance/corrections')->assertOk()->assertSee('Koreksi alfa (1)')->assertSee('Tanggapi');
        $this->decide($this->admin, $correction, 'approved')->assertSessionHasNoErrors();

        $this->assertSame('hadir', $alfa->fresh()->status_kehadiran);
        app(DailyAttendanceStatusService::class)->syncForDate('2025-06-09');
        $this->assertSame('hadir', $alfa->fresh()->status_kehadiran);
        $this->assertSame('lewat koreksi alfa', $alfa->fresh()->originNote());
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->teacher->user_id, 'title' => 'Koreksi alfa disetujui']);

        $this->decide($this->admin, $correction, 'revoked')->assertSessionHasErrors('correction');
        $this->decide($this->admin, $correction, 'revoked', 'Ternyata tidak hadir')->assertSessionHasNoErrors();
        $this->assertSame('alfa', $alfa->fresh()->status_kehadiran);
        $this->assertSame('system-auto-status', $alfa->fresh()->device_info);
    }

    public function test_correction_quota_ownership_and_roles_are_enforced(): void
    {
        DB::table('attendance_correction_limits')->update(['quota' => 1]);
        $alfa = $this->alfa();
        $second = $this->alfa('2025-06-02');
        $foreign = $this->alfa('2025-06-09', $this->makeTeacher([$this->session]));
        $lastMonth = $this->alfa('2025-05-26');

        $this->submit($foreign)->assertNotFound();
        $this->submit($lastMonth)->assertSessionHasErrors('correction');
        $this->submit($alfa)->assertSessionHasNoErrors();
        $this->submit($alfa)->assertSessionHasErrors('correction');
        $this->submit($second)->assertSessionHasErrors('correction');

        $correction = AttendanceCorrection::where('attendance_id', $alfa->id)->firstOrFail();
        $this->decide($this->teacher->user, $correction, 'approved')->assertForbidden();
        $this->decide($this->admin, $correction, 'cancelled')->assertForbidden();
        $this->actingAs($this->teacher->user)->post(route('corrections.settings'), ['enabled' => 1, 'quota' => 99])->assertForbidden();
        $this->actingAs($foreign->teacher->user)->get('/attendance/corrections')->assertOk()->assertDontSee($this->teacher->nama_lengkap);

        $this->decide($this->teacher->user, $correction, 'cancelled')->assertSessionHasNoErrors();
        $this->submit($second)->assertSessionHasNoErrors();
    }

    public function test_correction_becomes_invalid_when_attendance_changes_and_quota_can_be_reset(): void
    {
        $service = app(AttendanceCorrectionService::class);
        $alfa = $this->alfa();
        $this->submit($alfa);
        $alfa->update(['status_kehadiran' => 'izin']);
        $service->reconcile();
        $this->assertSame('invalid', AttendanceCorrection::where('attendance_id', $alfa->id)->value('status'));

        $second = $this->alfa('2025-06-02');
        $this->submit($second);
        $this->decide($this->admin, AttendanceCorrection::where('attendance_id', $second->id)->firstOrFail(), 'approved');
        $this->assertSame(2, $service->quota($this->teacher->id)['available']);
        $this->actingAs($this->admin)->post(route('corrections.reset-quota'))->assertSessionHasNoErrors();
        $this->assertSame(3, $service->quota($this->teacher->id)['available']);

        $this->actingAs($this->admin)->post(route('corrections.settings'), ['enabled' => 0, 'quota' => 5])->assertSessionHasNoErrors();
        $this->assertSame(['enabled' => false, 'quota' => 3, 'next_quota' => 5], $service->settings());
        $this->submit($this->alfa('2025-06-04'))->assertSessionHasErrors('correction');
    }

    public function test_recovery_previews_then_commits_and_cancels_as_a_whole(): void
    {
        $alfa = $this->alfa();
        $batch = $this->upload([
            $this->row('2025-06-09', '07:30', '11:30'),
            $this->row('2025-06-03', '07:05', ''),
            $this->row('2025-06-04', '05:00', ''),
            $this->row('2025-06-05', '=1+1', ''),
        ]);
        $this->assertSame(['valid', 'valid', 'invalid', 'invalid'], array_column(json_decode($batch->rows, true), 'state'));
        $this->assertSame('alfa', $alfa->fresh()->status_kehadiran);
        $this->actingAs($this->admin)->get(route('admin.recovery.show', $batch->id))->assertOk()->assertSee('Rumus Excel tidak bisa dipakai.');

        $this->commit($batch->id, [0, 2])->assertSessionHasErrors('recovery');
        $this->commit($batch->id, [0, 1])->assertSessionHasNoErrors();

        $alfa->refresh();
        $this->assertSame(['terlambat', 30, 'manual'], [$alfa->status_kehadiran, $alfa->keterlambatan_menit, $alfa->verification_method]);
        $this->assertSame('hadir_tidak_lengkap', Attendance::where('teacher_id', $this->teacher->id)->where('tanggal', '2025-06-03')->value('status_kehadiran'));
        app(DailyAttendanceStatusService::class)->syncForDate('2025-06-09');
        $this->assertSame('terlambat', $alfa->fresh()->status_kehadiran);

        $this->commit($batch->id, [0])->assertSessionHasErrors('recovery');
        $this->actingAs($this->admin)->get('/admin/recovery')->assertOk()->assertSee('Tersimpan');
        $this->actingAs($this->admin)->post(route('admin.recovery.cancel', $batch->id), ['reason' => 'Salah unggah berkas'])->assertSessionHasNoErrors();
        $this->assertSame(['alfa', null], [$alfa->fresh()->status_kehadiran, $alfa->fresh()->check_in_time]);
        $this->assertFalse(Attendance::where('teacher_id', $this->teacher->id)->where('tanggal', '2025-06-03')->exists());
    }

    public function test_recovery_rejects_changed_data_foreign_batches_and_wrong_files(): void
    {
        $batch = $this->upload([$this->row('2025-06-09', '07:05', '')]);
        $other = $this->user('super_admin');
        $this->actingAs($other)->get(route('admin.recovery.show', $batch->id))->assertNotFound();
        $this->actingAs($other)->post(route('admin.recovery.commit', $batch->id), ['selected' => [0], 'verified' => 1])->assertNotFound();

        Attendance::create(['teacher_id' => $this->teacher->id, 'attendance_session_id' => $this->session->id, 'tanggal' => '2025-06-09', 'status_kehadiran' => 'sakit', 'device_info' => 'manual']);
        $this->commit($batch->id, [0])->assertSessionHasErrors('recovery');

        $this->actingAs($this->admin)->post('/admin/recovery', [
            'file' => $this->workbook([['Salah', 'judul']], headers: false),
            'start_date' => '2025-06-01', 'end_date' => '2025-06-10', 'reason' => 'Aplikasi sempat mati',
        ])->assertSessionHasErrors('file');
        $this->actingAs($this->admin)->post('/admin/recovery', [
            'file' => $this->workbook([$this->row('2025-06-09', '07:05', '')]),
            'start_date' => '2025-05-01', 'end_date' => '2025-06-10', 'reason' => 'Aplikasi sempat mati',
        ])->assertSessionHasErrors('end_date');
        $this->actingAs($this->teacher->user)->get('/admin/recovery')->assertForbidden();
    }

    public function test_recovery_template_lists_assigned_sessions_as_text(): void
    {
        $this->teacher->update(['nama_lengkap' => '=HYPERLINK("x")']);
        $sheet = app(AttendanceRecoveryService::class)->template()->getSheetByName('Pemulihan');
        $rows = collect($sheet->toArray());

        $this->assertSame(AttendanceRecoveryService::HEADERS, $rows->first());
        $this->assertSame($this->session->nama_sesi, $rows->firstWhere(1, '=HYPERLINK("x")')[4]);
        $this->actingAs($this->admin)->get(route('admin.recovery.template'))->assertOk();
    }

    public function test_maintenance_blocks_everyone_but_super_admin_and_delays_automatic_alfa(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-06-10 06:00:00', config('app.timezone')));
        $this->actingAs($this->teacher->user)->post(route('admin.maintenance.start'), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.maintenance.start'), ['reason' => 'Pindah server sebentar'])->assertSessionHasNoErrors();

        $this->actingAs($this->teacher->user)->get('/attendance')->assertStatus(503)->assertSee('Pindah server sebentar')->assertHeader('Retry-After', '300');
        $this->actingAs($this->teacher->user)->getJson('/dashboard')->assertStatus(503)->assertJsonMissing(['reason' => 'Pindah server sebentar']);
        $this->actingAs($this->admin)->get('/dashboard')->assertOk();
        auth()->logout();
        $this->get('/login')->assertOk();

        // Batas absen masuk dan pulang lewat selama maintenance.
        Carbon::setTestNow(Carbon::parse('2025-06-10 13:00:00', config('app.timezone')));
        $this->artisan('attendance:sync-status')->assertSuccessful();
        $this->assertFalse(Attendance::where('teacher_id', $this->teacher->id)->exists());

        $this->actingAs($this->admin)->post(route('admin.maintenance.end'))->assertSessionHasNoErrors();
        $this->actingAs($this->teacher->user)->get('/attendance')->assertOk();
        $this->artisan('attendance:sync-status')->assertSuccessful();

        $this->assertFalse(Attendance::where('teacher_id', $this->teacher->id)->where('tanggal', '2025-06-10')->where('status_kehadiran', 'alfa')->exists());
        $this->assertTrue(Attendance::where('teacher_id', $this->teacher->id)->where('tanggal', '2025-06-09')->where('status_kehadiran', 'alfa')->exists());
        $review = DB::table('maintenance_reviews')->where('teacher_id', $this->teacher->id)->sole();
        $this->assertNotNull(DB::table('maintenance_periods')->value('reconciled_at'));
        $this->actingAs($this->admin)->get('/admin/maintenance')->assertOk()->assertSee($this->teacher->nama_lengkap);
        $this->actingAs($this->admin)->post(route('admin.maintenance.resolve', $review->id), ['resolution' => 'Memang tidak hadir'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('maintenance_reviews')->where('id', $review->id)->value('resolved_at'));
    }

    public function test_announcement_is_shown_until_the_current_version_is_read(): void
    {
        $data = ['title' => 'Rapat Jumat', 'body' => 'Mulai pukul 13.00', 'roles' => ['guru'], 'status' => 'aktif'];
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $data)->assertSessionHasNoErrors();
        $item = Announcement::where('title', 'Rapat Jumat')->firstOrFail();
        $user = $this->teacher->user;
        $mustRead = 'name="versions['.$item->id.']"';

        $this->actingAs($user)->get('/attendance')->assertSee('Mulai pukul 13.00')->assertSee($mustRead, false);
        $this->actingAs($this->user('kepala_sekolah'))->get('/dashboard')->assertDontSee('Mulai pukul 13.00');
        $this->actingAs($user)->post('/announcements/accept', ['versions' => [$item->id => 1]])->assertSessionHasErrors('accepted');
        $this->actingAs($user)->post('/announcements/accept', ['accepted' => 1, 'versions' => [$item->id => 9]]);
        $this->assertDatabaseMissing('announcement_receipts', ['announcement_id' => $item->id]);
        $this->actingAs($user)->post('/announcements/accept', ['accepted' => 1, 'versions' => [$item->id => 1]]);
        $this->actingAs($user)->get('/attendance')->assertDontSee($mustRead, false)->assertSee('Lihat pengumuman');
        $this->actingAs($this->admin)->get('/admin/announcements')->assertOk()->assertSee('1 orang');

        $this->actingAs($this->admin)->put(route('admin.announcements.update', $item), ['body' => 'Mulai pukul 14.00'] + $data)->assertSessionHasNoErrors();
        $this->actingAs($user)->get('/attendance')->assertSee($mustRead, false);
        $this->actingAs($this->admin)->patch(route('admin.announcements.toggle', $item));
        $this->actingAs($user)->get('/attendance')->assertDontSee('Mulai pukul 14.00');

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), ['link_url' => 'javascript:alert(1)'] + $data)->assertSessionHasErrors('link_url');
        $this->actingAs($user)->get('/admin/announcements')->assertForbidden();
    }

    public function test_bulk_schedule_changes_only_the_chosen_session_and_days(): void
    {
        $evening = $this->makeSession('Sore', '15:00:00', '17:00:00');
        $legacy = Teacher::create(['user_id' => $this->user('guru')->id, 'nama_lengkap' => 'Guru lama']);
        $legacy->attendanceSessions()->attach($this->session->id, ['is_primary' => true]);
        $kept = $this->teacher->schedules()->where('hari', 'senin')->value('id');

        $this->bulk('add', $evening, ['senin'], [$this->teacher, $legacy])->assertSessionHasNoErrors();
        $this->assertSame(8, $legacy->schedules()->count());
        $this->assertSame($kept, $this->teacher->schedules()->where('hari', 'senin')->where('attendance_session_id', $this->session->id)->value('id'));
        $this->assertEqualsCanonicalizing([$this->session->id, $evening->id], $this->teacher->attendanceSessions()->pluck('attendance_sessions.id')->all());

        $this->bulk('remove', $evening, ['senin'], [$this->teacher])->assertSessionHasNoErrors();
        $this->assertSame([$this->session->id], $this->teacher->attendanceSessions()->pluck('attendance_sessions.id')->all());

        // Minggu malam sampai Senin pagi beririsan dengan sesi pagi hari Senin.
        $night = $this->makeSession('Malam', '22:00:00', '08:00:00');
        $this->bulk('add', $night, ['minggu'], [$this->teacher, $legacy])->assertSessionHasErrors('teacher_ids');
        $this->assertFalse(WorkSchedule::where('attendance_session_id', $night->id)->exists());
        $this->actingAs($this->teacher->user)->post(route('admin.work-schedules.bulk'), [])->assertForbidden();
    }

    public function test_only_super_admin_can_download_the_login_qr_code(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/teachers/export/qr-code')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([1080, 1080], array_slice(getimagesizefromstring($response->streamedContent()), 0, 2));
        $this->actingAs($this->teacher->user)->get('/admin/teachers/export/qr-code')->assertForbidden();
    }

    private function submit(Attendance $attendance)
    {
        return $this->actingAs($this->teacher->user)->post(route('corrections.store'), [
            'attendance_id' => $attendance->id, 'reason' => 'HP mati saat jam masuk', 'confirmed' => 1,
        ]);
    }

    private function decide(User $actor, AttendanceCorrection $correction, string $action, ?string $reason = null)
    {
        return $this->actingAs($actor)->post(route('corrections.decide', $correction), compact('action', 'reason'));
    }

    private function row(string $date, string $in, string $out): array
    {
        return [$this->teacher->id, $this->teacher->nama_lengkap, $date, $this->session->id, $this->session->nama_sesi, $in, $out];
    }

    private function upload(array $rows): object
    {
        $this->actingAs($this->admin)->post('/admin/recovery', [
            'file' => $this->workbook($rows),
            'start_date' => '2025-06-01', 'end_date' => '2025-06-10', 'reason' => 'Aplikasi sempat mati',
        ])->assertSessionHasNoErrors();

        return DB::table('attendance_recovery_batches')->where('actor_id', $this->admin->id)->latest('id')->first();
    }

    private function commit(int $batchId, array $selected)
    {
        return $this->actingAs($this->admin)->post(route('admin.recovery.commit', $batchId), ['selected' => $selected, 'verified' => 1]);
    }

    private function workbook(array $rows, bool $headers = true): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Pemulihan')->fromArray($headers ? [AttendanceRecoveryService::HEADERS, ...$rows] : $rows);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'pemulihan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function bulk(string $action, AttendanceSession $session, array $days, array $teachers)
    {
        return $this->actingAs($this->admin)->post(route('admin.work-schedules.bulk'), [
            'action' => $action, 'attendance_session_id' => $session->id, 'days' => $days, 'teacher_ids' => array_column($teachers, 'id'),
        ]);
    }

    private function alfa(string $date = '2025-06-09', ?Teacher $teacher = null): Attendance
    {
        return Attendance::create([
            'teacher_id' => ($teacher ?? $this->teacher)->id,
            'attendance_session_id' => $this->session->id,
            'tanggal' => $date,
            'status_kehadiran' => 'alfa',
            'device_info' => 'system-auto-status',
        ]);
    }

    private function makeSession(string $name, string $start, string $end): AttendanceSession
    {
        return AttendanceSession::create([
            'nama_sesi' => $name.' '.uniqid(),
            'jam_masuk' => $start,
            'jam_pulang' => $end,
            'toleransi_terlambat' => 15,
            'batas_check_in_mulai' => Carbon::parse($start)->subHour()->format('H:i:s'),
            'batas_check_in_selesai' => Carbon::parse($start)->addHours(2)->format('H:i:s'),
            'batas_check_out_mulai' => Carbon::parse($end)->subHour()->format('H:i:s'),
            'batas_check_out_selesai' => Carbon::parse($end)->addMinutes(30)->format('H:i:s'),
            'status' => 'aktif',
        ]);
    }

    private function makeTeacher(array $sessions): Teacher
    {
        $teacher = Teacher::create(['user_id' => $this->user('guru')->id, 'nama_lengkap' => 'Guru '.uniqid()]);
        foreach ($sessions as $session) {
            $teacher->attendanceSessions()->attach($session->id, ['is_primary' => true]);
            foreach (['senin', 'selasa', 'rabu', 'kamis', 'jumat'] as $day) {
                WorkSchedule::create([
                    'teacher_id' => $teacher->id, 'attendance_session_id' => $session->id, 'hari' => $day,
                    'jam_masuk' => $session->jam_masuk, 'jam_pulang' => $session->jam_pulang, 'toleransi_terlambat' => 15, 'status' => 'aktif',
                ])->forceFill(['created_at' => '2025-05-01 00:00:00'])->save();
            }
        }

        return $teacher;
    }

    private function user(string $role): User
    {
        $user = User::create(['username' => uniqid('uji_', true), 'name' => 'Uji '.uniqid(), 'email' => uniqid('uji_', true).'@example.test', 'password' => Hash::make('password')]);
        $user->forceFill(['role' => $role, 'status' => 'aktif', 'created_at' => '2025-05-01 00:00:00'])->save();

        return $user;
    }
}
