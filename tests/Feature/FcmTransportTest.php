<?php

namespace Tests\Feature;

use App\Support\Fcm\FcmClient;
use App\Support\Fcm\FcmSendResult;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Real cURL transport against LOCAL endpoints only (127.0.0.1; never Firebase or any external
 * host): checks that real failures are classified as FcmClient documents — a refused
 * connection is "not sent" (retry), an established connection that never answers is
 * ambiguous (never retried), and real HTTP status codes map as expected.
 */
class FcmTransportTest extends TestCase
{
    private const MESSAGE = ['topic' => 'mr_ashraf_testing', 'data' => ['notification_id' => '1']];

    /** @var resource|null */
    private $server = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('curl')) {
            $this->markTestSkipped('cURL is required for the transport tests.');
        }

        Http::preventStrayRequests();
        Http::allowStrayRequests(['http://127.0.0.1:*']);
        config(['services.fcm.connect_timeout' => 1, 'services.fcm.timeout' => 2]);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        parent::tearDown();
    }

    private function client(string $url): FcmClient
    {
        return new class($url) extends FcmClient
        {
            public function __construct(private string $url) {}

            protected function endpoint(): string
            {
                return $this->url;
            }
        };
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    public function test_a_refused_connection_is_definitely_not_sent(): void
    {
        $port = $this->freePort(); // nothing listens there any more

        $result = $this->client("http://127.0.0.1:{$port}/v1/projects/p/messages:send")->send(self::MESSAGE, 'local-test-token');

        $this->assertSame(FcmSendResult::RETRY, $result->outcome, $result->code);
        $this->assertStringStartsWith('network_not_sent', $result->code);
    }

    public function test_an_established_connection_that_never_answers_is_ambiguous(): void
    {
        // Listening but never accepting/answering: the kernel completes the TCP handshake,
        // cURL sends the request and then times out waiting for the response.
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);

        try {
            $result = $this->client("http://127.0.0.1:{$port}/v1/projects/p/messages:send")->send(self::MESSAGE, 'local-test-token');
        } finally {
            fclose($socket);
        }

        $this->assertSame(FcmSendResult::UNKNOWN, $result->outcome, $result->code);
        $this->assertStringStartsWith('network_ambiguous', $result->code);
    }

    public function test_real_http_statuses_are_classified(): void
    {
        $port = $this->freePort();
        $docroot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fcm-transport-'.uniqid();
        mkdir($docroot);
        file_put_contents($docroot.'/router.php', <<<'PHP'
            <?php
            $status = (int) basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
            http_response_code($status);
            header('Content-Type: application/json');
            if ($status === 200) { echo '{"name":"projects/p/messages/1"}'; }
            elseif ($status === 503) { echo '{"error":{"code":503,"status":"UNAVAILABLE"}}'; }
            elseif ($status === 302) { header('Location: http://127.0.0.1:1/elsewhere'); }
            else { echo '{"error":{"code":'.$status.',"status":"INTERNAL"}}'; }
            PHP);

        $this->server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $docroot.'/router.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);

        try {
            $deadline = microtime(true) + 5;
            while (! @fsockopen('127.0.0.1', $port, $errno, $error, 0.2) && microtime(true) < $deadline) {
                usleep(100000);
            }

            $expected = [200 => [FcmSendResult::SENT, 'sent'], 500 => [FcmSendResult::UNKNOWN, 'http_500'], 503 => [FcmSendResult::RETRY, 'http_503'], 302 => [FcmSendResult::UNKNOWN, 'http_302']];

            foreach ($expected as $status => [$outcome, $code]) {
                $result = $this->client("http://127.0.0.1:{$port}/v1/{$status}")->send(self::MESSAGE, 'local-test-token');
                $this->assertSame([$outcome, $code], [$result->outcome, $result->code], "HTTP {$status}");
            }
        } finally {
            @unlink($docroot.'/router.php');
            @rmdir($docroot);
        }
    }
}
