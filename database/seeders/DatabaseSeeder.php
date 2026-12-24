<?php

namespace Database\Seeders;

use App\Models\AttendanceSession;
use App\Models\SchoolLocation;
use App\Models\Teacher;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/** Data contoh untuk komputer sendiri. Semua akunnya memakai kata sandi "password". */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data contoh tidak boleh diisi di server. Buat akun pertama dengan php artisan admin:create-super.');
        }

        $this->call(AttendanceSessionSeeder::class);

        $this->createUserWithRole('ADM001', 'super_admin');
        $kepalaSekolah = $this->createUserWithRole('KS001', 'kepala_sekolah');
        $guru = $this->createUserWithRole('GURU001', 'guru');

        Teacher::create([
            'user_id' => $kepalaSekolah->id,
            'nama_lengkap' => 'Kepala Sekolah',
            'jabatan' => 'Kepala Sekolah',
        ]);

        $teacher = Teacher::create([
            'user_id' => $guru->id,
            'nama_lengkap' => 'Budi Santoso',
            'jenis_kelamin' => 'L',
            'no_hp' => '08123456789',
            'jabatan' => 'Guru Mapel',
            'mata_pelajaran' => 'Matematika',
        ]);

        $session = AttendanceSession::where('nama_sesi', 'Sesi Pagi')->firstOrFail();
        $teacher->attendanceSessions()->attach($session);

        foreach (['senin', 'selasa', 'rabu', 'kamis', 'jumat'] as $hari) {
            WorkSchedule::create([
                'teacher_id' => $teacher->id,
                'attendance_session_id' => $session->id,
                'hari' => $hari,
                'jam_masuk' => $session->jam_masuk,
                'jam_pulang' => $session->jam_pulang,
                'toleransi_terlambat' => $session->toleransi_terlambat,
            ]);
        }

        SchoolLocation::create([
            'nama_lokasi' => 'Sekolah Utama',
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'radius_meter' => 150,
        ]);
    }

    /**
     * role tidak fillable (anti privilege escalation) sehingga di-set eksplisit.
     */
    private function createUserWithRole(string $username, string $role): User
    {
        $user = new User([
            'username' => $username,
            'password' => Hash::make('password'),
        ]);
        $user->role = $role;
        $user->status = 'aktif';
        $user->save();

        return $user;
    }
}
