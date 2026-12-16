<?php

declare(strict_types=1);

namespace Tests\Integration;

use Gemvc\Http\Client\Exception\ResponseLimitException;
use Gemvc\Http\Client\HttpClient;
use Gemvc\Http\Client\HttpRequest;
use Gemvc\Stcms\Core\ApiClient;
use Gemvc\Stcms\Core\ApiException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class HttpIntegrationTest extends TestCase
{
    /** @var list<array{process: resource, log: string}> */
    private static array $servers = [];
    private static string $upstream;
    private static string $upstream2;
    private static string $frontend;
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir() . '/stcms-test-' . bin2hex(random_bytes(6));
        $fs = new Filesystem();
        $fs->mkdir([self::$root . '/pages/en', self::$root . '/templates', self::$root . '/components', self::$root . '/sessions', self::$root . '/config']);
        try {
            self::$upstream = self::startServer('upstream.php');
            self::$upstream2 = self::startServer('upstream.php');
            $config = '<?php return ['
                . "'catalog' => new \\Gemvc\\Stcms\\Service\\Upstream(" . var_export(self::$upstream . '/v1', true) . ', \\Gemvc\\Stcms\\Service\\ResponseProfile::MessageV1),'
                . "'billing' => new \\Gemvc\\Stcms\\Service\\Upstream(" . var_export(self::$upstream2 . '/v1', true) . ', \\Gemvc\\Stcms\\Service\\ResponseProfile::Json),'
                . '];';
            file_put_contents(self::$root . '/config/services.php', $config);
            file_put_contents(self::$root . '/.env', "APP_ENV=production\nDEFAULT_LANGUAGE=en\nAPI_BASE_URL=" . self::$upstream . "/v1\n");
            file_put_contents(self::$root . '/pages/en/index.twig', '{{ user.name|default("Anonymous") }}');
            file_put_contents(self::$root . '/pages/en/404.twig', 'not found');
            self::$frontend = self::startServer('frontend.php', ['STCMS_TEST_ROOT' => self::$root]);
        } catch (\Throwable $e) {
            self::tearDownAfterClass();
            throw $e;
        }
    }

    /** @param array<string,string> $extraEnv */
    private static function startServer(string $fixture, array $extraEnv = []): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            throw new \RuntimeException('Cannot reserve fixture port: ' . $errstr);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $log = tempnam(sys_get_temp_dir(), 'stcms-http-');
        if ($address === false || $log === false) {
            throw new \RuntimeException('Cannot prepare HTTP fixture.');
        }
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $address, __DIR__ . '/../Fixtures/' . $fixture], [
            0 => ['pipe','r'], 1 => ['file',$log,'a'], 2 => ['file',$log,'a'],
        ], $pipes, null, array_replace(getenv(), $extraEnv));
        if (!is_resource($process)) {
            unlink($log);
            throw new \RuntimeException('Cannot start HTTP fixture.');
        }
        fclose($pipes[0]);
        self::$servers[] = ['process'=>$process, 'log'=>$log];
        for ($i = 0; $i < 100; $i++) {
            $connection = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
            if (is_resource($connection)) {
                fclose($connection);
                return 'http://' . $address;
            }
            usleep(20000);
        }
        throw new \RuntimeException('HTTP fixture failed to start.');
    }

    public static function tearDownAfterClass(): void
    {
        foreach (array_reverse(self::$servers) as $server) {
            proc_terminate($server['process']);
            proc_close($server['process']);
            unlink($server['log']);
        }
        self::$servers = [];
        if (isset(self::$root)) {
            (new Filesystem())->remove(self::$root);
        }
    }

    public function testRealHttpTransportAndRawBytes(): void
    {
        $api = new ApiClient(self::$upstream . '/v1');
        $post = $api->post('/echo?x=1', ['name'=>'Alice'], 'fixture-token');
        self::assertSame('POST', $post['method']);
        self::assertSame('{"name":"Alice"}', base64_decode($post['body']));
        self::assertSame('Bearer fixture-token', $post['authorization']);
        self::assertSame('1', $post['query']['x']);
        $get = $api->get('/echo');
        self::assertNull($get['authorization']);
        $raw = $api->request('PATCH', '/echo', ['Content-Type'=>'application/octet-stream'], "\x00\xff");
        $body = json_decode($raw->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('PATCH', $body['method']);
        self::assertSame("\x00\xff", base64_decode($body['body']));
        self::assertSame([], $api->delete('/empty'));
        try {
            $api->get('/redirect');
            self::fail('Redirect must not be followed.');
        } catch (ApiException $e) {
            self::assertSame(302, $e->httpStatus);
        }
    }

    public function testRealResponseLimitIsPreservedByAdapter(): void
    {
        $api = new ApiClient(self::$upstream . '/v1', maxResponseBytes: 512);
        try {
            $api->get('/large');
            self::fail('Oversized response accepted.');
        } catch (ApiException $e) {
            self::assertInstanceOf(ResponseLimitException::class, $e->getPrevious());
        }
    }

    public function testBootstrapRendersPersistedAuthenticatedSession(): void
    {
        $http = (new HttpClient())->setTimeouts(3, 5);
        $redirect = $http->send(new HttpRequest('GET', self::$frontend . '/'));
        self::assertSame(302, $redirect->statusCode);
        self::assertSame('/en/', $redirect->header('Location'));

        $anonymous = $http->send(new HttpRequest('GET', self::$frontend . '/en/'));
        self::assertSame(200, $anonymous->statusCode);
        self::assertSame('Anonymous', trim($anonymous->body));

        $seed = $http->send(new HttpRequest('GET', self::$frontend . '/seed'));
        self::assertSame(200, $seed->statusCode);
        $cookies = $seed->headerValues('Set-Cookie');
        self::assertNotEmpty($cookies);
        $cookie = explode(';', $cookies[0], 2)[0];

        $authenticated = $http->send(new HttpRequest('GET', self::$frontend . '/en/', ['Cookie' => $cookie]));
        self::assertSame(200, $authenticated->statusCode);
        self::assertSame('Authenticated User', trim($authenticated->body));
    }

    public function testRouterParametersAndGenericProductionError(): void
    {
        $http = (new HttpClient())->setTimeouts(3, 5);
        $dynamic = $http->send(new HttpRequest('GET', self::$frontend . '/dynamic/42'));
        self::assertSame(200, $dynamic->statusCode);
        self::assertSame('42', $dynamic->body);
        $error = $http->send(new HttpRequest('GET', self::$frontend . '/runtime-error'));
        self::assertSame(500, $error->statusCode);
        self::assertSame('Internal Server Error', $error->body);
    }

    public function testConfiguredGatewayAggregatesRealIndependentServices(): void
    {
        $http = (new HttpClient())->setTimeouts(3, 5);
        $response = $http->send(new HttpRequest('GET', self::$frontend . '/aggregate'));
        self::assertSame(200, $response->statusCode, $response->body);
        $data = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(200, $data['catalog']['status']);
        self::assertSame('Bearer catalog-only', $data['catalog']['data']['authorization']);
        self::assertSame(200, $data['billing']['status']);
        self::assertNull($data['billing']['data']['authorization']);
        self::assertSame(401, $data['auth']['status']);
        self::assertNull($data['auth']['data']);
        self::assertSame(\Gemvc\Stcms\Service\ProtocolException::class, $data['wrong']['failure']);
    }
}
