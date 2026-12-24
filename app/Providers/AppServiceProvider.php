<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\AttendanceCorrection;
use App\Models\PushAttendanceReminder;
use App\Models\PushSubscription;
use App\Services\AppNotificationService;
use App\Support\ConfigSanitizer;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use NotificationChannels\WebPush\Events\NotificationFailed as WebPushFailed;
use NotificationChannels\WebPush\Events\NotificationSent as WebPushSent;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        Event::listen(WebPushSent::class, function (WebPushSent $event): void {
            if ($event->subscription instanceof PushSubscription) {
                $event->subscription->forceFill(['last_used_at' => now()])->save();
            }

            $reminderId = $event->message->toArray()['data']['reminder_id'] ?? null;
            if ($reminderId) {
                PushAttendanceReminder::whereKey($reminderId)->whereNull('sent_at')->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'claimed_at' => null,
                    'failed_at' => null,
                ]);
            }
        });

        Event::listen(WebPushFailed::class, function (WebPushFailed $event): void {
            $reminderId = $event->message->toArray()['data']['reminder_id'] ?? null;
            if ($reminderId) {
                PushAttendanceReminder::whereKey($reminderId)->whereNull('sent_at')->update([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'claimed_at' => null,
                ]);
            }

            Log::warning('Web Push delivery failed.', [
                'subscription_id' => $event->subscription->getKey(),
                'reason' => $event->report->getReason(),
            ]);
        });

        if (config('security.force_https', false)) {
            URL::forceScheme('https');
        }

        // Normalisasi config rawan salah-tulis di .env produksi (mis.
        // SESSION_DOMAIN=https://domain/ ) agar tidak membekukan sesi/CSRF.
        config([
            'app.url' => ConfigSanitizer::trimUrl(config('app.url')) ?? config('app.url'),
            'session.domain' => ConfigSanitizer::sessionDomain(config('session.domain')),
            'cors.allowed_origins' => ConfigSanitizer::corsOrigins(config('cors.allowed_origins')),
        ]);

        if (app()->environment('production')) {
            $unsafeProductionSettings = [];

            if (config('app.debug')) {
                $unsafeProductionSettings[] = 'APP_DEBUG=false';
            }
            if (! config('security.force_https') || ! str_starts_with((string) config('app.url'), 'https://')) {
                $unsafeProductionSettings[] = 'FORCE_HTTPS=true dan APP_URL=https://...';
            }
            if (! config('session.secure')) {
                $unsafeProductionSettings[] = 'SESSION_SECURE_COOKIE=true';
            }
            if (! config('session.encrypt')) {
                $unsafeProductionSettings[] = 'SESSION_ENCRYPT=true';
            }
            if (! config('services.turnstile.enabled')) {
                $unsafeProductionSettings[] = 'TURNSTILE_ENABLED=true';
            }
            if (config('pwa.push_enabled') && (! filled(config('webpush.vapid.subject'))
                || ! filled(config('webpush.vapid.public_key'))
                || ! filled(config('webpush.vapid.private_key')))) {
                $unsafeProductionSettings[] = 'VAPID_SUBJECT, VAPID_PUBLIC_KEY, dan VAPID_PRIVATE_KEY';
            }
            if (config('pwa.push_enabled') && ! config('pwa.enabled')) {
                $unsafeProductionSettings[] = 'PWA_ENABLED=true saat PUSH_ENABLED=true';
            }
            if (config('pwa.push_enabled') && config('queue.default') === 'sync') {
                $unsafeProductionSettings[] = 'QUEUE_CONNECTION selain sync saat PUSH_ENABLED=true';
            }

            if ($unsafeProductionSettings) {
                throw new RuntimeException(
                    'Konfigurasi produksi tidak aman: '.implode(', ', $unsafeProductionSettings)
                );
            }
        }

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();

            $view->with('appNotifications', collect());
            $view->with('appUnreadNotificationCount', 0);
            $view->with('announcements', $user ? Announcement::visibleTo($user) : collect());
            $view->with('pendingCorrections', $user?->role === 'super_admin' ? AttendanceCorrection::where('status', 'pending')->count() : 0);

            if ($user && Schema::hasTable('app_notifications')) {
                $notifications = AppNotificationService::forUser($user);
                $view->with('appNotifications', $notifications);
                $view->with('appUnreadNotificationCount', AppNotificationService::unreadCount($user, $notifications));
            }
        });
    }
}
