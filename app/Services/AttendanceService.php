<?php

namespace App\Services;

use App\Exceptions\FaceVerificationException;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\BiometricLivenessChallenge;
use App\Models\SchoolLocation;
use App\Models\Teacher;
use App\Models\TeacherFaceEnrollment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/*
|--------------------------------------------------------------------------
| AttendanceService
|--------------------------------------------------------------------------
|
| Satu alur untuk dua cara absen, dipilih lewat FACE_VERIFICATION_ENABLED:
|
|   - true  : lokasi, pencocokan wajah, dan liveness via FastAPI
|   - false : lokasi dan foto muka saja
|
| Perbedaannya hanya ada di verifyFace() dan verificationMethod().
|
*/
class AttendanceService
{
    public function __construct(
        private GeoFenceService $geo,
        private FaceVerificationService $face,
        private BiometricLivenessChallengeService $challenges,
        private AttendanceWindowService $windowService,
        private DailyAttendanceStatusService $statusService,
        private TemporaryLeaveAttendancePolicy $temporaryLeavePolicy,
        private WorkScheduleResolver $scheduleResolver,
    ) {}

    public function checkIn(Teacher $teacher, array $data): array
    {
        $now = now(config('app.timezone'));
        $context = $this->resolveSessionContext($teacher, $data['attendance_session_id'] ?? null, $now, 'check_in');
        $session = $context['session'] ?? null;

        if (! $session) {
            return $this->fail('Sesi ini bukan jadwal Anda. Muat ulang halaman, lalu coba lagi.');
        }

        $attendanceDate = $context['date'];
        $today = $attendanceDate->toDateString();
        $blockReason = $this->resolveAttendanceBlock($teacher, $today);

        if ($blockReason) {
            return $this->fail($blockReason);
        }

        $location = SchoolLocation::where('status', 'aktif')->first();

        if (! $location) {
            return $this->fail('Admin belum mengatur lokasi sekolah, jadi Anda belum bisa absen.');
        }

        $gpsResult = $this->validateGps($data, $location);

        if (! $gpsResult['ok']) {
            return $gpsResult;
        }

        $grace = $this->temporaryLeavePolicy->resolve($teacher, $session, $today, $now);
        $isGraceActive = (bool) ($grace['is_grace_active'] ?? false);

        if (! $this->windowService->isCheckInOpen($session, $now, $attendanceDate) && ! $isGraceActive) {
            return $this->fail(
                'Absen masuk '.$session->nama_sesi.' hanya dibuka pukul '.
                substr($session->batas_check_in_mulai, 0, 5).' - '.
                substr($session->batas_check_in_selesai, 0, 5).'.'
            );
        }

        $alreadyCheckedIn = Attendance::where('teacher_id', $teacher->id)
            ->where('attendance_session_id', $session->id)
            ->whereDate('tanggal', $today)
            ->whereNotNull('check_in_time')
            ->exists();

        if ($alreadyCheckedIn) {
            return $this->fail('Anda sudah absen masuk '.$session->nama_sesi.'.');
        }

        try {
            $verification = $this->verifyFace($teacher, $data, $session, BiometricLivenessChallenge::PURPOSE_CHECK_IN);
        } catch (FaceVerificationException $exception) {
            return $this->fail(
                $exception->getMessage(),
                $exception->reason,
                'biometric',
                $exception->retryable,
            );
        } catch (RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 'verification_failed', 'biometric');
        }

        if (! $verification['ok']) {
            return $verification;
        }

        [$statusKehadiran, $keterlambatanMenit] = $this->windowService->lateness($session, $now, $attendanceDate, $isGraceActive);

        $schedule = $this->scheduleResolver->scheduleForSession($teacher, $session, $today);
        $photo = null;

