<?php

namespace Tests\Feature;

use App\Models\LoginActivity;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.turnstile.enabled', true);
    }

    public function test_login_page_exposes_accessible_autofill_controls(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private')
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('autofocus', false)
            ->assertSee('aria-label="Tampilkan kata sandi"', false)
            ->assertSee('window.location.replace(payload.redirect || dashboardUrl);', false)
            ->assertSee('id="credentialsError"', false)
            ->assertSee('hidden', false)
            ->assertSee('css/app.css?v=', false)
            ->assertSee('Tombol Masuk bisa ditekan setelah pemeriksaan keamanan di atas selesai.');
    }

    public function test_client_errors_use_the_app_page_in_indonesian(): void
    {
        $this->get('/halaman-yang-tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan');

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.process'));
        }

        $this->post(route('login.process'))
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertSee('Sudah terlalu sering dicoba. Tunggu satu menit, lalu coba lagi.');
        $this->postJson(route('login.process'))
            ->assertStatus(429)
            ->assertJsonPath('message', 'Sudah terlalu sering dicoba. Tunggu satu menit, lalu coba lagi.');
    }

    public function test_required_login_fields_return_helpful_inline_messages(): void
    {
        $this->post(route('login.process'))
            ->assertSessionHasErrors([
                'username' => 'Username belum diisi.',
                'password' => 'Kata sandi belum diisi.',
                'cf-turnstile-response' => 'Selesaikan dulu pemeriksaan keamanannya.',
            ]);
    }

    public function test_login_page_omits_turnstile_when_it_is_disabled(): void
    {
        config()->set('services.turnstile.enabled', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('cf-turnstile', false)
            ->assertDontSee('Tombol Masuk bisa ditekan setelah pemeriksaan keamanan di atas selesai.')
            ->assertDontSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);
    }

    public function test_active_user_can_login_without_turnstile_when_it_is_disabled(): void
    {
        config()->set('services.turnstile.enabled', false);
        Http::preventStrayRequests();

        $user = $this->createUser();

        $this->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_redirects_to_the_intended_notification_url(): void
    {
        config()->set('services.turnstile.enabled', false);
        Http::preventStrayRequests();

        $user = $this->createUser();
        $target = route('attendance.index');

        $this->withSession(['url.intended' => $target])
            ->post(route('login.process'), [
                'username' => $user->username,
                'password' => 'kata-sandi-aman',
            ])
            ->assertRedirect($target);

        $this->assertAuthenticatedAs($user);
    }

    public function test_json_login_returns_an_internal_redirect_for_history_replacement(): void
    {
        config()->set('services.turnstile.enabled', false);
        Http::preventStrayRequests();

        $user = $this->createUser();

        $this->postJson(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
        ])->assertOk()
            ->assertJson([
                'ok' => true,
                'redirect' => route('dashboard'),
            ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_json_login_rejects_an_external_intended_redirect(): void
    {
        config()->set('services.turnstile.enabled', false);
        Http::preventStrayRequests();

        $user = $this->createUser();

        $this->withSession(['url.intended' => 'https://evil.example/phishing'])
            ->postJson(route('login.process'), [
                'username' => $user->username,
                'password' => 'kata-sandi-aman',
            ])->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));
    }

    public function test_invalid_credentials_still_show_the_credentials_message_when_turnstile_is_disabled(): void
    {
        config()->set('services.turnstile.enabled', false);
        Http::preventStrayRequests();

        $user = $this->createUser();

        $this->from(route('login'))->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-salah',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'credentials' => 'Username atau kata sandinya salah. Coba cek lagi.',
            ])
            ->assertSessionHasInput('username', $user->username);

        $this->assertGuest();
    }

    public function test_active_user_can_login_and_activity_is_recorded(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ]),
        ]);

        $user = $this->createUser();

        $this->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login);
        $this->assertDatabaseHas('login_activities', [
            'user_id' => $user->id,
            'activity' => 'login ke dalam aplikasi',
        ]);
    }

    public function test_invalid_credentials_return_neutral_message_and_preserve_username(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ]),
        ]);

        $user = $this->createUser();

        $this->from(route('login'))->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-salah',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'credentials' => 'Username atau kata sandinya salah. Coba cek lagi.',
            ])
            ->assertSessionHasInput('username', $user->username);

        $this->assertGuest();
    }

    public function test_inactive_account_uses_same_neutral_credentials_message(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ]),
        ]);

        $user = $this->createUser('nonaktif');

        $this->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
            'cf-turnstile-response' => 'valid-token',
        ])->assertSessionHasErrors('credentials');

        $this->assertGuest();
    }

    public function test_failed_turnstile_returns_helpful_message_without_authenticating(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['timeout-or-duplicate'],
            ]),
        ]);

        $user = $this->createUser();

        $this->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
            'cf-turnstile-response' => 'expired-token',
        ])->assertSessionHasErrors([
            'cf-turnstile-response' => 'Pemeriksaan keamanan belum berhasil. Ulangi sekali lagi.',
        ]);

        $this->assertGuest();
        $this->assertSame(0, LoginActivity::query()->where('user_id', $user->id)->count());
    }

    public function test_enabled_turnstile_fails_closed_when_the_service_is_unavailable(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Turnstile unavailable');
        });

        $user = $this->createUser();

        $this->post(route('login.process'), [
            'username' => $user->username,
            'password' => 'kata-sandi-aman',
            'cf-turnstile-response' => 'unverified-token',
        ])->assertSessionHasErrors([
            'cf-turnstile-response' => 'Pemeriksaan keamanan sedang bermasalah. Coba lagi sebentar.',
        ]);

        $this->assertGuest();
        $this->assertSame(0, LoginActivity::query()->where('user_id', $user->id)->count());
    }

    public function test_production_rejects_disabled_turnstile_configuration(): void
    {
        $originalEnvironment = $this->app->environment();

        $this->app['env'] = 'production';
        config()->set([
            'app.debug' => false,
            'app.url' => 'https://absensi.example.test',
            'security.force_https' => true,
            'session.secure' => true,
            'session.encrypt' => true,
            'services.turnstile.enabled' => false,
        ]);

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->fail('Konfigurasi production tanpa Turnstile seharusnya ditolak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('TURNSTILE_ENABLED=true', $exception->getMessage());
        } finally {
            $this->app['env'] = $originalEnvironment;
        }
    }

    public function test_authenticated_user_cannot_open_or_submit_login(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user)
            ->post(route('login.process'))
            ->assertRedirect(route('dashboard'));
    }

    private function createUser(string $status = 'aktif'): User
    {
        $user = User::create([
            'username' => uniqid('login_', true),
            'name' => 'Pengguna Login Test',
            'email' => uniqid('login_', true).'@example.test',
            'password' => Hash::make('kata-sandi-aman'),
        ]);

        $user->forceFill([
            'role' => 'guru',
            'status' => $status,
        ])->save();

        return $user;
    }
}
