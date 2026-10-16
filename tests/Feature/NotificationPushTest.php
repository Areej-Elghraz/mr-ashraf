<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\PlatformNotification;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\NotificationPushService;
use App\Services\NotificationService;
use App\Services\ProductService;
use App\Services\SupplierService;
use App\Support\Fcm\FcmAccessTokenProvider;
use App\Support\Fcm\FcmAuthenticationException;
use App\Support\Fcm\FcmClient;
use App\Support\Fcm\FcmCredentials;
use App\Support\Fcm\FcmSendResult;
use App\Support\Fcm\GoogleServiceAccountTokenProvider;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * notifications:push — FCM HTTP v1 topic pushes, at most once per published notification.
 * Every Firebase request is faked (Http::preventStrayRequests); no real push is ever sent.
 */
class NotificationPushTest extends TestCase
{
    use RefreshDatabase;

    private const T0 = '2026-11-01 10:00:00';

    private const FCM = 'https://fcm.googleapis.com/v1/projects/test-project/messages:send';

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    private FakeTokenProvider $tokens;

    private string $credentials;

    private array $fcmQueue = [];

    private mixed $fcmAlways = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Http::preventStrayRequests();
        $this->fakeFcm();
        $this->travelTo(Carbon::parse(self::T0));

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplier = Supplier::factory()->create(['name' => 'معرض النور', 'is_verified' => false]);
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg']);

        // A readable placeholder file: the guard only checks readability, the token provider is faked.
        $this->credentials = tempnam(sys_get_temp_dir(), 'fcm-test-');
        file_put_contents($this->credentials, '{}');

        $this->tokens = new FakeTokenProvider;
        $this->app->instance(FcmAccessTokenProvider::class, $this->tokens);

