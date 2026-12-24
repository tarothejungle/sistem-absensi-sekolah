<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Baris tanpa ended_at berarti maintenance sedang berjalan.
        Schema::create('maintenance_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->dateTime('estimated_end')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable()->index();
            $table->dateTime('reconciled_at')->nullable();
        });

        Schema::create('maintenance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('session_id')->default(0);
            $table->string('kind', 10);
            $table->dateTime('cutoff');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable()->index();
            $table->text('resolution')->nullable();

            $table->unique(['teacher_id', 'date', 'session_id', 'kind'], 'maintenance_reviews_unique');
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 180);
            $table->text('body');
            $table->string('link_url', 2048)->nullable();
            $table->string('link_label', 120)->nullable();
            $table->json('roles')->nullable();
            $table->string('status', 10)->default('nonaktif')->index();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('announcement_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->dateTime('accepted_at');

            $table->unique(['announcement_id', 'user_id', 'version'], 'announcement_receipts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_receipts');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('maintenance_reviews');
        Schema::dropIfExists('maintenance_periods');
    }
};
