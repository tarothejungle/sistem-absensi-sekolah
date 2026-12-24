<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\WebPushNotification;
use Illuminate\Console\Command;

class SendTestPushNotification extends Command
{
    protected $signature = 'push:test
                            {user_id : ID user penerima}
                            {--url=/dashboard : Path internal yang dibuka saat notifikasi diklik}';

    protected $description = 'Kirim Web Push percobaan ke seluruh subscription milik user';

    public function handle(): int
    {
        if (! config('pwa.push_enabled')) {
            $this->error('Web Push belum diaktifkan. Set PUSH_ENABLED=true.');

            return self::FAILURE;
        }

        $userId = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($userId === false) {
            $this->error('user_id harus berupa bilangan bulat positif.');

            return self::INVALID;
        }

        $url = (string) $this->option('url');
        if (! str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            $this->error('URL harus berupa path internal yang diawali satu garis miring, misalnya /attendance.');

            return self::INVALID;
        }

        $user = User::query()->find($userId);
        if (! $user) {
            $this->error("User dengan ID {$userId} tidak ditemukan.");

            return self::FAILURE;
        }

        $subscriptionCount = $user->pushSubscriptions()->count();
        if ($subscriptionCount === 0) {
            $this->error("User {$user->id} belum memiliki PushSubscription.");

            return self::FAILURE;
        }

        $user->notify(new WebPushNotification([
            'title' => 'Tes notifikasi perangkat',
            'body' => 'Kalau ini muncul, notifikasi di perangkat Anda sudah jalan.',
            'type' => 'system-test',
            'url' => $url,
            'icon' => '/icons/icon-192.png',
            'badge' => '/icons/icon-192.png',
            'tag' => 'push-test-'.now()->timestamp,
        ]));

        $this->info("Notifikasi test dijadwalkan untuk user {$user->id} ke {$subscriptionCount} device.");
        $this->line("URL target: {$url}");
        $this->comment('Pastikan queue worker berjalan: php artisan queue:work');

        return self::SUCCESS;
    }
}
