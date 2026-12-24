<?php

namespace Tests\Feature;

use App\Jobs\SendAttendanceReminder;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\LeaveRequest;
use App\Models\PushAttendanceReminder;
use App\Models\PushSubscription;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\WebPushNotification;
use App\Services\AppNotificationService;
use App\Services\AttendanceReminderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class PwaPushSubscriptionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('pwa.push_enabled', true);
        config()->set('pwa.vapid_public_key', 'test-public-key');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_authenticated_user_can_create_and_remove_push_subscription(): void
    {
        $user = $this->createUser();
        $payload = $this->subscriptionPayload();

        $this->actingAs($user)
            ->postJson(route('pwa.push.subscribe'), $payload)
            ->assertCreated()
            ->assertJson(['ok' => true]);

        Notification::assertNothingSent();

        $subscription = PushSubscription::firstOrFail();
        $this->assertSame(PushSubscription::endpointHash($payload['endpoint']), session('push.endpoint_hash'));
        $this->assertTrue($user->is($subscription->subscribable));
        $this->assertSame($payload['endpoint'], $subscription->endpoint);

        $this->actingAs($user)
            ->deleteJson(route('pwa.push.unsubscribe'), ['endpoint' => $payload['endpoint']])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_user_cannot_remove_another_users_subscription(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $payload = $this->subscriptionPayload();

        $this->actingAs($owner)->postJson(route('pwa.push.subscribe'), $payload)->assertCreated();
        $this->actingAs($other)
            ->deleteJson(route('pwa.push.unsubscribe'), ['endpoint' => $payload['endpoint']])
            ->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_user_cannot_take_over_another_users_subscription(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $payload = $this->subscriptionPayload();

        $this->actingAs($owner)->postJson(route('pwa.push.subscribe'), $payload)->assertCreated();
        $this->actingAs($other)->postJson(route('pwa.push.subscribe'), $payload)->assertConflict();

        $this->assertTrue($owner->is(PushSubscription::firstOrFail()->subscribable));
    }

    public function test_manual_logout_removes_only_the_current_device_subscription(): void
    {
        $user = $this->createUser();
        $currentDevice = $this->subscriptionPayload();
        $otherDevice = $this->subscriptionPayload();

        $this->actingAs($user)->postJson(route('pwa.push.subscribe'), $currentDevice)->assertCreated();
        $this->actingAs($user)->postJson(route('pwa.push.subscribe'), $otherDevice)->assertCreated();

        $this->actingAs($user)->post(route('logout'), [
            'push_endpoint' => $currentDevice['endpoint'],
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull(PushSubscription::findByEndpoint($currentDevice['endpoint']));
        $this->assertNotNull(PushSubscription::findByEndpoint($otherDevice['endpoint']));
    }

    public function test_idle_session_logout_keeps_push_subscription(): void
    {
        $user = $this->createUser();
        $subscription = $this->subscriptionPayload();

        $this->actingAs($user)->postJson(route('pwa.push.subscribe'), $subscription)->assertCreated();

        $this->actingAs($user)->post(route('logout'), [
            'reason' => 'idle',
            'push_endpoint' => $subscription['endpoint'],
        ])->assertRedirect(route('login', ['expired' => 1]));

        $this->assertGuest();
        $this->assertNotNull(PushSubscription::findByEndpoint($subscription['endpoint']));
    }

    public function test_push_subscription_rejects_untrusted_or_private_endpoints(): void
    {
        $user = $this->createUser();

        foreach (['https://127.0.0.1/push', 'https://internal.example.test/push', 'https://user@updates.push.services.mozilla.com/push'] as $endpoint) {
            $payload = $this->subscriptionPayload();
            $payload['endpoint'] = $endpoint;
            $this->actingAs($user)
                ->postJson(route('pwa.push.subscribe'), $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('endpoint');
        }
    }

    public function test_guest_and_invalid_subscription_keys_are_rejected(): void
    {
        $payload = $this->subscriptionPayload();
        $this->postJson(route('pwa.push.subscribe'), $payload)->assertUnauthorized();

        $payload['keys']['p256dh'] = 'invalid';
        $this->actingAs($this->createUser())
            ->postJson(route('pwa.push.subscribe'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('keys');
    }

    public function test_app_notification_dispatches_web_push_job_when_enabled(): void
    {
        $user = $this->createUser();

        AppNotificationService::send($user->id, 'Judul', 'Pesan', 'info', route('dashboard'));

        Notification::assertSentTo($user, WebPushNotification::class);
    }

    public function test_web_push_notification_uses_package_channel_and_expected_payload(): void
    {
        $notification = new WebPushNotification([
            'title' => 'Judul Push',
            'body' => 'Isi Push',
            'url' => '/attendance',
            'type' => 'attendance',
            'tag' => 'attendance-test',
        ], 123);
        $user = $this->createUser();

        $this->assertSame([WebPushChannel::class], $notification->via($user));
        $message = $notification->toWebPush($user, $notification)->toArray();
        $this->assertSame('Judul Push', $message['title']);
        $this->assertSame('/attendance', $message['data']['url']);
        $this->assertSame(123, $message['data']['reminder_id']);
    }

    public function test_push_test_command_queues_expected_notification_payload(): void
    {
        $user = $this->createUser();
        $this->actingAs($user)
            ->postJson(route('pwa.push.subscribe'), $this->subscriptionPayload())
            ->assertCreated();
        Notification::fake();

        $this->artisan('push:test', [
            'user_id' => $user->id,
            '--url' => '/attendance',
        ])->expectsOutputToContain("Notifikasi test dijadwalkan untuk user {$user->id}")
            ->expectsOutput('URL target: /attendance')
            ->assertExitCode(0);

        Notification::assertSentTo($user, WebPushNotification::class, function (WebPushNotification $notification): bool {
            return $notification->payload['title'] === 'Tes notifikasi perangkat'
                && $notification->payload['url'] === '/attendance'
                && $notification->payload['type'] === 'system-test';
        });
    }

    public function test_push_test_command_rejects_external_url_and_user_without_subscription(): void
    {
        $user = $this->createUser();

        $this->artisan('push:test', [
            'user_id' => $user->id,
            '--url' => 'https://example.com/phishing',
        ])->expectsOutputToContain('URL harus berupa path internal')
            ->assertExitCode(2);

        $this->artisan('push:test', [
            'user_id' => $user->id,
            '--url' => '//example.com/phishing',
        ])->expectsOutputToContain('URL harus berupa path internal')
            ->assertExitCode(2);

        $this->artisan('push:test', ['user_id' => $user->id])
            ->expectsOutput("User {$user->id} belum memiliki PushSubscription.")
            ->assertExitCode(1);

        Notification::assertNothingSent();
    }

    public function test_attendance_reminder_command_deduplicates_same_window(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-18 07:00:00', config('app.timezone')));
        $user = $this->createUser();
        $teacher = Teacher::create([
            'user_id' => $user->id,
            'nama_lengkap' => $user->name,
            'jabatan' => 'Guru',
        ]);
        $this->actingAs($user)
            ->postJson(route('pwa.push.subscribe'), $this->subscriptionPayload())
            ->assertCreated();
        $session = AttendanceSession::create([
            'nama_sesi' => 'Sesi PWA Test',
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '12:00:00',
            'toleransi_terlambat' => 15,
            'batas_check_in_mulai' => '06:30:00',
            'batas_check_in_selesai' => '07:30:00',
            'batas_check_out_mulai' => '12:00:00',
            'batas_check_out_selesai' => '13:00:00',
            'status' => 'aktif',
        ]);
        $teacher->attendanceSessions()->attach($session->id, ['is_primary' => true]);

        Queue::fake();
        $this->artisan('notifications:send-attendance-reminders')->assertExitCode(0);
        $this->artisan('notifications:send-attendance-reminders')->assertExitCode(0);

        $this->assertDatabaseCount('push_attendance_reminders', 1);
        Queue::assertPushed(SendAttendanceReminder::class, 1);
        Notification::assertNothingSent();
    }

    public function test_attendance_reminder_queues_opening_and_deadline_stages(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-18 07:00:00', config('app.timezone')));
        [$user, $teacher, $session] = $this->createReminderUserAndSession();
        $this->actingAs($user)->postJson(route('pwa.push.subscribe'), $this->subscriptionPayload())->assertCreated();
        Queue::fake();

        $this->artisan('notifications:send-attendance-reminders')->assertExitCode(0);
        Carbon::setTestNow(Carbon::parse('2026-08-18 07:25:00', config('app.timezone')));
        $this->artisan('notifications:send-attendance-reminders')->assertExitCode(0);

        $this->assertDatabaseHas('push_attendance_reminders', ['reminder_stage' => 'opening']);
        $this->assertDatabaseHas('push_attendance_reminders', ['reminder_stage' => 'deadline']);
        Queue::assertPushed(SendAttendanceReminder::class, 2);
    }

    public function test_full_day_leave_suppresses_attendance_reminder(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-18 07:00:00', config('app.timezone')));
        [$user, $teacher] = $this->createReminderUserAndSession();
        $this->actingAs($user)->postJson(route('pwa.push.subscribe'), $this->subscriptionPayload())->assertCreated();
        LeaveRequest::create([
            'teacher_id' => $teacher->id,
            'jenis_pengajuan' => 'cuti',
            'is_sementara' => false,
            'tanggal_mulai' => '2026-08-18',
            'tanggal_selesai' => '2026-08-18',
            'alasan' => 'Cuti disetujui',
            'status_pengajuan' => 'disetujui',
            'approved_at' => now()->subMinute(),
        ]);
        Queue::fake();

        $this->artisan('notifications:send-attendance-reminders')->assertExitCode(0);

        $this->assertDatabaseCount('push_attendance_reminders', 0);
        Queue::assertNothingPushed();
    }

    public function test_queued_reminder_is_cancelled_after_user_checks_in(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-18 07:00:00', config('app.timezone')));
        [$user, $teacher, $session] = $this->createReminderUserAndSession();
        $delivery = PushAttendanceReminder::create([
            'user_id' => $user->id,
            'attendance_session_id' => $session->id,
            'reminder_date' => '2026-08-18',
            'reminder_type' => 'check_in',
            'reminder_stage' => 'opening',
            'status' => 'queued',
            'attempt_count' => 1,
            'claimed_at' => now(),
        ]);
        Attendance::create([
            'teacher_id' => $teacher->id,
            'attendance_session_id' => $session->id,
            'tanggal' => '2026-08-18',
            'check_in_time' => now(),
            'status_kehadiran' => 'hadir',
            'verification_method' => 'face',
        ]);

        app(SendAttendanceReminder::class, ['reminderId' => $delivery->id])
            ->handle(app(AttendanceReminderService::class));

        $this->assertDatabaseHas('push_attendance_reminders', [
            'id' => $delivery->id,
            'status' => 'cancelled',
        ]);
        Notification::assertNothingSent();
    }

    private function createUser(): User
    {
        $user = User::create([
            'username' => uniqid('pwa_', true),
            'name' => 'Pengguna PWA Test',
            'email' => uniqid('pwa_', true).'@example.test',
            'password' => Hash::make('kata-sandi-aman'),
        ]);
        $user->forceFill(['role' => 'guru', 'status' => 'aktif'])->save();

        return $user;
    }

    private function createReminderUserAndSession(): array
    {
        $user = $this->createUser();
        $teacher = Teacher::create([
            'user_id' => $user->id,
            'nama_lengkap' => $user->name,
            'jabatan' => 'Guru',
        ]);
        $session = AttendanceSession::create([
            'nama_sesi' => 'Sesi Reminder Test',
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '12:00:00',
            'toleransi_terlambat' => 15,
            'batas_check_in_mulai' => '06:30:00',
            'batas_check_in_selesai' => '07:30:00',
            'batas_check_out_mulai' => '12:00:00',
            'batas_check_out_selesai' => '13:00:00',
            'status' => 'aktif',
        ]);
        $teacher->attendanceSessions()->attach($session->id, ['is_primary' => true]);

        return [$user, $teacher, $session];
    }

    private function subscriptionPayload(): array
    {
        return [
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/'.bin2hex(random_bytes(8)),
            'keys' => [
                'p256dh' => $this->base64Url("\x04".random_bytes(64)),
                'auth' => $this->base64Url(random_bytes(16)),
            ],
            'content_encoding' => 'aes128gcm',
            'user_agent' => 'PHPUnit Browser',
        ];
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
