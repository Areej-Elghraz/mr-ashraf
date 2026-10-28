<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithAdminSpa;
use Tests\TestCase;

/**
 * No bypass: a session never reaches token-only routes nor obtains tokens, a web-guard user
 * outside the stateful pipeline is rejected, a stolen cookie is useless from another origin,
 * CSRF guards every session write, and the route table keeps these guarantees.
 */
class SessionAuthSecurityTest extends TestCase
{
    use InteractsWithAdminSpa, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAdminSpa();
        $this->admin = User::factory()->create(['email' => 'admin@test.com']);
        $this->relaxOtpSendCap();
    }

    public function test_a_session_cannot_use_or_obtain_bearer_tokens(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $this->spa($device, 'POST', '/api/v1/auth/refresh')->assertForbidden()->assertJsonPath('errors.code', 'BEARER_NOT_ALLOWED');
        $this->spa($device, 'POST', '/api/v1/auth/logout')->assertForbidden()->assertJsonPath('errors.code', 'BEARER_NOT_ALLOWED');
        $this->spa($device, 'POST', '/api/v1/auth/login', ['identifier' => 'admin@test.com', 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('errors.code', 'BEARER_NOT_ALLOWED');
        $this->spa($device, 'POST', '/api/v1/auth/login/verify', ['otp_token' => Str::random(64), 'code' => '123456'])
            ->assertForbidden()->assertJsonPath('errors.code', 'BEARER_NOT_ALLOWED');

        $this->assertSame(0, $this->admin->tokens()->count());
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertOk();
    }

    public function test_a_web_guard_user_outside_the_stateful_pipeline_is_rejected(): void
    {
        // A TransientToken outside Sanctum's stateful pipeline (e.g. any non-SPA session) must
        // never pass the former `abilities:access` check by its can() returning true.
        $this->actingAs($this->admin, 'web');

        $this->getJson('/api/v1/admin/products')->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/refresh')->assertForbidden()->assertJsonPath('errors.code', 'BEARER_NOT_ALLOWED');
    }

    public function test_a_stolen_session_cookie_is_useless_from_any_other_origin(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        foreach (['https://mrashraf.test', 'http://manage8.mrashraf.test', 'https://evil.test', null] as $origin) {
            $thief = ['cookie' => $device['cookie'], 'csrf' => $device['csrf'], 'origin' => $origin ?? '', 'last' => null];
            $response = $origin === null
                ? $this->spaWithoutOrigin($thief, 'GET', '/api/v1/admin/products')
                : $this->spa($thief, 'GET', '/api/v1/admin/products');
            $response->assertUnauthorized();
        }

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertOk();
    }

    public function test_every_session_write_needs_the_csrf_token(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);
        $token = $device['csrf'];
        $device['csrf'] = null;

        foreach ([['POST', '/api/v1/admin/categories'], ['PATCH', '/api/v1/admin/platform/hero'], ['DELETE', '/api/v1/admin/categories/1'],
            ['POST', '/api/v1/auth/change-password'], ['POST', '/api/v1/auth/session/logout'], ['POST', '/api/v1/auth/session/logout-all']] as [$method, $uri]) {
            $this->spa($device, $method, $uri)->assertStatus(419)->assertJsonPath('errors.code', 'CSRF_TOKEN_MISMATCH');
        }

        // Still signed in: a CSRF failure changes nothing.
        $device['csrf'] = $token;
        $this->spa($device, 'GET', '/api/v1/admin/products')->assertOk();
    }

    public function test_csrf_recovery_after_419(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);
        $device['csrf'] = 'stale-token';

        $this->spa($device, 'POST', '/api/v1/admin/categories', [])->assertStatus(419);
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/admin/categories', [])->assertUnprocessable();
    }

    public function test_bearer_clients_are_unchanged_and_need_no_csrf(): void
    {
        $access = $this->admin->createToken('admin_access', ['access'])->plainTextToken;
        $refresh = $this->admin->createToken('admin_remember', ['refresh'])->plainTextToken;

        $this->withToken($access)->getJson('/api/v1/admin/products')->assertOk();
        $this->withToken($access)->postJson('/api/v1/admin/categories', [])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->withToken($refresh)->getJson('/api/v1/admin/products')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($access)->postJson('/api/v1/auth/refresh')->assertForbidden();
    }

    public function test_sanctum_acting_as_with_the_access_ability_still_works(): void
    {
        Sanctum::actingAs($this->admin, ['access']);
        $this->getJson('/api/v1/admin/products')->assertOk();

        Sanctum::actingAs($this->admin, ['refresh']);
        $this->getJson('/api/v1/admin/products')->assertForbidden();
    }

    public function test_disabling_the_feature_kills_existing_sessions(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        config(['mr_ashraf.admin_session.enabled' => false]);

        $this->spa($device, 'GET', '/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_cors_grants_credentials_only_to_the_admin_origin(): void
    {
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/auth/session/login', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-csrf-token,x-passive-request',
        ]);

        $admin = $preflight($this->spaOrigin);
        $admin->assertHeader('Access-Control-Allow-Origin', $this->spaOrigin)->assertHeader('Access-Control-Allow-Credentials', 'true');
        $this->assertStringContainsString('x-csrf-token', strtolower((string) $admin->headers->get('Access-Control-Allow-Headers')));

        $preflight('https://mrashraf.test')
            ->assertHeader('Access-Control-Allow-Origin', 'https://mrashraf.test')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_security_headers(): void
    {
        $response = $this->getJson('https://localhost/api/v1/public/platform/hero')->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        $this->getJson('http://localhost/api/v1/public/platform/hero')->assertHeaderMissing('Strict-Transport-Security');

        $device = $this->device();
        $csrf = $this->csrf($device);
        $this->assertStringContainsString('no-store', (string) $csrf->headers->get('Cache-Control'));
    }

    public function test_an_otp_verified_session_can_manage_a_faq_and_logout_revokes_mutations(): void
    {
        $device = $this->device();
        $this->spaLogin($device, $this->admin);

        $created = $this->spa($device, 'POST', '/api/v1/admin/platform/faqs', [
            'question' => 'Session regression question?',
            'answer' => 'Session regression answer.',
            'is_visible' => true,
        ])->assertCreated();
        $id = $created->json('data.id');
        $this->spa($device, 'PUT', "/api/v1/admin/platform/faqs/{$id}", ['is_visible' => false])
            ->assertOk()->assertJsonPath('data.is_visible', false);
        $this->assertDatabaseHas('faqs', ['id' => $id, 'is_visible' => false]);
        $this->assertSame(0, $this->admin->tokens()->count());

        $this->spa($device, 'POST', '/api/v1/auth/session/logout')->assertOk();
        $this->spa($device, 'PUT', "/api/v1/admin/platform/faqs/{$id}", ['is_visible' => true])
            ->assertUnauthorized();
        $this->assertDatabaseHas('faqs', ['id' => $id, 'is_visible' => false]);
        $this->spa($device, 'GET', '/api/v1/public/platform/faqs')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_route_table_keeps_the_authentication_boundaries(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();

            if (str_starts_with($uri, 'api/v1/admin')) {
                $this->assertContains('auth:sanctum', $middleware, $uri);
                $this->assertContains('admin.access', $middleware, $uri);
                $checked++;
            }

            if (str_starts_with($uri, 'api/v1/auth/session') || $uri === 'api/v1/auth/csrf') {
                $this->assertContains('admin.spa', $middleware, $uri);
                $checked++;
            }

            // Ability middleware alone trusts TransientToken::can(): only on Bearer-only routes.
            foreach ($middleware as $name) {
                if (is_string($name) && (str_starts_with($name, 'abilities:') || str_starts_with($name, 'ability:'))) {
                    $this->assertContains('auth.bearer-only', $middleware, "{$uri} uses {$name} without auth.bearer-only");
                }
            }

            if (in_array($uri, ['api/v1/auth/login', 'api/v1/auth/login/verify', 'api/v1/auth/login/resend', 'api/v1/auth/refresh', 'api/v1/auth/logout'], true)) {
                $this->assertContains('auth.bearer-only', $middleware, $uri);
            }

            if (in_array($uri, ['api/v1/auth/me', 'api/v1/auth/change-password', 'api/v1/auth/change-email', 'api/v1/auth/change-phone', 'api/v1/auth/change-email/verify', 'api/v1/auth/change-phone/verify'], true)) {
                $this->assertContains('admin.access', $middleware, $uri);
            }
        }

        $this->assertGreaterThan(60, $checked);
    }

    private function spaWithoutOrigin(array $device, string $method, string $uri)
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('auth.driver');
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->withCredentials()->withCookie((string) config('session.cookie'), $device['cookie']);

        return $this->json($method, $uri);
    }
}