        $this->enableFcm();
    }

    protected function tearDown(): void
    {
        @unlink($this->credentials);

        parent::tearDown();
    }

    /*
    | Helpers
    */

    private function enableFcm(array $overrides = []): void
    {
        config(array_merge([
            'services.fcm.enabled' => true,
            'services.fcm.project_id' => 'test-project',
            'services.fcm.topic' => 'mr_ashraf_testing',
            'services.fcm.credentials' => $this->credentials,
        ], $overrides));
    }

    private function admin(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders($this->headers)->json($method, "/api/v1/admin/{$uri}", $data)->assertSuccessful();
    }

    /** A Product Featured now through the admin API: recorded and published. */
    private function publishedProduct(string $name = 'كنبة مودرن'): array
    {
        $product = Product::factory()->create(['supplier_id' => $this->supplier->id, 'category_id' => $this->category->id, 'name' => $name]);
        $this->admin('PATCH', "products/{$product->id}", [
            'featured_from' => now()->subHour()->toIso8601ZuluString(),
            'featured_until' => now()->addDays(2)->toIso8601ZuluString(),
        ]);

        $notification = PlatformNotification::where('product_id', $product->id)->sole();
        $this->assertNotNull($notification->published_seq);

        return [$product, $notification];
    }

    /** The next FCM requests get these responses, in order. */
    private function fcmResponds(...$responses): void
    {
        array_push($this->fcmQueue, ...$responses);
    }

    /** Every FCM request (once the queue is empty) gets this response. */
    private function fcmAlways($response): void
    {
        $this->fcmQueue = [];
        $this->fcmAlways = $response;
    }

    /**
     * The ONE fake for the FCM endpoint (re-faking would append stubs, not replace them).
     * An unexpected request gets a distinctive 599, never a success.
     */
    private function fakeFcm(): void
    {
        Http::fake(['fcm.googleapis.com/*' => function (Request $request) {
            $next = $this->fcmQueue !== [] ? array_shift($this->fcmQueue) : ($this->fcmAlways ?? Http::response('UNEXPECTED FCM REQUEST', 599));

            return $next instanceof \Closure ? $next($request) : $next;
        }]);
    }

    private function fcmError(int $status, string $rpcStatus, ?string $errorCode = null, array $headers = [])
    {
        return Http::response(['error' => array_filter([
            'code' => $status,
            'status' => $rpcStatus,
            'details' => $errorCode ? [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => $errorCode]] : null,
        ])], $status, $headers);
    }

    /**
     * A response-less transfer failure as Guzzle 8's cURL handler raises it.
     *
     * @param  class-string<TransferException>  $exception
     */
    private function transportFailure(string $exception, ?int $errno)
    {
        return fn (Request $request) => Create::rejectionFor(new $exception(
            $errno === null ? 'simulated transfer failure' : "cURL error {$errno}: simulated (see https://curl.se/libcurl/c/libcurl-errors.html)",
            $request->toPsrRequest(),
        ));
    }

    private function push(): array
    {
        return app(NotificationPushService::class)->run();
    }

    private function state(PlatformNotification $notification): array
    {
        $row = $notification->fresh();

        return [$row->push_state, $row->push_attempts, $row->push_last_error];
    }

    /*
    | Success, payload, at most once
    */

    public function test_a_published_visible_notification_is_pushed_once_with_the_snapshot_payload(): void
    {
        [$product, $notification] = $this->publishedProduct();
        $this->fcmResponds(Http::response(['name' => 'projects/test-project/messages/1']));

        $summary = $this->push();

        $this->assertSame(1, $summary['sent']);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($notification, $product) {
            $message = $request['message'];

            return $request->url() === self::FCM
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer token-1')
                && $message['topic'] === 'mr_ashraf_testing'
                && $message['notification'] === ['title' => 'منتج مميز جديد', 'body' => 'كنبة مودرن']
                && $message['data'] === [
                    'notification_id' => (string) $notification->id,
                    'type' => 'product_featured',
                    'subject_type' => 'product',
                    'subject_id' => (string) $product->id,
                    'published_seq' => '1',
                    'image_url' => '', // no image (and APP_URL is http in tests)
                ]
                && $message['android'] === ['priority' => 'high', 'ttl' => '3600s', 'notification' => ['channel_id' => 'mr_ashraf_notifications']]
                && $message['apns']['headers']['apns-priority'] === '10'
                && $message['apns']['headers']['apns-expiration'] === (string) now()->addHour()->getTimestamp()
                && $message['apns']['payload'] === ['aps' => ['sound' => 'default']];
        });

        $row = $notification->fresh();
        $this->assertSame([PlatformNotification::PUSH_SENT, 1, null], $this->state($notification));
        $this->assertTrue($row->pushed_at->eq(now()));

        // Never again: later runs, hide/show, a later sync.
        $this->admin('POST', "products/{$product->id}/hide");
        $this->admin('POST', "products/{$product->id}/show");
        app(NotificationService::class)->sync();
        $this->travel(5)->minutes();
        $this->push();
        Http::assertSentCount(1);
    }

    public function test_an_https_subject_image_is_sent_for_android_ios_and_the_app(): void
    {
        URL::forceRootUrl('https://api.mrashraf.example');
        URL::forceScheme('https');
        [$product, $notification] = $this->publishedProduct();
        ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/sofa.jpg', 'is_primary' => true]);
        $this->fcmResponds(Http::response(['name' => 'm']));

        $this->push();

        $image = 'https://api.mrashraf.example/storage/product_images/sofa.jpg';
        Http::assertSent(fn (Request $request) => $request['message']['notification']['image'] === $image
            && $request['message']['apns']['fcm_options'] === ['image' => $image]
            && $request['message']['apns']['payload']['aps']['mutable-content'] === 1
            && $request['message']['apns']['payload']['aps']['sound'] === 'default'
            && $request['message']['data']['image_url'] === $image
            && $request['message']['android']['notification'] === ['channel_id' => 'mr_ashraf_notifications']);
        $this->assertSame(PlatformNotification::PUSH_SENT, $notification->fresh()->push_state);
    }

    public function test_the_supplier_logo_is_the_image_of_a_verification_push(): void
    {
        URL::forceRootUrl('https://api.mrashraf.example');
        URL::forceScheme('https');
        $this->supplier->update(['logo' => 'suppliers/logos/nour.png']);
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");
        $this->fcmResponds(Http::response(['name' => 'm']));

        $this->push();

        Http::assertSent(fn (Request $request) => $request['message']['notification']['image'] === 'https://api.mrashraf.example/storage/suppliers/logos/nour.png'
            && $request['message']['data']['image_url'] === 'https://api.mrashraf.example/storage/suppliers/logos/nour.png');
    }

    public function test_no_image_is_sent_when_the_url_is_not_https_or_there_is_no_image(): void
    {
        // Tests run with APP_URL = http://localhost: a device could not load it.
        [$product] = $this->publishedProduct('http');
        ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/x.jpg', 'is_primary' => true]);
        $this->supplier->update(['logo' => null]);
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");
        $this->fcmAlways(Http::response(['name' => 'm']));

        $this->push();

        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $message = $request['message'];
            $this->assertArrayNotHasKey('image', $message['notification']);
            $this->assertArrayNotHasKey('fcm_options', $message['apns']);
            $this->assertSame(['sound' => 'default'], $message['apns']['payload']['aps']);
            $this->assertSame('', $message['data']['image_url']);
        }
    }

    public function test_dry_run_shows_the_image_without_sending(): void
    {
        URL::forceRootUrl('https://api.mrashraf.example');
        URL::forceScheme('https');
        [$product] = $this->publishedProduct();
        ProductImage::create(['product_id' => $product->id, 'path' => 'product_images/sofa.jpg', 'is_primary' => true]);

        $candidate = app(NotificationPushService::class)->dryRun()['candidates'][0];

        $this->assertSame('https://api.mrashraf.example/storage/product_images/sofa.jpg', $candidate['message']['notification']['image']);
        Http::assertNothingSent();
        $this->assertSame(0, $this->tokens->fetches);
    }

    public function test_supplier_verification_is_pushed_with_its_subject(): void
    {
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");
        $this->fcmResponds(Http::response(['name' => 'm']));

        $this->push();

        Http::assertSent(fn (Request $request) => $request['message']['data']['subject_type'] === 'supplier'
            && $request['message']['data']['subject_id'] === (string) $this->supplier->id
            && $request['message']['notification']['body'] === 'معرض النور');
    }

    public function test_feed_publication_and_admin_responses_are_unchanged_by_pushing(): void
    {
        [$product] = $this->publishedProduct();
        $before = $this->getJson('/api/v1/public/notifications')->assertOk()->json();
        $count = $this->getJson('/api/v1/public/notifications/new-count?after_id=0')->json();

        $this->fcmResponds(Http::response(['name' => 'm']));
        $this->push();

        $this->assertSame($before, $this->getJson('/api/v1/public/notifications')->json());
        $this->assertSame($count, $this->getJson('/api/v1/public/notifications/new-count?after_id=0')->json());
        $this->assertSame(['id', 'type', 'title', 'body', 'subject', 'image_url', 'published_at'], array_keys($before['data'][0]));
        $this->assertSame(1, PlatformNotification::latestPublishedSeq());
    }

    /*
    | Authentication
    */

    public function test_a_token_failure_consumes_nothing(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->tokens->fail = true;

        $summary = $this->push();

        $this->assertSame('auth_failed', $summary['status']);
        Http::assertNothingSent();
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification));
    }

    public function test_401_refreshes_the_token_once_and_resends_the_same_claim(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->fcmResponds($this->fcmError(401, 'UNAUTHENTICATED'), Http::response(['name' => 'm']));

        $this->push();

        Http::assertSentCount(2);
        $sent = Http::recorded();
        $this->assertTrue($sent[0][0]->hasHeader('Authorization', 'Bearer token-1'));
        $this->assertTrue($sent[1][0]->hasHeader('Authorization', 'Bearer token-2'));
        $this->assertSame([PlatformNotification::PUSH_SENT, 1, null], $this->state($notification));
    }

    public function test_401_after_a_refresh_is_a_definite_retry(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->fcmResponds($this->fcmError(401, 'UNAUTHENTICATED'), $this->fcmError(401, 'UNAUTHENTICATED'));

        $this->push();

        $this->assertSame([PlatformNotification::PUSH_RETRY, 1, 'unauthenticated'], $this->state($notification));
    }

    /*
    | Definite failures: retried with backoff, never beyond the limits
    */

    public function test_definite_rejections_are_retried_with_backoff_then_sent(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->fcmResponds($this->fcmError(503, 'UNAVAILABLE', 'UNAVAILABLE'), Http::response(['name' => 'm']));

        $this->push();
        $row = $notification->fresh();
        $this->assertSame([PlatformNotification::PUSH_RETRY, 1, 'http_503'], $this->state($notification));
        $this->assertTrue($row->push_next_attempt_at->eq(now()->addMinute()));

        $this->travel(30)->seconds();
        $this->push();
        Http::assertSentCount(1);

        $this->travel(30)->seconds();
        $this->push();
        Http::assertSentCount(2);
        $this->assertSame([PlatformNotification::PUSH_SENT, 2, null], $this->state($notification));
    }

    public function test_quota_rejection_honours_retry_after(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->fcmResponds($this->fcmError(429, 'RESOURCE_EXHAUSTED', 'QUOTA_EXCEEDED', ['Retry-After' => '300']));

        $this->push();

        $this->assertSame([PlatformNotification::PUSH_RETRY, 1, 'http_429'], $this->state($notification));
        $this->assertTrue($notification->fresh()->push_next_attempt_at->eq(now()->addSeconds(300)));
    }

    public function test_configuration_rejections_and_unsent_network_failures_are_retryable(): void
    {
        $cases = [
            [$this->fcmError(403, 'PERMISSION_DENIED', 'SENDER_ID_MISMATCH'), 'config_http_403'],
            [$this->fcmError(404, 'NOT_FOUND'), 'config_http_404'],
            [Http::failedConnection(), 'network_not_sent:6'],
            [$this->transportFailure(ConnectException::class, 7), 'network_not_sent:7'],
            [$this->transportFailure(ConnectException::class, 35), 'network_not_sent:35'],
            [$this->transportFailure(ConnectTimeoutException::class, 28), 'network_not_sent:28'],
            [Http::response('', 429), 'http_429'],
        ];

        foreach ($cases as $i => [$response, $code]) {
            [, $notification] = $this->publishedProduct("منتج {$i}");
            $this->fcmAlways($response);

            $this->push();

            $this->assertSame([PlatformNotification::PUSH_RETRY, 1, $code], $this->state($notification), $code);
            $this->travel(2)->minutes(); // past this row's backoff; the next row is the oldest due one
            DB::table('platform_notifications')->where('id', $notification->id)->update(['push_state' => 'sent']);
        }
    }

    public function test_backoff_schedule_and_attempt_limit(): void
    {
        [, $notification] = $this->publishedProduct();
        $this->fcmAlways($this->fcmError(503, 'UNAVAILABLE'));
        $expectedDelays = [1, 2, 5, 10];

        foreach ($expectedDelays as $attempt => $minutes) {
            $this->push();
            $row = $notification->fresh();
            $this->assertSame([PlatformNotification::PUSH_RETRY, $attempt + 1], [$row->push_state, $row->push_attempts]);
            $this->assertTrue($row->push_next_attempt_at->eq(now()->addMinutes($minutes)), "delay after attempt {$attempt}");
            $this->travel($minutes)->minutes();
        }

        $this->push();
        $this->assertSame([PlatformNotification::PUSH_FAILED, 5, 'max_attempts:http_503'], $this->state($notification));
        Http::assertSentCount(5);

        $this->travel(10)->minutes();
        $this->push();
        Http::assertSentCount(5);
    }

    /*
    | Permanent and ambiguous outcomes: never retried
    */

    public function test_permanent_and_ambiguous_outcomes_are_final(): void
    {
        $cases = [
            [$this->fcmError(400, 'INVALID_ARGUMENT'), PlatformNotification::PUSH_FAILED, 'http_400'],
            [Http::response('', 408), PlatformNotification::PUSH_UNKNOWN, 'http_408'],
            [Http::response('', 301, ['Location' => 'https://elsewhere.example/messages:send']), PlatformNotification::PUSH_UNKNOWN, 'http_301'],
            [$this->fcmError(500, 'INTERNAL', 'INTERNAL'), PlatformNotification::PUSH_UNKNOWN, 'http_500'],
            [Http::response('Bad Gateway', 502), PlatformNotification::PUSH_UNKNOWN, 'http_502'],
            [Http::response('', 504), PlatformNotification::PUSH_UNKNOWN, 'http_504'],
            [Http::response('<html>proxy</html>', 503), PlatformNotification::PUSH_UNKNOWN, 'http_503'],
            [$this->transportFailure(NetworkTimeoutException::class, 28), PlatformNotification::PUSH_UNKNOWN, 'network_ambiguous:28'],
            [$this->transportFailure(NetworkException::class, 55), PlatformNotification::PUSH_UNKNOWN, 'network_ambiguous:55'],
            [$this->transportFailure(NetworkException::class, 56), PlatformNotification::PUSH_UNKNOWN, 'network_ambiguous:56'],
            [$this->transportFailure(NetworkException::class, 52), PlatformNotification::PUSH_UNKNOWN, 'network_ambiguous:52'],
            [$this->transportFailure(RequestException::class, null), PlatformNotification::PUSH_UNKNOWN, 'network_ambiguous'],
        ];

        foreach ($cases as $i => [$response, $state, $code]) {
            [, $notification] = $this->publishedProduct("منتج {$i}");
            $this->fcmAlways($response);
            $sentBefore = count(Http::recorded());

            $this->push();
            $this->assertSame([$state, 1, $code], $this->state($notification), $code);

            $this->travel(20)->minutes();
            $this->push();
            $this->assertSame([$state, 1, $code], $this->state($notification), "{$code} is never retried");
            $this->assertCount($sentBefore + 1, Http::recorded(), $code);
            $this->travelTo(Carbon::parse(self::T0));
        }
    }

    /*
    | Crash recovery and claim fencing
    */

    public function test_a_stale_sending_claim_is_recovered_as_unknown_and_never_sent(): void
    {
        [, $stale] = $this->publishedProduct('قديم');
        [, $fresh] = $this->publishedProduct('حديث');
        DB::table('platform_notifications')->where('id', $stale->id)->update(['push_state' => 'sending', 'push_attempts' => 1, 'push_last_attempted_at' => now()->subMinutes(6)]);
        DB::table('platform_notifications')->where('id', $fresh->id)->update(['push_state' => 'sending', 'push_attempts' => 1, 'push_last_attempted_at' => now()->subMinutes(2)]);

        $summary = $this->push();

        $this->assertSame(1, $summary['recovered_unknown']);
        $this->assertSame([PlatformNotification::PUSH_UNKNOWN, 1, 'stale_sending'], $this->state($stale));
        $this->assertSame([PlatformNotification::PUSH_SENDING, 1, null], $this->state($fresh), 'An in-flight claim is not touched.');
        Http::assertNothingSent();
    }

    public function test_an_outcome_is_not_recorded_over_a_claim_taken_over_meanwhile(): void
    {
        [, $notification] = $this->publishedProduct();
        Log::spy();

        // The request "takes" longer than the stale window: recovery ran elsewhere meanwhile.
        $this->app->instance(FcmClient::class, new class($notification->id) extends FcmClient
        {
            public function __construct(private int $id) {}

            public function send(array $message, string $accessToken): FcmSendResult
            {
                DB::table('platform_notifications')->where('id', $this->id)->update(['push_state' => 'unknown', 'push_last_error' => 'stale_sending']);

                return FcmSendResult::sent();
            }
        });

        $this->push();

        $this->assertSame([PlatformNotification::PUSH_UNKNOWN, 1, 'stale_sending'], $this->state($notification));
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'claim was taken over'))->once();
    }

    public function test_a_row_claimed_by_another_process_is_skipped(): void
    {
        [, $first] = $this->publishedProduct('أول');
        [, $second] = $this->publishedProduct('ثاني');

        // While this run sends the first one, another process claims the second one.
        $this->app->instance(FcmClient::class, new class($second->id) extends FcmClient
        {
            public int $sends = 0;

            public function __construct(private int $other) {}

            public function send(array $message, string $accessToken): FcmSendResult
            {
                $this->sends++;
                DB::table('platform_notifications')->where('id', $this->other)->update(['push_state' => 'sending', 'push_attempts' => 1, 'push_last_attempted_at' => now()]);

                return FcmSendResult::sent();
            }
        });

        $summary = $this->push();

        $this->assertSame(['sent' => 1, 'skipped_claims' => 1], ['sent' => $summary['sent'], 'skipped_claims' => $summary['skipped_claims']]);
        $this->assertSame(1, app(FcmClient::class)->sends);
        $this->assertSame([PlatformNotification::PUSH_SENT, 1, null], $this->state($first));
        $this->assertSame([PlatformNotification::PUSH_SENDING, 1, null], $this->state($second));
    }

    /*
    | Visibility: deferral, restoration, deletion, supersession, maximum age
    */

    public function test_a_temporarily_hidden_notification_is_deferred_and_sent_when_visible_again(): void
    {
        [$product, $notification] = $this->publishedProduct();
        $this->admin('POST', "products/{$product->id}/hide");
        $this->fcmResponds(Http::response(['name' => 'm']));

        $this->push();
        Http::assertNothingSent();
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification), 'Deferred: no attempt consumed.');

        $this->travel(40)->minutes();
        $this->admin('POST', "products/{$product->id}/show");
        $this->push();

        Http::assertSentCount(1);
        $this->assertSame([PlatformNotification::PUSH_SENT, 1, null], $this->state($notification));
    }

    public function test_hidden_beyond_the_maximum_age_expires_and_is_never_sent(): void
    {
        [$product, $notification] = $this->publishedProduct();
        $this->admin('POST', "suppliers/{$this->supplier->id}/hide");

        $this->travel(61)->minutes();
        $this->assertSame(1, $this->push()['expired']);
        $this->assertSame([PlatformNotification::PUSH_EXPIRED, 0, 'not_visible'], $this->state($notification));

        $this->admin('POST', "suppliers/{$this->supplier->id}/show");
        $this->push();
        Http::assertNothingSent();
        unset($product);
    }

    public function test_superseded_and_deleted_subjects_are_never_sent(): void
    {
        [$cancelled, $superseded] = $this->publishedProduct('ملغي');
        [$deleted, $forceDeleted] = $this->publishedProduct('محذوف');
        $this->admin('POST', "products/{$cancelled->id}/cancel-featured");
        $this->admin('DELETE', "products/{$deleted->id}/force", ['confirm' => true]);

        $this->push();
        Http::assertNothingSent();

        $this->travel(61)->minutes();
        $this->push();
        $this->assertSame([PlatformNotification::PUSH_EXPIRED, 0, 'not_visible'], $this->state($superseded));
        $this->assertSame([PlatformNotification::PUSH_EXPIRED, 0, 'subject_deleted'], $this->state($forceDeleted));
        Http::assertNothingSent();
    }

    public function test_an_outage_longer_than_the_maximum_age_expires_without_sending(): void
    {
        [, $notification] = $this->publishedProduct();

        $this->travel(61)->minutes();
        $this->push();

        $this->assertSame([PlatformNotification::PUSH_EXPIRED, 0, 'expired'], $this->state($notification));
        Http::assertNothingSent();
    }

    public function test_unpublished_recorded_notifications_are_never_pushed(): void
    {
        $product = Product::factory()->create(['supplier_id' => $this->supplier->id, 'category_id' => $this->category->id]);
        $this->admin('POST', "products/{$product->id}/hide");
        $this->admin('PATCH', "products/{$product->id}", ['featured_from' => now()->subHour()->toIso8601ZuluString(), 'featured_until' => now()->addDay()->toIso8601ZuluString()]);
        $notification = PlatformNotification::sole();
        $this->assertNull($notification->published_seq);

        $this->push();
        $this->travel(2)->hours();
        $this->push();

        Http::assertNothingSent();
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification), 'Unpublished rows are not expired either.');
    }

    /*
    | Bounds: batch, deadline, circuit breaker
    */

    public function test_batch_size_and_publication_order(): void
    {
        config(['mr_ashraf.push.batch_size' => 3]);
        foreach (range(1, 5) as $i) {
            $this->publishedProduct("منتج {$i}");
        }
        $this->fcmAlways(Http::response(['name' => 'm']));

        $this->assertSame(3, $this->push()['sent']);
        $this->assertSame(2, $this->push()['sent']);

        $this->assertSame(['1', '2', '3', '4', '5'], collect(Http::recorded())->map(fn ($pair) => $pair[0]['message']['data']['published_seq'])->all());
    }

    public function test_the_run_deadline_stops_claiming_and_leaves_the_rest_untouched(): void
    {
        [, $notification] = $this->publishedProduct();
        config(['mr_ashraf.push.run_deadline_seconds' => 0]);

        $this->assertSame('deadline', $this->push()['stopped']);

        Http::assertNothingSent();
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification));
    }

    public function test_the_circuit_breaker_stops_after_three_consecutive_failures(): void
    {
        $notifications = [];
        foreach (range(1, 5) as $i) {
            $notifications[] = $this->publishedProduct("منتج {$i}")[1];
        }
        $this->fcmResponds(
            $this->fcmError(503, 'UNAVAILABLE'),
            Http::response(['name' => 'm']),          // resets the counter
            $this->fcmError(503, 'UNAVAILABLE'),
            $this->fcmError(500, 'INTERNAL'),         // unknown counts too
            $this->fcmError(503, 'UNAVAILABLE'),
        );

        $summary = $this->push();
        $this->assertSame('circuit_breaker', $summary['stopped']);
        Http::assertSentCount(5);

        config(['mr_ashraf.push.breaker_failures' => 2]);
        $this->travelTo(Carbon::parse(self::T0));
        $sixth = $this->publishedProduct('سادس')[1];
        $seventh = $this->publishedProduct('سابع')[1];
        $eighth = $this->publishedProduct('ثامن')[1];
        $this->fcmResponds($this->fcmError(503, 'UNAVAILABLE'), $this->fcmError(503, 'UNAVAILABLE'));

        $this->assertSame('circuit_breaker', $this->push()['stopped']);
        $this->assertSame(PlatformNotification::PUSH_RETRY, $sixth->fresh()->push_state);
        $this->assertSame(PlatformNotification::PUSH_RETRY, $seventh->fresh()->push_state);
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($eighth), 'Not claimed after the breaker opened.');
        unset($notifications);
    }

    /*
    | Guards: disabled, topic / environment, configuration
    */

    public function test_disabled_by_default_and_when_disabled_nothing_happens(): void
    {
        $this->assertFalse((bool) env('FCM_ENABLED'), 'phpunit.xml forces FCM_ENABLED=false');
        [, $notification] = $this->publishedProduct();
        config(['services.fcm.enabled' => false]);

        $this->assertSame(['status' => 'disabled'], $this->push());
        $this->artisan('notifications:push')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, $this->tokens->fetches);
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification));
    }

    public function test_the_production_topic_is_refused_outside_production_and_vice_versa(): void
    {
        [, $notification] = $this->publishedProduct();

        $this->enableFcm(['services.fcm.topic' => 'mr_ashraf_production']);
        $this->assertSame(['status' => 'topic_not_allowed_for_environment'], $this->push());
        $this->artisan('notifications:push')->assertFailed();

        $this->enableFcm(['services.fcm.topic' => 'something_else']);
        $this->assertSame('topic_not_allowed_for_environment', $this->push()['status']);

        $this->app['env'] = 'production';
        $this->enableFcm(['services.fcm.topic' => 'mr_ashraf_testing']);
        $this->assertSame('topic_not_allowed_for_environment', $this->push()['status']);

        Http::assertNothingSent();
        $this->assertSame(0, $this->tokens->fetches);
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notification));

        // Production + production topic is allowed (still faked here).
        $this->enableFcm(['services.fcm.topic' => 'mr_ashraf_production']);
        $this->fcmResponds(Http::response(['name' => 'm']));
        $this->push();
        Http::assertSent(fn (Request $request) => $request['message']['topic'] === 'mr_ashraf_production');
    }

    public function test_missing_configuration_blocks_without_leaking_secrets(): void
    {
        $this->publishedProduct();
        Log::spy();

        $this->enableFcm(['services.fcm.project_id' => '']);
        $this->assertSame('missing_project_id', $this->push()['status']);

        $this->enableFcm(['services.fcm.credentials' => $this->credentials.'.missing']);
        $this->assertSame('credentials_unreadable', $this->push()['status']);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => ! str_contains($message.json_encode($context), $this->credentials))->twice();
    }

    public function test_logs_never_contain_tokens_or_credential_paths(): void
    {
        $entries = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$entries) {
            // Raw values (print_r): JSON would escape the backslashes of a Windows path and hide it.
            $entries[] = $event->message.' '.print_r($event->context, true);
        });

        $this->publishedProduct('أ');
        $this->publishedProduct('ب');
        $this->publishedProduct('ج');
        $this->fcmResponds(
            $this->fcmError(401, 'UNAUTHENTICATED'), $this->fcmError(401, 'UNAUTHENTICATED'),
            $this->fcmError(500, 'INTERNAL'),
            $this->fcmError(400, 'INVALID_ARGUMENT'),
        );
        $this->push();

        $this->tokens->fail = true;
        [, $next] = $this->publishedProduct('د');
        $this->push();

        $inside = storage_path('framework/testing/fcm-log-check.json');
        @mkdir(dirname($inside), 0777, true);
        file_put_contents($inside, '{"private_key":"-----BEGIN PRIVATE KEY-----x"}');
        try {
            $this->enableFcm(['services.fcm.credentials' => $inside]);
            $this->push();
            $this->enableFcm(['services.fcm.project_id' => '']);
            $this->push();
        } finally {
            @unlink($inside);
        }

        $this->assertGreaterThanOrEqual(5, count($entries), implode("\n", $entries));
        $secrets = ['token-1', 'token-2', 'token-', 'Bearer', $this->credentials, $inside, str_replace('\\', '/', $inside), base_path(), 'PRIVATE KEY', 'private_key'];
        foreach ($entries as $entry) {
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $entry, "Log entry leaks a secret: {$entry}");
            }
        }
        unset($next);
    }

    /*
    | Outage isolation
    */

    public function test_an_fcm_outage_never_affects_admin_writes_publication_or_the_feed(): void
    {
        $this->fcmAlways(Http::failedConnection());
        [$product] = $this->publishedProduct();

        $this->push();
        $this->admin('POST', "products/{$product->id}/hide");
        $this->admin('POST', "products/{$product->id}/show");
        $this->admin('POST', "suppliers/{$this->supplier->id}/verify");
        app(NotificationService::class)->sync();
        $this->travel(2)->minutes();
        $this->push();

        $this->getJson('/api/v1/public/notifications')->assertOk()->assertJsonPath('meta.total_count', 2);
        $this->getJson('/api/v1/public/notifications/new-count?after_id=0')->assertOk()->assertJsonPath('data.new_count', 2);
    }

    /*
    | Dry run
    */

    public function test_dry_run_is_strictly_read_only(): void
    {
        [, $overdue] = $this->publishedProduct('قديم');
        $this->travel(61)->minutes();
        $this->publishedProduct('أ');
        [, $stale] = $this->publishedProduct('ب');
        [, $retry] = $this->publishedProduct('ج');
        DB::table('platform_notifications')->where('id', $stale->id)->update(['push_state' => 'sending', 'push_attempts' => 1, 'push_last_attempted_at' => now()->subMinutes(10)]);
        DB::table('platform_notifications')->where('id', $retry->id)->update(['push_state' => 'retry', 'push_attempts' => 2, 'push_last_error' => 'http_503', 'push_next_attempt_at' => now()->subMinute()]);
        $snapshot = fn () => DB::table('platform_notifications')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $before = $snapshot();
        $this->assertSame(PlatformNotification::PUSH_PENDING, $overdue->fresh()->push_state);

        $this->artisan('notifications:push', ['--dry-run' => true])
            ->expectsOutputToContain('Dry run (nothing sent or changed). Status: ok, topic: mr_ashraf_testing.')
            ->expectsOutputToContain('Would recover as unknown: 1, would expire: 1, candidates: 2.')
            ->expectsOutputToContain('"attempt":3')
            ->expectsOutputToContain('"topic":"mr_ashraf_testing"')
            ->assertSuccessful();

        config(['services.fcm.enabled' => false]);
        $this->assertSame('disabled', app(NotificationPushService::class)->dryRun()['status']);

        $this->assertSame($before, $snapshot());
        Http::assertNothingSent();
        $this->assertSame(0, $this->tokens->fetches);
    }

    /*
    | Scheduler, schema
    */

    public function test_push_is_scheduled_every_minute_after_the_sync_without_overlapping(): void
    {
        $events = collect(app(Schedule::class)->events())->values();
        $sync = $events->search(fn ($e) => str_contains((string) $e->command, 'notifications:sync'));
        $push = $events->search(fn ($e) => str_contains((string) $e->command, 'notifications:push'));

        $this->assertNotFalse($push);
        $this->assertGreaterThan($sync, $push, 'The push runs after the sync in the same schedule:run.');
        $this->assertSame('* * * * *', $events[$push]->expression);
        $this->assertTrue($events[$push]->withoutOverlapping);
        $this->assertSame(10, $events[$push]->expiresAt);
    }

    public function test_schema_and_migration_roll_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasColumns('platform_notifications', ['push_state', 'push_next_attempt_at', 'push_last_error', 'pushed_at', 'push_attempts', 'push_last_attempted_at']));
        $this->assertTrue(Schema::hasIndex('platform_notifications', ['push_state']));
        [, $notification] = $this->publishedProduct();
        $this->assertSame(PlatformNotification::PUSH_PENDING, $notification->fresh()->push_state);

        if (DB::getDriverName() !== 'sqlite') {
            return; // MariaDB DDL would commit the test transaction; verified on a disposable DB.
        }

        $migration = require database_path('migrations/2026_10_16_000000_add_push_state_to_platform_notifications_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('platform_notifications', 'push_state'));
        $this->assertTrue(Schema::hasColumn('platform_notifications', 'pushed_at'));
        $migration->up();
        $this->assertSame(PlatformNotification::PUSH_PENDING, $notification->fresh()->push_state);
    }

    /*
    | M1 — revalidation right before each claim
    */

    public function test_visibility_and_activation_are_rechecked_before_each_claim_in_a_long_batch(): void
    {
        [, $first] = $this->publishedProduct('أول');
        [$hidden, $hiddenNotification] = $this->publishedProduct('يختفي');
        [$cancelled, $cancelledNotification] = $this->publishedProduct('يتلغي');
        [$supplierProduct, $supplierNotification] = $this->publishedProduct('مورده يختفي');
        $otherSupplier = Supplier::factory()->create(['is_verified' => false]);
        $supplierProduct->update(['supplier_id' => $otherSupplier->id]);

        // While the first push is "in flight", the next subjects change (as admin writes would).
        $client = new class extends FcmClient
        {
            public ?\Closure $during = null;

            public array $sentIds = [];

            public function send(array $message, #[\SensitiveParameter] string $accessToken): FcmSendResult
            {
                if ($this->during) {
                    ($this->during)();
                    $this->during = null;
                }
                $this->sentIds[] = (int) $message['data']['notification_id'];

                return FcmSendResult::sent();
            }
        };
        $client->during = function () use ($hidden, $cancelled, $otherSupplier) {
            app(ProductService::class)->hideProduct($hidden);
            app(ProductService::class)->cancelFeatured($cancelled);
            app(SupplierService::class)->hideSupplier($otherSupplier);
        };
        $this->app->instance(FcmClient::class, $client);

        $summary = $this->push();

        $this->assertSame([$first->id], $client->sentIds, 'Only the row still eligible at its own claim time is sent.');
        $this->assertSame(3, $summary['deferred']);
        foreach ([$hiddenNotification, $cancelledNotification, $supplierNotification] as $skipped) {
            $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($skipped), 'Skipped untouched: no attempt consumed.');
        }

        // Visible again within the window: sent. The cancelled (superseded) activation: never.
        app(ProductService::class)->showProduct($hidden->fresh());
        $this->travel(5)->minutes();
        $this->push();
        $this->assertSame([$first->id, $hiddenNotification->id], $client->sentIds);

        $this->travel(61)->minutes();
        $this->push();
        $this->assertSame(PlatformNotification::PUSH_EXPIRED, $cancelledNotification->fresh()->push_state);
        $this->assertSame([$first->id, $hiddenNotification->id], $client->sentIds);
    }

    /*
    | M2 — the production topic outside production
    */

    public function test_the_production_topic_is_refused_outside_production_even_with_overridden_settings(): void
    {
        [, $stale] = $this->publishedProduct('قديم');
        DB::table('platform_notifications')->where('id', $stale->id)->update(['push_state' => 'sending', 'push_attempts' => 1, 'push_last_attempted_at' => now()->subMinutes(10)]);
        $this->publishedProduct('جديد');
        $snapshot = fn () => DB::table('platform_notifications')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $before = $snapshot();

        $attempts = [
            // The testing topic itself changed to the production topic.
            ['services.fcm.topic' => 'mr_ashraf_production', 'mr_ashraf.push.testing_topic' => 'mr_ashraf_production'],
            // Both names changed to anything identical.
            ['services.fcm.topic' => 'same', 'mr_ashraf.push.testing_topic' => 'same', 'mr_ashraf.push.production_topic' => 'same'],
            // The production name changed, but the real production topic is still refused.
            ['services.fcm.topic' => 'mr_ashraf_production', 'mr_ashraf.push.testing_topic' => 'mr_ashraf_production', 'mr_ashraf.push.production_topic' => 'renamed'],
            ['services.fcm.topic' => ''],
            ['services.fcm.topic' => 'mr_ashraf_testing', 'mr_ashraf.push.testing_topic' => ''],
        ];

        foreach ($attempts as $overrides) {
            $this->enableFcm();
            config($overrides);
            $this->assertSame(['status' => 'topic_not_allowed_for_environment'], $this->push(), json_encode($overrides));
        }

        // In production too, a configuration where both topic names collapse into one is refused.
        $this->app['env'] = 'production';
        $this->enableFcm(['services.fcm.topic' => 'same']);
        config(['mr_ashraf.push.testing_topic' => 'same', 'mr_ashraf.push.production_topic' => 'same']);
        $this->assertSame(['status' => 'topic_not_allowed_for_environment'], $this->push());
        $this->app['env'] = 'testing';

        // Fail closed BEFORE anything: no recovery, no expiry, no token, no claim, no request.
        $this->assertSame($before, $snapshot());
        $this->assertSame(0, $this->tokens->fetches);
        Http::assertNothingSent();
    }

    public function test_topic_names_cannot_be_overridden_from_the_environment(): void
    {
        $keys = ['FCM_PRODUCTION_TOPIC' => 'mr_ashraf_testing', 'FCM_TESTING_TOPIC' => 'mr_ashraf_production'];

        try {
            foreach ($keys as $key => $value) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $_SERVER[$key] = $value;
            }

            $config = require config_path('mr_ashraf.php');
        } finally {
            foreach (array_keys($keys) as $key) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }

        $this->assertSame('mr_ashraf_production', $config['push']['production_topic']);
        $this->assertSame('mr_ashraf_testing', $config['push']['testing_topic']);
    }

    /*
    | M3 — credentials outside the application and public directories
    */

    public function test_credentials_inside_the_project_or_public_directory_are_refused(): void
    {
        $this->publishedProduct();
        $inside = storage_path('framework/testing/fcm-sa-inside.json');
        $public = public_path('fcm-sa-public.json');
        @mkdir(dirname($inside), 0777, true);
        file_put_contents($inside, '{}');
        file_put_contents($public, '{}');

        try {
            $cases = [
                $inside => 'credentials_inside_project',
                $public => 'credentials_inside_project',
                base_path('storage/../storage/framework/testing/fcm-sa-inside.json') => 'credentials_inside_project',
                str_replace('\\', '/', $inside) => 'credentials_inside_project',
                dirname($this->credentials) => 'credentials_unreadable', // a directory
                $this->credentials.'.missing' => 'credentials_unreadable',
                '' => 'credentials_unreadable',
                "{$this->credentials}\0x" => 'credentials_unreadable',
            ];

            if (PHP_OS_FAMILY === 'Windows') {
                $cases[strtoupper($inside)] = 'credentials_inside_project';
                $cases[strtolower($public)] = 'credentials_inside_project';
            }

            foreach ($cases as $path => $expected) {
                $this->enableFcm(['services.fcm.credentials' => $path]);
                $this->assertSame(['status' => $expected], $this->push(), "path case: {$expected}");
                $this->assertSame($expected, FcmCredentials::problem($path));
            }

            // An external file (outside the project) is accepted.
            $this->assertNull(FcmCredentials::problem($this->credentials));

            // A public directory configured OUTSIDE the project is protected too.
            $externalPublic = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fcm-public-'.uniqid();
            mkdir($externalPublic);
            file_put_contents($externalPublic.'/sa.json', '{}');
            $originalPublic = public_path();
            $this->app->usePublicPath($externalPublic);
            try {
                $this->assertSame('credentials_inside_project', FcmCredentials::problem($externalPublic.'/sa.json'));
            } finally {
                $this->app->usePublicPath($originalPublic);
                @unlink($externalPublic.'/sa.json');
                @rmdir($externalPublic);
            }

            // The token provider applies the same rule (defence in depth).
            config(['services.fcm.credentials' => $inside]);
            try {
                (new GoogleServiceAccountTokenProvider(new MockHandler([])))->accessToken();
                $this->fail('The provider must refuse an in-project credentials file.');
            } catch (FcmAuthenticationException $e) {
                $this->assertSame('credentials_inside_project', $e->getMessage());
            }
        } finally {
            @unlink($inside);
            @unlink($public);
        }

        Http::assertNothingSent();
        $this->assertSame(0, $this->tokens->fetches);
    }

    /*
    | Timeouts and the run budget
    */

    public function test_timeouts_are_bounded_positive_values(): void
    {
        $cases = [
            [null, null, 3.0, 10.0],
            [0, 0, 3.0, 10.0],
            [-5, -1, 3.0, 10.0],
            ['abc', 'x', 3.0, 10.0],
            [0.1, 0.5, 1.0, 2.0],
            [999, 999, 10.0, 20.0],
            [8, 2, 8.0, 8.0], // the total timeout never undercuts the connect timeout
        ];

        foreach ($cases as [$connect, $total, $expectedConnect, $expectedTotal]) {
            config(['services.fcm.connect_timeout' => $connect, 'services.fcm.timeout' => $total]);
            $this->assertSame([$expectedConnect, $expectedTotal], [FcmClient::connectTimeout(), FcmClient::requestTimeout()], json_encode([$connect, $total]));
        }
    }

    public function test_a_request_is_never_started_when_the_remaining_budget_cannot_absorb_it(): void
    {
        $notifications = [];
        foreach (range(1, 6) as $i) {
            $notifications[] = $this->publishedProduct("منتج {$i}")[1];
        }
        config(['mr_ashraf.push.run_deadline_seconds' => 45, 'services.fcm.timeout' => 10]);

        // Each "request" takes 9 s on a fake monotonic clock.
        $clock = new class
        {
            public float $now = 1000.0;
        };
        $client = new class($clock) extends FcmClient
        {
            public int $sends = 0;

            public function __construct(private object $clock) {}

            public function send(array $message, #[\SensitiveParameter] string $accessToken): FcmSendResult
            {
                $this->sends++;
                $this->clock->now += 9;

                return FcmSendResult::sent();
            }
        };

        $summary = (new NotificationPushService($this->tokens, $client, fn () => $clock->now))->run();

        // Starts at 0, 9, 18, 27 s; at 36 s only 9 s remain (< 10 s timeout): stop.
        $this->assertSame(4, $client->sends);
        $this->assertSame('deadline', $summary['stopped']);
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notifications[4]));
        $this->assertSame([PlatformNotification::PUSH_PENDING, 0, null], $this->state($notifications[5]));

        // The configured deadline is capped at 50 s.
        config(['mr_ashraf.push.run_deadline_seconds' => 3600]);
        $clock->now = 2000.0;
        $client->sends = 0;
        foreach (range(7, 12) as $i) {
            $this->publishedProduct("منتج {$i}");
        }
        (new NotificationPushService($this->tokens, $client, fn () => $clock->now))->run();
        $this->assertSame(5, $client->sends, 'Starts at 0, 9, 18, 27, 36 s; 45 s leaves 5 s of the 50 s cap.');
    }

    public function test_a_401_is_not_retried_inside_the_run_when_the_budget_is_too_short(): void
    {
        [, $notification] = $this->publishedProduct();
        config(['mr_ashraf.push.run_deadline_seconds' => 45, 'services.fcm.timeout' => 10]);
        $clock = new class
        {
            public float $now = 0.0;
        };
        $client = new class($clock) extends FcmClient
        {
            public int $sends = 0;

            public function __construct(private object $clock) {}

            public function send(array $message, #[\SensitiveParameter] string $accessToken): FcmSendResult
            {
                $this->sends++;
                $this->clock->now += 30; // leaves 15 s < 2 x 10 s

                return FcmSendResult::reauth();
            }
        };

        (new NotificationPushService($this->tokens, $client, fn () => $clock->now))->run();

        $this->assertSame(1, $client->sends);
        $this->assertSame(1, $this->tokens->fetches, 'No token refresh started.');
        $this->assertSame([PlatformNotification::PUSH_RETRY, 1, 'unauthenticated'], $this->state($notification));
    }

    public function test_no_token_is_requested_when_the_deadline_is_shorter_than_one_request(): void
    {
        $this->publishedProduct();
        config(['mr_ashraf.push.run_deadline_seconds' => 5, 'services.fcm.timeout' => 10]);

        $this->assertSame('deadline', $this->push()['stopped']);
        $this->assertSame(0, $this->tokens->fetches);
        Http::assertNothingSent();
    }

    public function test_fcm_is_disabled_by_default_in_the_shipped_configuration(): void
    {
        $saved = [getenv('FCM_ENABLED'), $_ENV['FCM_ENABLED'] ?? null, $_SERVER['FCM_ENABLED'] ?? null];

        try {
            putenv('FCM_ENABLED');
            unset($_ENV['FCM_ENABLED'], $_SERVER['FCM_ENABLED']);

            $config = require config_path('services.php');
        } finally {
            if ($saved[0] !== false) {
                putenv('FCM_ENABLED='.$saved[0]);
            }
            if ($saved[1] !== null) {
                $_ENV['FCM_ENABLED'] = $saved[1];
            }
            if ($saved[2] !== null) {
                $_SERVER['FCM_ENABLED'] = $saved[2];
            }
        }

        $this->assertFalse($config['fcm']['enabled']);
        $this->assertStringContainsString('FCM_ENABLED=false', file_get_contents(base_path('.env.example')));
    }

    /*
    | The real google/auth token provider (no network: Guzzle MockHandler)
    */

    public function test_the_google_auth_provider_signs_a_service_account_assertion(): void
    {
        [$privateKey, $publicKey] = $this->rsaKeyPair();
        $path = tempnam(sys_get_temp_dir(), 'fcm-sa-');
        file_put_contents($path, json_encode([
            'type' => 'service_account',
            'project_id' => 'test-project',
            'private_key_id' => 'kid-1',
            'private_key' => $privateKey,
            'client_email' => 'pusher@test-project.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        config(['services.fcm.credentials' => $path]);

        try {
            $mock = new MockHandler([new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode(['access_token' => 'ya29.test', 'expires_in' => 3599, 'token_type' => 'Bearer']))]);
            $provider = new GoogleServiceAccountTokenProvider($mock);

            $this->assertSame('ya29.test', $provider->accessToken());
            $this->assertSame('ya29.test', $provider->accessToken(), 'Cached for the run.');

            $request = $mock->getLastRequest();
            $this->assertSame('https://oauth2.googleapis.com/token', (string) $request->getUri());
            parse_str((string) $request->getBody(), $form);
            $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type']);

            [$header, $claims, $signature] = explode('.', $form['assertion']);
            $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
            $this->assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), $publicKey, OPENSSL_ALGO_SHA256));
            $payload = json_decode($decode($claims), true);
            $this->assertSame('pusher@test-project.iam.gserviceaccount.com', $payload['iss']);
            $this->assertSame(GoogleServiceAccountTokenProvider::SCOPE, $payload['scope']);
            $this->assertSame('https://oauth2.googleapis.com/token', $payload['aud']);
            $this->assertSame('RS256', json_decode($decode($header), true)['alg']);

            // A rejected token request: a reason code only (no key, no path, no body).
            $failing = new GoogleServiceAccountTokenProvider(new MockHandler([new PsrResponse(400, [], '{"error":"invalid_grant","error_description":"secret-ish"}')]));
            try {
                $failing->accessToken();
                $this->fail('A rejected token request must throw.');
            } catch (FcmAuthenticationException $e) {
                $this->assertStringStartsWith('token_request_failed:', $e->getMessage());
                $this->assertNull($e->getPrevious());
                foreach ([$path, 'invalid_grant', 'secret-ish', 'PRIVATE KEY'] as $secret) {
                    $this->assertStringNotContainsString($secret, $e->getMessage());
                }
            }
        } finally {
            @unlink($path);
        }

        config(['services.fcm.credentials' => $path]);
        $this->expectExceptionObject(new FcmAuthenticationException('credentials_unreadable'));
        (new GoogleServiceAccountTokenProvider(new MockHandler([])))->accessToken();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function rsaKeyPair(): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = @openssl_pkey_new($options);

        // Windows PHP builds may need their bundled openssl.cnf.
        $bundled = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if ($key === false && is_file($bundled)) {
            $options['config'] = $bundled;
            $key = openssl_pkey_new($options);
        }

        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot generate an RSA key in this environment.');
        }

        openssl_pkey_export($key, $private, null, isset($options['config']) ? ['config' => $options['config']] : []);

        return [$private, openssl_pkey_get_details($key)['key']];
    }
}

/**
 * Test double: hands out token-1, then token-2 on refresh; can be told to fail.
 */
class FakeTokenProvider implements FcmAccessTokenProvider
{
    public int $fetches = 0;

    public bool $fail = false;

    public function accessToken(): string
    {
        return $this->next();
    }

    public function refresh(): string
    {
        return $this->next();
    }

    private function next(): string
    {
        if ($this->fail) {
            throw new FcmAuthenticationException('token_request_failed:Simulated');
        }

        return 'token-'.(++$this->fetches);
    }
}
