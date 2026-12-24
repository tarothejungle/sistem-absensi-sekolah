<?php

namespace App\Models;

use Minishlink\WebPush\ContentEncoding;
use NotificationChannels\WebPush\PushSubscription as BasePushSubscription;

class PushSubscription extends BasePushSubscription
{
    protected $fillable = [
        'subscribable_type',
        'subscribable_id',
        'endpoint_hash',
        'endpoint',
        'public_key',
        'auth_token',
        'content_encoding',
        'user_agent',
        'last_used_at',
    ];

    protected $casts = [
        'endpoint' => 'encrypted',
        'public_key' => 'encrypted',
        'auth_token' => 'encrypted',
        'content_encoding' => ContentEncoding::class,
        'last_used_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $subscription): void {
            if ($subscription->isDirty('endpoint')) {
                $subscription->endpoint_hash = self::endpointHash((string) $subscription->endpoint);
            }
        });
    }

    public static function endpointHash(string $endpoint): string
    {
        return hash('sha256', trim($endpoint));
    }

    public static function findByEndpoint(string $endpoint): ?static
    {
        return static::query()->firstWhere('endpoint_hash', static::endpointHash($endpoint));
    }
}