        try {
            $saved = DB::transaction(function () use (
                $teacher, $session, $today, $schedule, $now, $data, $verification,
                $statusKehadiran, $keterlambatanMenit, $grace, &$photo
            ): bool {
                Teacher::whereKey($teacher->id)->lockForUpdate()->firstOrFail();

                $attendance = Attendance::where('teacher_id', $teacher->id)
                    ->where('attendance_session_id', $session->id)
                    ->where('tanggal', $today)
                    ->lockForUpdate()
                    ->first();

                if ($attendance?->check_in_time) {
                    return false;
                }

                $photo = $this->persistFacePhoto($verification['audit_image'] ?? null);

                $leaveStatuses = ['izin', 'sakit', 'cuti', 'tugas_luar'];
                $finalStatus = $attendance && in_array($attendance->status_kehadiran, $leaveStatuses, true)
                    ? $attendance->status_kehadiran
                    : $statusKehadiran;

                $payload = array_merge([
                    'work_schedule_id' => $schedule?->id,
                    'temporary_leave_request_id' => $grace['leave']->id ?? null,
                    'tanggal' => $today,
                    'check_in_time' => $now,
                    'check_in_latitude' => $data['latitude'],
                    'check_in_longitude' => $data['longitude'],
                    'check_in_face_photo' => $photo,
                    'verification_method' => $this->verificationMethod(),
                    'status_kehadiran' => $finalStatus,
                    'keterlambatan_menit' => $finalStatus === $statusKehadiran ? $keterlambatanMenit : 0,
                    'device_info' => request()->userAgent(),
                ], $this->checkInVerificationColumns($verification));

                if ($attendance) {
                    $attendance->update($payload);
                } else {
                    Attendance::create(array_merge($payload, [
                        'teacher_id' => $teacher->id,
                        'attendance_session_id' => $session->id,
                    ]));
                }

                return true;
            });
        } catch (Throwable $exception) {
            $this->discardPhoto($photo);
            report($exception);

            return $this->fail('Absen masuk belum tersimpan. Coba lagi.');
        }

        if (! $saved) {
            return $this->fail('Anda sudah absen masuk '.$session->nama_sesi.'.');
        }

        if ($isGraceActive) {
            return $this->ok(
                'Absen masuk '.$session->nama_sesi.' tersimpan. Anda tidak dihitung terlambat karena izin sementaranya disetujui.',
                $this->biometricSuccess()
            );
        }

        if ($statusKehadiran === 'terlambat') {
            return $this->ok(
                'Absen masuk '.$session->nama_sesi.' tersimpan. Anda terlambat '.$keterlambatanMenit.' menit.',
                $this->biometricSuccess()
            );
        }

