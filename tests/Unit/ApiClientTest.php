<?php

declare(strict_types=1);

namespace Tests\Unit;

use Gemvc\Http\Client\Exception\HttpClientException;
use Gemvc\Http\Client\HttpClientInterface;
use Gemvc\Http\Client\HttpRequest;
use Gemvc\Http\Client\HttpResponse;
use Gemvc\Stcms\Core\ApiClient;
use Gemvc\Stcms\Core\ApiException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecordingTransport implements HttpClientInterface
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    public function __construct(public HttpResponse|HttpClientException $outcome)
    {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        if ($this->outcome instanceof HttpClientException) {
            throw $this->outcome;
        }
        return $this->outcome;
    }
}

final class ApiClientTest extends TestCase
{
    public function testJsonMethodsPreservePrefixBytesAndIsolatedAuthorization(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, [], '{"data":{"name":"Alice"}}', 0.1));
        $client = new ApiClient('https://api.example.test/v1/', $transport);
        self::assertSame('https://api.example.test/v1', $client->getBaseUrl());
        self::assertSame(['data' => ['name' => 'Alice']], $client->get('/user?next=https%3A%2F%2Fexample.test', 'fixture-jwt'));
        self::assertSame('https://api.example.test/v1/user?next=https%3A%2F%2Fexample.test', $transport->requests[0]->url);
        self::assertSame('Bearer fixture-jwt', $transport->requests[0]->headers['Authorization']);
        self::assertNull($transport->requests[0]->body);

        $client->post('/users', ['name' => 'Alice']);
        $client->put('users/1', ['name' => 'Bob'], 'jwt-two');
        $client->patch('/users/1', ['active' => true]);
        $client->delete('/users/1');
        self::assertSame(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], array_map(static fn (HttpRequest $r): string => $r->method, $transport->requests));
        self::assertSame('{"name":"Alice"}', $transport->requests[1]->body);
        self::assertSame('application/json', $transport->requests[1]->headers['Content-Type']);
        self::assertArrayNotHasKey('Authorization', $transport->requests[1]->headers);
        self::assertSame('Bearer jwt-two', $transport->requests[2]->headers['Authorization']);
        self::assertSame('{"active":true}', $transport->requests[3]->body);
        self::assertArrayNotHasKey('Authorization', $transport->requests[3]->headers);
        self::assertNull($transport->requests[4]->body);
    }

    public function testRawBoundaryPreservesStatusBytesHeadersAndLimits(): void
    {
        $response = new HttpResponse(422, ['x-wire' => ['value']], "\x00\xff", 0.01);
        $transport = new RecordingTransport($response);
        $client = new ApiClient('https://api.example.test', $transport, 500, 300);
        self::assertSame($response, $client->request('POST', '/messages', ['Content-Type' => 'application/octet-stream'], "\x00payload"));
        self::assertSame("\x00payload", $transport->requests[0]->body);
        self::assertSame(500, $transport->requests[0]->maxResponseBytes);
        self::assertSame(300, $transport->requests[0]->maxHeaderBytes);
    }

    #[DataProvider('invalidEndpoints')]
    public function testRejectsEndpointOverridesWithoutSending(string $endpoint): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, [], '{}', 0.0));
        $client = new ApiClient('https://api.example.test/v1', $transport);
        try {
            $client->get($endpoint, 'fixture-jwt');
            self::fail('Unsafe endpoint accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $transport->requests);
        }
    }

    public static function invalidEndpoints(): array
    {
        return array_map(static fn (string $value): array => [$value], [
            'https://other.example.test/x', '//other.example.test/x', '../x', '/v1/../x',
            '/%2e%2e/x', '/foo%2fbar', '/foo%5cbar', '/%252e%252e/x', '/foo//bar',
            '/foo#fragment', "/foo\r\nX-Injected: yes", '/foo\\bar', '/..;/secret',
        ]);
    }

    #[DataProvider('invalidBases')]
    public function testRejectsInvalidBase(string $base): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ApiClient($base);
    }

    public static function invalidBases(): array
    {
        return [['api.example.test'], ['file:///tmp/x'], ['https://user:pass@example.test'], ['https://example.test?x=1'], ['https://example.test#x'], ['https://example.test/v1/../x']];
    }

    #[DataProvider('invalidResponses')]
    public function testJsonFailuresHaveSanitizedMessages(int $status, string $body): void
    {
        $client = new ApiClient('https://api.example.test', new RecordingTransport(new HttpResponse($status, [], $body, 0.0)));
        try {
            $client->get('/user', 'private-jwt');
            self::fail('Invalid upstream response accepted.');
        } catch (ApiException $e) {
            self::assertSame($status, $e->httpStatus);
            self::assertStringNotContainsString('secret-marker', $e->getMessage());
            self::assertStringNotContainsString('private-jwt', $e->getMessage());
        }
    }

    public static function invalidResponses(): array
    {
        return [[302, 'secret-marker'], [401, 'secret-marker'], [422, 'secret-marker'], [503, 'secret-marker'], [200, 'secret-marker'], [200, '"secret-marker"'], [200, 'null']];
    }

    public function testEmptySuccessfulResponseAndTransportFailure(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, [], '', 0.0));
        $client = new ApiClient('https://api.example.test', $transport);
        self::assertSame([], $client->delete('/user/1'));
        $cause = new HttpClientException('credential-containing upstream message');
        $transport->outcome = $cause;
        try {
            $client->get('/user/1');
            self::fail('Expected transport exception.');
        } catch (ApiException $e) {
            self::assertSame('API transport failed.', $e->getMessage());
            self::assertSame($cause, $e->getPrevious());
        }
    }

    public function testAuthenticateReturnsOnlyValidToken(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, [], '{"token":"fixture-token"}', 0.0));
        $client = new ApiClient('https://api.example.test', $transport);
        self::assertSame('fixture-token', $client->authenticate('user@example.test', 'fixture-password'));
        self::assertSame('/auth/login', parse_url($transport->requests[0]->url, PHP_URL_PATH));
        $transport->outcome = new HttpResponse(401, [], '{}', 0.0);
        self::assertNull($client->authenticate('user@example.test', 'fixture-password'));
        $transport->outcome = new HttpResponse(200, [], '{"token":123}', 0.0);
        self::assertNull($client->authenticate('user@example.test', 'fixture-password'));
    }
}
