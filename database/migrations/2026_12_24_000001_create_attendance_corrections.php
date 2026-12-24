<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_correction_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(true);
        });
        DB::table('attendance_correction_settings')->insert(['id' => 1, 'enabled' => true]);

        // Jatah baru berlaku mulai bulan tertentu supaya bulan berjalan tidak berubah di tengah jalan.
        Schema::create('attendance_correction_limits', function (Blueprint $table): void {
            $table->date('effective_month')->primary();
            $table->unsignedInteger('quota');
        });
        DB::table('attendance_correction_limits')->insert(['effective_month' => '1970-01-01', 'quota' => 3]);

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('quota_month');
            $table->string('status', 20)->default('pending');
            $table->text('reason');
            $table->json('original');
            $table->char('attendance_fingerprint', 64);
            $table->timestamp('quota_reset_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'quota_month', 'status'], 'ac_teacher_month_status_idx');
            $table->index(['status', 'id'], 'ac_status_idx');
        });

        Schema::create('attendance_correction_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('correction_id')->nullable()->constrained('attendance_corrections')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_correction_events');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_correction_limits');
        Schema::dropIfExists('attendance_correction_settings');
    }
};
