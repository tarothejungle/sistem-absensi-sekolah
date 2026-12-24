<?php

namespace App\Console\Commands;

use App\Jobs\SendAttendanceReminder;
use App\Models\PushAttendanceReminder;
use App\Models\User;
use App\Services\AttendanceReminderService;
use App\Services\SystemMaintenance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SendAttendancePushReminders extends Command
{
    protected $signature = 'notifications:send-attendance-reminders';

    protected $description = 'Kirim pengingat push check-in/check-out tanpa duplikasi';

    public function handle(AttendanceReminderService $reminders, SystemMaintenance $maintenance): int
    {
        if ($maintenance->current()) {
            $this->info('Pengingat ditunda selama maintenance.');

            return self::SUCCESS;
        }

        if (! config('pwa.push_enabled') || ! Schema::hasTable('push_attendance_reminders')) {
            $this->info('Push reminder tidak aktif.');

            return self::SUCCESS;
        }

        $sent = 0;
        User::query()
            ->whereIn('role', User::ATTENDANCE_ROLES)
            ->where('status', 'aktif')
            ->with('teacher')
            ->chunkById(100, function ($users) use (&$sent, $reminders): void {
                foreach ($users as $user) {
                    if (! $user->pushSubscriptions()->exists()) {
                        continue;
                    }

                    foreach ($reminders->candidates($user) as $reminder) {
                        $attributes = [
                            'user_id' => $user->id,
                            'attendance_session_id' => $reminder->session_id,
                            'reminder_date' => $reminder->reminder_date,
                            'reminder_type' => $reminder->reminder_type,
                            'reminder_stage' => $reminder->reminder_stage,
                        ];
                        $timestamp = now();
                        DB::table('push_attendance_reminders')->insertOrIgnore($attributes + [
                            'status' => 'pending',
                            'attempt_count' => 0,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]);
                        $delivery = PushAttendanceReminder::where($attributes)->first();

                        if (! $delivery || ! $this->claim($delivery)) {
                            continue;
                        }

                        SendAttendanceReminder::dispatch($delivery->id);
                        $sent++;
                    }
                }
            });

        $this->info("{$sent} pengingat attendance dijadwalkan.");

        return self::SUCCESS;
    }

    private function claim(PushAttendanceReminder $delivery): bool
    {
        $retryAfter = max(60, (int) config('pwa.push_retry_after_seconds', 300));
        $maxAttempts = max(1, (int) config('pwa.push_max_attempts', 3));
        $now = now();

        return PushAttendanceReminder::query()
            ->whereKey($delivery->id)
            ->whereNull('sent_at')
            ->where('status', '!=', 'cancelled')
            ->where('attempt_count', '<', $maxAttempts)
            ->where(function ($query) use ($now, $retryAfter): void {
                $query->whereNull('last_attempted_at')
                    ->orWhere('last_attempted_at', '<=', $now->copy()->subSeconds($retryAfter));
            })
            ->where(function ($query) use ($now, $retryAfter): void {
                $query->whereNull('claimed_at')
                    ->orWhere('claimed_at', '<=', $now->copy()->subSeconds($retryAfter));
            })
            ->update([
                'status' => 'queued',
                'claimed_at' => $now,
                'last_attempted_at' => $now,
                'attempt_count' => DB::raw('attempt_count + 1'),
                'updated_at' => $now,
            ]) === 1;
    }
}
