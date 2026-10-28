<?php

namespace Tests\Feature;

use App\Models\Hero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Production HTTP policy: CORS for the confirmed React origins (credentials only for the Admin SPA),
 * secret-free error responses with APP_DEBUG=false, and public image URLs that follow the
 * scheme and host of the incoming request (so HTTPS must reach PHP as HTTPS).
 */
class ProductionHttpPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'https://mrashraf.net';

    private const ADMIN = 'https://manage8.mrashraf.net';

    protected function setUp(): void
    {
        parent::setUp();

        // The production list, whatever a local .env sets for development.
        config(['cors.allowed_origins' => [self::PUBLIC, self::ADMIN]]);
    }

    /** The config file evaluated with CORS_ALLOWED_ORIGINS set to $value (null: unset). */
    private function corsConfigWith(?string $value): array
    {
        $saved = [getenv('CORS_ALLOWED_ORIGINS'), $_ENV['CORS_ALLOWED_ORIGINS'] ?? null, $_SERVER['CORS_ALLOWED_ORIGINS'] ?? null];
        putenv($value === null ? 'CORS_ALLOWED_ORIGINS' : "CORS_ALLOWED_ORIGINS={$value}");
        unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
        if ($value !== null) {
            $_ENV['CORS_ALLOWED_ORIGINS'] = $_SERVER['CORS_ALLOWED_ORIGINS'] = $value;
        }

        try {
            return require config_path('cors.php');
        } finally {
            putenv($saved[0] === false ? 'CORS_ALLOWED_ORIGINS' : "CORS_ALLOWED_ORIGINS={$saved[0]}");
            unset($_ENV['CORS_ALLOWED_ORIGINS'], $_SERVER['CORS_ALLOWED_ORIGINS']);
            if ($saved[1] !== null) {
                $_ENV['CORS_ALLOWED_ORIGINS'] = $saved[1];
            }
            if ($saved[2] !== null) {
                $_SERVER['CORS_ALLOWED_ORIGINS'] = $saved[2];
            }
        }
    }

    private function preflight(string $origin, string $uri = '/api/v1/admin/products', string $method = 'GET')
    {
        return $this->call('OPTIONS', $uri, [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);
    }

    public function test_default_origins_are_the_production_public_site_and_admin_dashboard(): void
    {
        $config = $this->corsConfigWith(null);

        $this->assertSame([self::PUBLIC, self::ADMIN], $config['allowed_origins']);
        $this->assertSame([], $config['allowed_origins_patterns']);
        $this->assertFalse($config['supports_credentials']);
    }

    public function test_preflight_from_an_allowed_origin_allows_the_bearer_header(): void
    {
        foreach ([self::PUBLIC, self::ADMIN] as $origin) {
            foreach (['GET', 'POST', 'PATCH', 'DELETE'] as $method) {
                $response = $this->preflight($origin, '/api/v1/admin/products', $method);

                $response->assertNoContent();
                $response->assertHeader('Access-Control-Allow-Origin', $origin);
                $this->assertStringContainsString('authorization', strtolower((string) $response->headers->get('Access-Control-Allow-Headers')));
                $this->assertStringContainsString($method, (string) $response->headers->get('Access-Control-Allow-Methods'));
                // Credentials (the SPA session cookie) only for the exact Admin SPA origin.
                $origin === self::ADMIN
                    ? $response->assertHeader('Access-Control-Allow-Credentials', 'true')
                    : $response->assertHeaderMissing('Access-Control-Allow-Credentials');
            }
        }
    }

    public function test_other_origins_get_no_cors_permission(): void
    {
        foreach (['https://www.mrashraf.net', 'http://mrashraf.net', 'https://evil.example', 'https://mrashraf.net.evil.example', 'http://localhost:5173'] as $origin) {
            $this->preflight($origin)->assertHeaderMissing('Access-Control-Allow-Origin');
            $this->withHeaders(['Origin' => $origin])->getJson('/api/v1/public/platform/hero')
                ->assertOk()
                ->assertHeaderMissing('Access-Control-Allow-Origin');
        }
    }

    public function test_the_production_list_with_the_vercel_testing_site_allows_exactly_that_origin(): void
    {
        $vercel = 'https://mr-ashraf.vercel.app';
        config(['cors.allowed_origins' => $this->corsConfigWith(self::PUBLIC.','.self::ADMIN.','.$vercel)['allowed_origins']]);

        foreach ([self::PUBLIC, self::ADMIN, $vercel] as $origin) {
            $this->preflight($origin, '/api/v1/public/products')->assertNoContent()->assertHeader('Access-Control-Allow-Origin', $origin);
        }
        // No wildcard: other Vercel deployments and look-alike hosts stay rejected.
        foreach (['https://evil.vercel.app', 'https://mr-ashraf-git-x.vercel.app', 'http://mr-ashraf.vercel.app', 'http://localhost:5173'] as $origin) {
            $this->preflight($origin, '/api/v1/public/products')->assertHeaderMissing('Access-Control-Allow-Origin');
        }
    }

    public function test_actual_requests_from_an_allowed_origin_carry_the_origin(): void
    {
        $this->withHeaders(['Origin' => self::PUBLIC])->getJson('/api/v1/public/platform/hero')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::PUBLIC)
            ->assertHeaderMissing('Access-Control-Allow-Credentials');

        // Errors carry it too, so the client can read the JSON envelope (401, 422, 429...).
        $this->withHeaders(['Origin' => self::ADMIN])->getJson('/api/v1/admin/products')
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', self::ADMIN);
    }

    public function test_the_environment_list_is_trimmed_and_ignores_empty_entries(): void
    {
        $config = $this->corsConfigWith(' https://mrashraf.net/ ,https://manage8.mrashraf.net,, http://localhost:5173 ');

        $this->assertSame([self::PUBLIC, self::ADMIN, 'http://localhost:5173'], $config['allowed_origins']);
    }

    public function test_an_unexpected_error_reveals_nothing_with_debug_off_or_on(): void
    {
        Route::get('/api/v1/__production-policy-error', fn () => throw new RuntimeException('secret detail /home/user/.env'));

        foreach ([false, true] as $debug) {
            config(['app.debug' => $debug]);

            $response = $this->getJson('/api/v1/__production-policy-error');

            $response->assertStatus(500)->assertExactJson([
                'success' => false,
                'message' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.',
                'errors' => [],
            ]);
            $this->assertStringNotContainsString('secret detail', $response->getContent());
        }
    }

    public function test_public_image_urls_follow_the_request_scheme_and_host(): void
    {
        Hero::query()->whereKey(1)->update(['title' => 'عنوان', 'description' => 'وصف', 'image' => 'heroes/hero.webp']);

        $this->getJson('https://api.mrashraf.net/api/v1/public/platform/hero')
            ->assertOk()
            ->assertJsonPath('data.image', 'https://api.mrashraf.net/storage/heroes/hero.webp');

        // Plain HTTP reaching PHP produces http:// URLs (mixed content on the HTTPS sites):
        // TLS terminated by a proxy must be reported to Laravel as HTTPS.
        $this->getJson('http://api.mrashraf.net/api/v1/public/platform/hero')
            ->assertJsonPath('data.image', 'http://api.mrashraf.net/storage/heroes/hero.webp');
    }
}
