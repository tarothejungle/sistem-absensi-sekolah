<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use App\Notifications\WebPushNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AppNotificationService
{
    public static function send(int $userId, string $title, ?string $message = null, string $type = 'info', ?string $url = null): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }

        $notification = AppNotification::create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'url' => $url,
        ]);

        if (config('pwa.push_enabled') && Schema::hasTable('push_subscriptions')) {
            User::find($userId)?->notify(new WebPushNotification([
                'title' => $notification->title,
                'body' => $notification->message,
                'type' => $notification->type,
                'url' => self::pushUrl($notification->url),
                'icon' => '/icons/icon-192.png',
                'badge' => '/icons/badge-96.png',
            ]));
        }
    }

    public static function sendToRoles(array $roles, string $title, ?string $message = null, string $type = 'info', ?string $url = null): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }

        User::whereIn('role', $roles)
            ->where('status', 'aktif')
            ->pluck('id')
            ->each(function ($userId) use ($title, $message, $type, $url) {
                self::send((int) $userId, $title, $message, $type, $url);
            });
    }

    public static function forUser(User $user, int $limit = 8): Collection
    {
        if (! Schema::hasTable('app_notifications')) {
            return self::attendanceReminderForUser($user);
        }

        $stored = AppNotification::where('user_id', $user->id)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (AppNotification $notification) {
                return (object) [
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'type' => $notification->type,
                    'url' => $notification->url,
                    'read_at' => $notification->read_at,
                    'created_at' => $notification->created_at,
                    'is_dynamic' => false,
                ];
            });

        return self::attendanceReminderForUser($user)
            ->merge($stored)
            ->take($limit)
            ->values();
    }

    /** @param Collection $notifications hasil forUser(), agar pengingat tidak dihitung dua kali */
    public static function unreadCount(User $user, Collection $notifications): int
    {
        return AppNotification::where('user_id', $user->id)
            ->whereNull('read_at')
            ->count() + $notifications->where('is_dynamic', true)->count();
    }

    public static function attendanceReminderForUser(User $user): Collection
    {
        return app(AttendanceReminderService::class)->candidates($user);
    }

    private static function pushUrl(?string $url): string
    {
        if (! $url) {
            return route('dashboard', [], false);
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        $parts = parse_url($url);
        $targetHost = $parts['host'] ?? null;
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($parts === false || ($targetHost && $appHost && strcasecmp($targetHost, $appHost) !== 0)) {
            return route('dashboard', [], false);
        }

        $relative = $parts['path'] ?? route('dashboard', [], false);
        if (isset($parts['query'])) {
            $relative .= '?'.$parts['query'];
        }

        return $relative;
    }
}
