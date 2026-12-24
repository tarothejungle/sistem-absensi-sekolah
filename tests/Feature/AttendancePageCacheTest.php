<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\TeacherFaceEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendancePageCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_attendance_page_is_private_and_not_cached(): void
    {
        $user = User::create([
            'username' => 'cache_'.substr(bin2hex(random_bytes(8)), 0, 12),
            'name' => 'Guru Cache Test',
            'email' => 'cache_'.bin2hex(random_bytes(6)).'@example.test',
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['role' => 'guru', 'status' => 'aktif'])->save();
        $teacher = Teacher::create([
            'user_id' => $user->id,
            'nama_lengkap' => 'Guru Cache Test',
            'email' => 'teacher_cache_'.bin2hex(random_bytes(6)).'@example.test',
        ]);
        TeacherFaceEnrollment::create([
            'teacher_id' => $teacher->id,
            'face_descriptor' => array_fill(0, TeacherFaceEnrollment::EMBEDDING_DIMENSIONS, 0.01),
            'model_version' => TeacherFaceEnrollment::MODEL_VERSION,
            'enrolled_by' => $user->id,
            'enrolled_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('attendance.index'));

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        foreach (['private', 'no-store', 'max-age=0', 'must-revalidate'] as $directive) {
            $this->assertStringContainsString($directive, $cacheControl);
        }
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('0', $response->headers->get('Expires'));
        $response->assertSee('releaseVersion', false);
        $response->assertSee('assetRevision', false);
    }
}
