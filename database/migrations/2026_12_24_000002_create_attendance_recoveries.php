<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_recovery_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('filename');
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason');
            $table->string('status', 20)->default('preview')->index();
            $table->json('rows');
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        // attendance_id sengaja tanpa foreign key: catatan before/after harus tetap ada walau absennya dihapus.
        Schema::create('attendance_recovery_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('attendance_recovery_batches')->restrictOnDelete();
            $table->unsignedBigInteger('attendance_id')->index();
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at');
        });

        DB::statement("ALTER TABLE attendances MODIFY verification_method ENUM('face', 'face_match_browser', 'face_match_fastapi', 'face_liveness_fastapi', 'fingerprint', 'system_auto', 'manual') NOT NULL DEFAULT 'face'");
    }

    public function down(): void
    {
        DB::table('attendances')->where('verification_method', 'manual')->update(['verification_method' => 'face']);
        DB::statement("ALTER TABLE attendances MODIFY verification_method ENUM('face', 'face_match_browser', 'face_match_fastapi', 'face_liveness_fastapi', 'fingerprint', 'system_auto') NOT NULL DEFAULT 'face'");

        Schema::dropIfExists('attendance_recovery_changes');
        Schema::dropIfExists('attendance_recovery_batches');
    }
};
