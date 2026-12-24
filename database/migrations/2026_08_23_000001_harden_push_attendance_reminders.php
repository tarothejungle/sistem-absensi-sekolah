<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_attendance_reminders', function (Blueprint $table): void {
            // 1. Buat index sementara untuk menopang foreign key user_id
            $table->index('user_id', 'temp_fk_user_id');

            // 2. Hapus unique index lama (sekarang diizinkan oleh MySQL)
            $table->dropUnique('push_attendance_reminder_unique');

            // 3. Tambah kolom baru
            $table->string('reminder_stage', 20)->default('opening')->after('reminder_type');
            $table->string('status', 20)->default('pending')->after('attempt_count');
            $table->timestamp('claimed_at')->nullable()->after('status');
            $table->timestamp('failed_at')->nullable()->after('claimed_at');

            // 4. Buat unique index baru dengan struktur kolom yang diperbarui
            $table->unique(
                ['user_id', 'attendance_session_id', 'reminder_date', 'reminder_type', 'reminder_stage'],
                'push_attendance_reminder_unique'
            );

            // 5. Hapus index sementara (FK otomatis kembali ditopang unique index baru)
            $table->dropIndex('temp_fk_user_id');
        });
    }

    public function down(): void
    {
        DB::table('push_attendance_reminders')->where('reminder_stage', 'deadline')->delete();

        Schema::table('push_attendance_reminders', function (Blueprint $table): void {
            $table->index('user_id', 'temp_fk_user_id');
            $table->dropUnique('push_attendance_reminder_unique');

            $table->dropColumn(['reminder_stage', 'status', 'claimed_at', 'failed_at']);

            $table->unique(
                ['user_id', 'attendance_session_id', 'reminder_date', 'reminder_type'],
                'push_attendance_reminder_unique'
            );

            $table->dropIndex('temp_fk_user_id');
        });
    }
};