<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class WebPushNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly array $payload,
        public readonly ?int $reminderId = null,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $message = (new WebPushMessage)
            ->title((string) ($this->payload['title'] ?? config('app.name')))
            ->body((string) ($this->payload['body'] ?? 'Ada kabar baru dari aplikasi absensi.'))
            ->icon((string) ($this->payload['icon'] ?? '/icons/icon-192.png'))
            ->badge((string) ($this->payload['badge'] ?? '/icons/badge-96.png'))
            ->tag((string) ($this->payload['tag'] ?? 'app-notification'))
            ->data([
                'url' => (string) ($this->payload['url'] ?? route('dashboard', [], false)),
                'type' => (string) ($this->payload['type'] ?? 'info'),
                'reminder_id' => $this->reminderId,
            ])
            ->options([
                'TTL' => max(60, (int) config('pwa.push_ttl', 300)),
                'urgency' => 'normal',
            ]);

        if (($this->payload['renotify'] ?? false) === true) {
            $message->renotify();
        }

        return $message;
    }
}
