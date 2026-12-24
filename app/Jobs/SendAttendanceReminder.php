<?php

namespace App\Jobs;

use App\Models\PushAttendanceReminder;
use App\Notifications\WebPushNotification;
use App\Services\AttendanceReminderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SendAttendanceReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $reminderId) {}

    public function handle(AttendanceReminderService $reminders): void
    {
        $delivery = PushAttendanceReminder::with(['user', 'attendanceSession'])->find($this->reminderId);
        if (! $delivery || $delivery->sent_at || ! $delivery->user || ! $delivery->attendanceSession) {
            return;
        }

        $candidate = $reminders->find(
            $delivery->user,
            $delivery->attendance_session_id,
            $delivery->reminder_date->toDateString(),
            $delivery->reminder_type,
            $delivery->reminder_stage,
        );

        if (! $candidate || ! $delivery->user->pushSubscriptions()->exists()) {
            $delivery->forceFill(['status' => 'cancelled', 'claimed_at' => null])->save();

            return;
        }

        $delivery->forceFill(['status' => 'sending'])->save();
        Notification::sendNow($delivery->user, new WebPushNotification([
            'title' => $candidate->title,
            'body' => $candidate->message,
            'type' => 'attendance',
            'url' => $candidate->url,
            'icon' => '/icons/icon-192.png',
            'badge' => '/icons/badge-96.png',
            'tag' => implode('-', ['attendance', $candidate->reminder_type, $candidate->reminder_stage, $candidate->session_id, $candidate->reminder_date]),
        ], $delivery->id));
    }

    public function failed(Throwable $exception): void
    {
        PushAttendanceReminder::whereKey($this->reminderId)
            ->whereNull('sent_at')
            ->update(['status' => 'failed', 'failed_at' => now(), 'claimed_at' => null]);
    }
}
