<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\BiometricLivenessChallenge;
use App\Models\SchoolLocation;
use App\Models\Teacher;
use App\Models\TeacherFaceEnrollment;
use App\Models\User;
use App\Services\DailyAttendanceStatusService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithLiveness;
use Tests\TestCase;

class AttendanceStatusTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithLiveness;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_check_in_rejects_low_gps_accuracy(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        SchoolLocation::create([
            'nama_lokasi' => 'Sekolah Test',
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'radius_meter' => 150,
            'status' => 'aktif',
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 250,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ]);

        $response->assertSessionHas('error');

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
        ]);
    }

    public function test_check_in_requires_valid_gps_evidence(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -91,
                'longitude' => 181,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHasErrors(['latitude', 'longitude', 'accuracy']);

        Http::assertNothingSent();
        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
        ]);
    }

    public function test_check_in_requires_liveness_frames(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();
        Http::fake();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
            ])
            ->assertSessionHasErrors(['liveness_challenge_id', 'liveness_frames']);

        Http::assertNothingSent();
        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
        ]);
    }

    public function test_gps_accuracy_does_not_expand_school_radius(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->fakeFaceVerification(true, 0.2);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        SchoolLocation::where('status', 'aktif')->update(['status' => 'nonaktif']);
        SchoolLocation::create([
            'nama_lokasi' => 'Sekolah Radius Ketat',
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'radius_meter' => 50,
            'max_gps_accuracy' => 100,
            'status' => 'aktif',
        ]);

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.19950000,
                'longitude' => 106.81666600,
                'accuracy' => 100,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
        ]);
    }

    public function test_attendance_post_rejects_wrong_role_and_inactive_user(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));

        $admin = User::create([
            'username' => uniqid('admin_', true),
            'name' => 'Admin Test',
            'email' => uniqid('admin_', true).'@example.test',
            'password' => Hash::make('password'),
        ]);
        $admin->forceFill(['role' => 'super_admin', 'status' => 'aktif'])->save();

        $this->actingAs($admin)
            ->post(route('attendance.checkin'))
            ->assertForbidden();

        [$teacher, $inactiveUser] = $this->createTeacherUser();
        $inactiveUser->forceFill(['status' => 'nonaktif'])->save();

        $this->actingAs($inactiveUser)
            ->post(route('attendance.checkin'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Akun Anda sudah dinonaktifkan. Hubungi admin sekolah.');

        $this->assertGuest();
        $this->assertDatabaseMissing('attendances', ['teacher_id' => $teacher->id]);
    }

    public function test_duplicate_check_in_is_rejected_before_face_verification(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();
        Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
            'check_in_time' => Carbon::parse('2026-06-30 06:55:00', 'Asia/Jakarta'),
            'verification_method' => 'face',
            'status_kehadiran' => 'hadir',
            'keterlambatan_menit' => 0,
        ]);
        Http::fake();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error', 'Anda sudah absen masuk '.$session->nama_sesi.'.');

        Http::assertNothingSent();
        $this->assertSame(1, Attendance::where('teacher_id', $teacher->id)->count());
    }

    public function test_check_in_success_stores_attendance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->fakeFaceVerification(true, 0.2345);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        $this->activateOnlyTestLocation();

        $response = $this
            ->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ]);

        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');

        $attendance = Attendance::where('teacher_id', $teacher->id)
            ->where('attendance_session_id', $session->id)
            ->whereDate('tanggal', '2026-06-30')
            ->first();

        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->check_in_time);
        $this->assertSame('hadir', $attendance->status_kehadiran);
        $this->assertSame('face_liveness_fastapi', $attendance->verification_method);
        $this->assertEquals(0.2345, $attendance->check_in_face_match_score);
        $this->assertDatabaseHas('biometric_liveness_challenges', [
            'id' => $attendance->check_in_liveness_challenge_id,
            'teacher_id' => $teacher->id,
            'status' => BiometricLivenessChallenge::STATUS_PASSED,
        ]);
        Http::assertSent(fn ($request) => $request->url() === config('services.face.url').'/api/v1/faces/liveness/verify'
            && $request->hasHeader('X-API-Key')
            && count($request['embedding']) === TeacherFaceEnrollment::EMBEDDING_DIMENSIONS
            && count($request['frames']) === 4);
    }

    public function test_basic_mode_checks_in_and_out_with_photo_and_location_only(): void
    {
        config()->set('biometrics.verification_enabled', false);
        Storage::fake('local');
        Http::fake();
        [$teacher, $user] = $this->createTeacherUser();
        $teacher->faceEnrollment()->delete();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();
        $payload = [
            'attendance_session_id' => $session->id,
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'accuracy' => 15,
            'face_image' => $this->validFaceImage(),
        ];
        $this->actingAs($user);

        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        $this->postJson(route('attendance.checkin'), ['face_image' => null] + $payload)->assertJsonValidationErrors('face_image');
        $this->postJson(route('attendance.checkin'), ['face_image' => 'bukan gambar'] + $payload)->assertJsonPath('code', 'invalid_image');
        $this->postJson(route('attendance.checkin'), ['latitude' => -6.3] + $payload)->assertUnprocessable();
        $this->assertDatabaseMissing('attendances', ['teacher_id' => $teacher->id]);
        $this->postJson(route('attendance.checkin'), $payload)->assertOk()->assertJsonMissingPath('biometric');

        Carbon::setTestNow(Carbon::parse('2026-06-30 12:30:00', 'Asia/Jakarta'));
        $this->postJson(route('attendance.checkout'), $payload)->assertOk();

        $attendance = Attendance::where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame('face', $attendance->verification_method);
        $this->assertNull($attendance->check_in_face_match_score);
        Storage::disk('local')->assertExists([$attendance->check_in_face_photo, $attendance->check_out_face_photo]);
        Http::assertNothingSent();
    }

    public function test_pages_and_endpoints_follow_the_selected_mode(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->actingAs($user);

        $this->get(route('attendance.index'))->assertSee('js/liveness.js')->assertSee('biometric-readiness');
        $this->get(route('profile.edit'))->assertSee('id="wajah"', false);

        config()->set('biometrics.verification_enabled', false);
        $teacher->faceEnrollment()->delete();

        $this->get(route('attendance.index'))
            ->assertSee('class="attendance-video"', false)
            ->assertDontSee('js/liveness.js')
            ->assertDontSee('biometric-readiness')
            ->assertDontSee('Daftarkan wajah');
        $this->get(route('profile.edit'))->assertDontSee('id="wajah"', false);
        $this->getJson(route('biometric.status'))->assertNotFound();
        $this->postJson(route('biometric.liveness.challenges.store'), ['purpose' => 'enrollment'])->assertNotFound();
        $this->postJson(route('profile.face-enrollment.store'))->assertNotFound();
    }

    public function test_full_mode_rejects_photo_only_and_reused_or_foreign_challenges(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->fakeFaceVerification(false, 0.9);
        [$teacher, $user] = $this->createTeacherUser();
        [$otherTeacher, $otherUser] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();
        $base = [
            'attendance_session_id' => $session->id,
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'accuracy' => 15,
        ];
        $this->actingAs($user);

        $this->postJson(route('attendance.checkin'), $base + ['face_image' => $this->validFaceImage()])
            ->assertJsonValidationErrors(['liveness_challenge_id', 'liveness_frames']);

        $foreign = $this->livenessPayload($otherUser, $otherTeacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id);
        $this->postJson(route('attendance.checkin'), $base + $foreign)->assertJsonPath('code', 'liveness_wrong_context');

        $checkOut = $this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_OUT, $session->id);
        $this->postJson(route('attendance.checkin'), $base + $checkOut)->assertJsonPath('code', 'liveness_wrong_context');

        $own = $this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id);
        $this->postJson(route('attendance.checkin'), $base + $own)->assertJsonPath('code', 'face_mismatch');
        $this->postJson(route('attendance.checkin'), $base + $own)->assertJsonPath('code', 'liveness_challenge_used');

        $this->assertDatabaseMissing('attendances', ['teacher_id' => $teacher->id]);
    }

    public function test_check_out_success_after_check_in(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 12:30:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->fakeFaceVerification(true, 0.1987);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        $this->activateOnlyTestLocation();

        $attendance = Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
            'check_in_time' => Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'),
            'verification_method' => 'face',
            'status_kehadiran' => 'hadir',
            'keterlambatan_menit' => 0,
        ]);

        $response = $this
            ->actingAs($user)
            ->post(route('attendance.checkout'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_OUT, $session->id),
            ]);

        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');

        $attendance->refresh();

        $this->assertNotNull($attendance->check_out_time);
        $this->assertEquals(0.1987, $attendance->check_out_face_match_score);
        $this->assertNotNull($attendance->check_out_liveness_challenge_id);
        $this->assertDatabaseHas('biometric_liveness_challenges', [
            'teacher_id' => $teacher->id,
            'status' => BiometricLivenessChallenge::STATUS_PASSED,
            'purpose' => BiometricLivenessChallenge::PURPOSE_CHECK_OUT,
        ]);
    }

    public function test_check_in_rejects_user_without_face_enrollment(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        [$teacher, $user] = $this->createTeacherUser();
        $teacher->faceEnrollment()->delete();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error', 'Wajah Anda belum terdaftar. Daftarkan dulu di halaman Akun.');
    }

    public function test_check_in_rejects_face_mismatch(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->fakeFaceVerification(false, 0.81);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error', 'Wajahnya belum cocok dengan yang terdaftar. Lihat lurus ke kamera, lalu coba lagi.');

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
        ]);
    }

    public function test_check_in_json_returns_structured_biometric_failure(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        config([
            'services.face.url' => 'http://127.0.0.1:8001',
            'services.face.api_key' => 'test-secret',
        ]);
        Http::fake(['*' => Http::response([
            'matched' => false,
            'distance' => 0.81,
            'audit_frame_index' => 3,
            'liveness' => ['passed' => true],
        ])]);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->postJson(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('code', 'face_mismatch')
            ->assertJsonPath('stage', 'biometric')
            ->assertJsonPath('retryable', true);
    }

    public function test_check_in_rejects_occluded_face_without_saving_attendance_or_photo(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        config([
            'services.face.url' => 'http://127.0.0.1:8001',
            'services.face.api_key' => 'test-secret',
        ]);
        Http::fake([
            '*/api/v1/faces/liveness/verify' => Http::response([
                'detail' => [
                    'code' => 'face_occluded',
                    'message' => 'Mata, hidung, dan mulut harus terlihat jelas tanpa tertutup benda.',
                    'faces_detected' => 1,
                ],
            ], 422),
        ]);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->postJson(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload(
                    $user,
                    $teacher,
                    BiometricLivenessChallenge::PURPOSE_CHECK_IN,
                    $session->id,
                ),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('code', 'face_occluded')
            ->assertJsonPath('stage', 'biometric')
            ->assertJsonPath('retryable', true);

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
        ]);
        $this->assertSame([], Storage::disk('local')->allFiles('attendance_faces'));
    }

    public function test_check_in_rejects_when_face_service_is_unavailable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        config([
            'services.face.url' => 'http://127.0.0.1:8001',
            'services.face.api_key' => 'test-secret',
        ]);
        Http::fake(fn () => Http::failedConnection());

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error', 'Pengenal wajah sedang tidak bisa dipakai. Coba lagi sebentar.');

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
        ]);
    }

    public function test_check_in_reports_face_service_contract_mismatch(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'));
        config([
            'services.face.url' => 'http://127.0.0.1:8001',
            'services.face.api_key' => 'test-secret',
        ]);
        Http::fake(['*' => Http::response([
            'detail' => 'Legacy face endpoint disabled',
        ], 410)]);

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);
        $this->activateOnlyTestLocation();

        $this->actingAs($user)
            ->post(route('attendance.checkin'), [
                'attendance_session_id' => $session->id,
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
                'accuracy' => 15,
                ...$this->livenessPayload($user, $teacher, BiometricLivenessChallenge::PURPOSE_CHECK_IN, $session->id),
            ])
            ->assertSessionHas('error', 'Pengenal wajah belum tersambung dengan benar. Hubungi admin sekolah.');

        $this->assertDatabaseMissing('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
        ]);
    }

    public function test_sync_marks_checked_in_without_checkout_as_incomplete_after_checkout_cutoff(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 18:30:00', 'Asia/Jakarta'));

        [$teacher] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        $attendance = Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
            'check_in_time' => Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'),
            'verification_method' => 'face',
            'status_kehadiran' => 'hadir',
            'keterlambatan_menit' => 0,
        ]);

        app(DailyAttendanceStatusService::class)->syncForDate('2026-06-30');

        $attendance->refresh();

        $this->assertSame('hadir_tidak_lengkap', $attendance->status_kehadiran);
        $this->assertNull($attendance->check_out_time);
    }

    public function test_sync_keeps_checked_in_without_checkout_open_before_checkout_cutoff(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 12:30:00', 'Asia/Jakarta'));

        [$teacher] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        $attendance = Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-30',
            'check_in_time' => Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'),
            'verification_method' => 'face',
            'status_kehadiran' => 'hadir',
            'keterlambatan_menit' => 0,
        ]);

        app(DailyAttendanceStatusService::class)->syncForDate('2026-06-30');

        $attendance->refresh();

        $this->assertSame('hadir', $attendance->status_kehadiran);
        $this->assertNull($attendance->check_out_time);
    }

    public function test_attendance_page_prioritizes_currently_actionable_session(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 13:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $morning = $this->createSession([
            'nama_sesi' => 'Sesi Pagi Terlewat',
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '10:00:00',
            'batas_check_in_mulai' => '06:30:00',
            'batas_check_in_selesai' => '08:00:00',
            'batas_check_out_mulai' => '09:30:00',
            'batas_check_out_selesai' => '10:30:00',
        ]);
        $afternoon = $this->createSession([
            'nama_sesi' => 'Sesi Siang Aktif',
            'jam_masuk' => '13:00:00',
            'jam_pulang' => '16:00:00',
            'batas_check_in_mulai' => '12:30:00',
            'batas_check_in_selesai' => '13:30:00',
            'batas_check_out_mulai' => '15:30:00',
            'batas_check_out_selesai' => '16:30:00',
        ]);
        $teacher->attendanceSessions()->attach([$morning->id, $afternoon->id]);

        $this->actingAs($user)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertViewHas('activeSession', fn ($session) => $session && $session->is($afternoon));
    }

    public function test_attendance_history_distinguishes_face_match_and_legacy_liveness(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 13:00:00', 'Asia/Jakarta'));

        [$teacher, $user] = $this->createTeacherUser();
        $session = $this->createSession();
        $teacher->attendanceSessions()->attach($session->id);

        Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-29',
            'verification_method' => 'face_match_fastapi',
            'status_kehadiran' => 'hadir',
        ]);
        Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-06-28',
            'verification_method' => 'face_liveness_fastapi',
            'status_kehadiran' => 'hadir',
        ]);

        $this->actingAs($user)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertSee('dicek dengan wajah')
            ->assertSee('dicek dengan wajah dan gerakan');
    }

    public function test_sync_marks_each_missed_required_session_as_alfa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 18:30:00', 'Asia/Jakarta'));

        [$teacher] = $this->createTeacherUser();
        $morning = $this->createSession(['nama_sesi' => 'Sesi Pagi']);
        $afternoon = $this->createSession([
            'nama_sesi' => 'Sesi Siang',
            'jam_masuk' => '13:00:00',
            'jam_pulang' => '17:00:00',
            'batas_check_in_mulai' => '12:30:00',
            'batas_check_in_selesai' => '14:00:00',
            'batas_check_out_mulai' => '16:00:00',
            'batas_check_out_selesai' => '18:00:00',
        ]);
        $teacher->attendanceSessions()->attach([$morning->id, $afternoon->id]);

        Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $morning->id,
            'tanggal' => '2026-06-30',
            'check_in_time' => Carbon::parse('2026-06-30 07:00:00', 'Asia/Jakarta'),
            'check_out_time' => Carbon::parse('2026-06-30 12:30:00', 'Asia/Jakarta'),
            'verification_method' => 'face',
            'status_kehadiran' => 'hadir',
            'keterlambatan_menit' => 0,
        ]);

        app(DailyAttendanceStatusService::class)->syncForDate('2026-06-30');

        $this->assertDatabaseHas('attendances', [
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $afternoon->id,
            'tanggal' => '2026-06-30',
            'status_kehadiran' => 'alfa',
            'device_info' => 'system-auto-status',
        ]);

        $missingTeachers = app(DailyAttendanceStatusService::class)
            ->missingAttendanceTeachersForDate('2026-06-30');

        $this->assertTrue($missingTeachers->contains('id', $teacher->id));
    }

    private function activateOnlyTestLocation(): void
    {
        // DB test = DB dev (DatabaseTransactions), bisa sudah ada lokasi aktif
        // lain. Nonaktifkan dulu agar lokasi test yang dipakai controller.
        SchoolLocation::where('status', 'aktif')->update(['status' => 'nonaktif']);

        SchoolLocation::create([
            'nama_lokasi' => 'Sekolah Test',
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'radius_meter' => 150,
            'status' => 'aktif',
        ]);
    }

    private function createSession(array $overrides = []): AttendanceSession
    {
        return AttendanceSession::create(array_merge([
            'nama_sesi' => 'Sesi Test '.uniqid(),
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_terlambat' => 15,
            'batas_check_in_mulai' => '06:30:00',
            'batas_check_in_selesai' => '08:00:00',
            'batas_check_out_mulai' => '12:00:00',
            'batas_check_out_selesai' => '18:00:00',
            'status' => 'aktif',
        ], $overrides));
    }

    private function createTeacherUser(): array
    {
        $user = User::create([
            'username' => uniqid('user_', true),
            'name' => 'Guru Absensi Test',
            'email' => uniqid('attendance_', true).'@example.test',
            'password' => Hash::make('password'),
        ]);

        $user->forceFill(['role' => 'guru', 'status' => 'aktif'])->save();

        $teacher = Teacher::create([
            'user_id' => $user->id,
            'nama_lengkap' => 'Guru Absensi Test '.uniqid(),
            'email' => uniqid('teacher_', true).'@example.test',
        ]);

        TeacherFaceEnrollment::create([
            'teacher_id' => $teacher->id,
            'face_descriptor' => array_fill(0, TeacherFaceEnrollment::EMBEDDING_DIMENSIONS, 0.01),
            'model_version' => TeacherFaceEnrollment::MODEL_VERSION,
            'enrolled_by' => $user->id,
            'enrolled_at' => now(),
        ]);

        return [$teacher, $user];
    }
}