        return $this->ok(
            'Absen masuk '.$session->nama_sesi.' tersimpan. Anda tepat waktu.',
            $this->biometricSuccess()
        );
    }

    public function checkOut(Teacher $teacher, array $data): array
    {
        $now = now(config('app.timezone'));
        $context = $this->resolveSessionContext($teacher, $data['attendance_session_id'] ?? null, $now, 'check_out');
        $session = $context['session'] ?? null;

        if (! $session) {
            return $this->fail('Sesi ini bukan jadwal Anda. Muat ulang halaman, lalu coba lagi.');
        }

        $attendanceDate = $context['date'];
        $today = $attendanceDate->toDateString();
        $blockReason = $this->resolveAttendanceBlock($teacher, $today);

        if ($blockReason) {
            return $this->fail($blockReason);
        }

        $location = SchoolLocation::where('status', 'aktif')->first();

        if (! $location) {
            return $this->fail('Admin belum mengatur lokasi sekolah, jadi Anda belum bisa absen.');
        }

        $gpsResult = $this->validateGps($data, $location, 'Absen pulang');

        if (! $gpsResult['ok']) {
            return $gpsResult;
        }

        if (! $this->windowService->isCheckOutOpen($session, $now, $attendanceDate)) {
            return $this->fail(
                'Absen pulang '.$session->nama_sesi.' hanya dibuka pukul '.
                substr($session->batas_check_out_mulai, 0, 5).' - '.
                substr($session->batas_check_out_selesai, 0, 5).'.'
            );
        }

        $attendance = Attendance::where('teacher_id', $teacher->id)
            ->where('attendance_session_id', $session->id)
            ->whereDate('tanggal', $today)
            ->first();

        if (! $attendance || ! $attendance->check_in_time) {
            return $this->fail('Anda belum absen masuk '.$session->nama_sesi.'.');
        }

        if ($attendance->check_out_time) {
            return $this->fail('Anda sudah absen pulang '.$session->nama_sesi.'.');
        }

        try {
            $verification = $this->verifyFace($teacher, $data, $session, BiometricLivenessChallenge::PURPOSE_CHECK_OUT);
        } catch (FaceVerificationException $exception) {
            return $this->fail(
                $exception->getMessage(),
                $exception->reason,
                'biometric',
                $exception->retryable,
            );
        } catch (RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 'verification_failed', 'biometric');
        }

        if (! $verification['ok']) {
            return $verification;
        }

        $photo = null;

        try {
            $saved = DB::transaction(function () use ($teacher, $session, $today, $now, $data, $verification, &$photo): bool {
                Teacher::whereKey($teacher->id)->lockForUpdate()->firstOrFail();

                $attendance = Attendance::where('teacher_id', $teacher->id)
                    ->where('attendance_session_id', $session->id)
                    ->where('tanggal', $today)
                    ->lockForUpdate()
                    ->first();

                if (! $attendance?->check_in_time || $attendance->check_out_time) {
                    return false;
                }

                $photo = $this->persistFacePhoto($verification['audit_image'] ?? null);

                $attendance->update(array_merge([
                    'check_out_time' => $now,
                    'check_out_latitude' => $data['latitude'],
                    'check_out_longitude' => $data['longitude'],
                    'check_out_face_photo' => $photo,
                    'verification_method' => $this->verificationMethod(),
                ], $this->checkOutVerificationColumns($verification)));

                return true;
            });
        } catch (Throwable $exception) {
            $this->discardPhoto($photo);
            report($exception);

            return $this->fail('Absen pulang belum tersimpan. Coba lagi.');
        }

        if (! $saved) {
            return $this->fail('Data absennya baru saja berubah. Muat ulang halaman, lalu coba lagi.');
        }

        return $this->ok(
            'Absen pulang '.$session->nama_sesi.' tersimpan. Hati-hati di jalan.',
            $this->biometricSuccess()
        );
    }

    private function verifyFace(Teacher $teacher, array $data, AttendanceSession $session, string $purpose): array
    {
        if (! config('biometrics.verification_enabled')) {
            if (! $this->face->isValidImage($data['face_image'])) {
                return $this->fail('Fotonya tidak terbaca. Pastikan kamera menyala, lalu coba lagi.', 'invalid_image', 'biometric', true);
            }

            return ['ok' => true, 'message' => '', 'audit_image' => $data['face_image']];
        }

        if (! $teacher->faceEnrollment) {
            return $this->fail(
                'Wajah Anda belum terdaftar. Daftarkan dulu di halaman Akun.',
                'face_not_enrolled',
                'biometric',
            );
        }

        $frames = array_values($data['liveness_frames']);
        $challenge = $this->challenges->begin($teacher->user, $teacher, $data['liveness_challenge_id'], $purpose, $session->id);

        try {
            $result = $this->face->verifyLiveness($frames, $teacher->faceEnrollment, $challenge);
        } catch (FaceVerificationException $exception) {
            $this->challenges->markFailed($challenge, $exception->reason);

            throw $exception;
        }

        if (! $result['matched']) {
            $this->challenges->markFailed($challenge, 'face_mismatch');

            return $this->fail(
                'Wajahnya belum cocok dengan yang terdaftar. Lihat lurus ke kamera, lalu coba lagi.',
                'face_mismatch',
                'biometric',
                true,
            );
        }

        $this->challenges->markPassed($challenge);

        return [
            'ok' => true,
            'message' => '',
            'distance' => $result['distance'],
            'liveness_challenge_id' => $challenge->id,
            'audit_image' => $frames[$result['audit_frame_index']] ?? $frames[0],
        ];
    }

    private function persistFacePhoto(mixed $faceImage): ?string
    {
        return $this->face->saveBase64Image($faceImage, 'attendance_faces');
    }

    private function verificationMethod(): string
    {
        return config('biometrics.verification_enabled') ? 'face_liveness_fastapi' : 'face';
    }

    private function checkInVerificationColumns(array $verification): array
    {
        return [
            'check_in_face_match_score' => $verification['distance'] ?? null,
            'check_in_liveness_challenge_id' => $verification['liveness_challenge_id'] ?? null,
        ];
    }

    private function checkOutVerificationColumns(array $verification): array
    {
        return [
            'check_out_face_match_score' => $verification['distance'] ?? null,
            'check_out_liveness_challenge_id' => $verification['liveness_challenge_id'] ?? null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Logic bersama — wajib identik di kedua project
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{session: AttendanceSession, date: Carbon}|null
     */
    private function resolveSessionContext(
        Teacher $teacher,
        mixed $sessionId,
        Carbon $now,
        string $action
    ): ?array {
        if ($sessionId === null) {
            return null;
        }

        $session = AttendanceSession::query()
            ->whereKey((int) $sessionId)
            ->where('status', 'aktif')
            ->first();

        if (! $session) {
            return null;
        }

        $contexts = collect($this->windowService->candidateAttendanceDates($session, $now))
            ->filter(fn (Carbon $date) => $this->scheduleResolver
                ->sessionsForDate($teacher, $date)
                ->contains('id', $session->id))
            ->map(fn (Carbon $date) => ['session' => $session, 'date' => $date])
            ->values();

        $active = $contexts->first(function (array $context) use ($session, $now, $action): bool {
            return $action === 'check_out'
                ? $this->windowService->isCheckOutOpen($session, $now, $context['date'])
                : $this->windowService->isCheckInOpen($session, $now, $context['date']);
        });

        return $active ?? $contexts->first();
    }

    private function resolveAttendanceBlock(Teacher $teacher, string $date): ?string
    {
        $sessions = $this->scheduleResolver->sessionsForDate($teacher, $date);

        return $this->statusService->attendanceBlockMessage(
            $teacher,
            $date,
            null,
            $this->scheduleResolver->hasAnySchedule($teacher),
            $sessions->isNotEmpty()
        );
    }

    private function validateGps(array $data, SchoolLocation $location, string $label = 'Absen masuk'): array
    {
        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;

        if ($latitude === null || $longitude === null) {
            return $this->fail('Lokasi Anda belum terbaca. Nyalakan GPS, lalu coba lagi.');
        }

        $gpsAccuracy = (float) ($data['accuracy'] ?? 0);

        if ($gpsAccuracy < 0) {
            return $this->fail('Lokasi Anda belum terbaca dengan benar. Coba lagi.');
        }

        $maxGpsAccuracy = $this->maxGpsAccuracy($location);

        if ($gpsAccuracy > $maxGpsAccuracy) {
            return $this->fail(
                $label.' belum bisa, karena GPS masih meleset sekitar '.round($gpsAccuracy).' meter. '.
                'Batasnya '.round($maxGpsAccuracy).' meter. '.
                'Pindah ke tempat terbuka, tunggu sebentar, lalu coba lagi.'
            );
        }

        $distance = $this->geo->distanceInMeters(
            (float) $latitude,
            (float) $longitude,
            (float) $location->latitude,
            (float) $location->longitude
        );

        /*
        | Akurasi GPS TIDAK boleh memperlebar radius sekolah. Menambahkan
        | toleransi akurasi ke radius memperbesar amplop false-accept menjadi
        | (radius + akurasi), sehingga absensi dari luar area bisa lolos.
        | Akurasi hanya dipakai sebagai gerbang kualitas di atas.
        */
        if ($distance > (float) $location->radius_meter) {
            return $this->fail(
                $label.' belum bisa, karena Anda sekitar '.round($distance).' meter dari sekolah. '.
                'Absen hanya bisa dalam jarak '.$location->radius_meter.' meter.'
            );
        }

        return ['ok' => true, 'message' => ''];
    }

    private function maxGpsAccuracy(SchoolLocation $location): float
    {
        // Nilai per-lokasi menang bila diisi admin; jika tidak, pakai config.
        $perLocation = $location->max_gps_accuracy ?? null;

        if ($perLocation !== null && (float) $perLocation > 0) {
            return (float) $perLocation;
        }

        return (float) config('attendance.max_gps_accuracy_meters', 100);
    }

    private function discardPhoto(?string $photo): void
    {
        if ($photo) {
            Storage::disk('local')->delete($photo);
        }
    }

    private function biometricSuccess(): array
    {
        if (! config('biometrics.verification_enabled')) {
            return [];
        }

        return [
            'biometric' => [
                'verified' => true,
                'method' => $this->verificationMethod(),
                'model_version' => TeacherFaceEnrollment::MODEL_VERSION,
            ],
        ];
    }

    private function ok(string $message, array $extra = []): array
    {
        return array_merge(['ok' => true, 'message' => $message], $extra);
    }

    private function fail(
        string $message,
        ?string $code = null,
        ?string $stage = null,
        bool $retryable = false,
    ): array {
        return array_filter([
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'stage' => $stage,
            'retryable' => $retryable,
        ], fn ($value) => $value !== null);
    }
}
