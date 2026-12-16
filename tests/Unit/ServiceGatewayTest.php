<?php
declare(strict_types=1);

namespace Tests\Unit;

use Gemvc\Http\Client\Exception\HttpClientException;
use Gemvc\Http\Client\HttpBatchClientInterface;
use Gemvc\Http\Client\HttpClientInterface;
use Gemvc\Http\Client\HttpRequest;
use Gemvc\Http\Client\HttpResponse;
use Gemvc\MessageEngine\Envelope;
use Gemvc\MessageEngine\GemvcResponse;
use Gemvc\Stcms\Core\ApiException;
use Gemvc\Stcms\Service\ProtocolException;
use Gemvc\Stcms\Service\ResponseProfile;
use Gemvc\Stcms\Service\ServiceCall;
use Gemvc\Stcms\Service\ServiceGateway;
use Gemvc\Stcms\Service\ServiceResult;
use Gemvc\Stcms\Service\Upstream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecordingServiceTransport implements HttpClientInterface, HttpBatchClientInterface
{
    /** @var list<HttpRequest> */
    public array $singleRequests = [];
    /** @var array<array-key,HttpRequest> */
    public array $batchRequests = [];
    /** @var array<array-key,HttpResponse|HttpClientException> */
    public array $outcomes = [];
    public int $batches = 0;

    public function __construct(public HttpResponse|HttpClientException $outcome)
    {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->singleRequests[] = $request;
        if ($this->outcome instanceof HttpClientException) {
            throw $this->outcome;
        }
        return $this->outcome;
    }

    public function sendAll(array $requests): array
    {
        $this->batches++;
        $this->batchRequests = $requests;
        return $this->outcomes;
    }
}

final class ServiceGatewayTest extends TestCase
{
    private static function message(int $status, string $body): HttpResponse
    {
        return new HttpResponse($status, ['content-type' => ['application/vnd.gemvc+json; charset=UTF-8']], $body, 0.1);
    }

    private function gateway(RecordingServiceTransport $transport, int $maxBatch = 16, int $limit = 1048576): ServiceGateway
    {
        return new ServiceGateway([
            'catalog' => new Upstream('https://catalog.example.test/v1', ResponseProfile::MessageV1, $limit),
            'billing' => new Upstream('https://billing.example.test/api', ResponseProfile::Json),
        ], $transport, $transport, $maxBatch);
    }

    public function testPinnedMessageResponseRetainsExactBytesAndRequestProfile(): void
    {
        $body = '{"version":1,"status":200,"code":"SUCCESS","data":{"id":42},"errors":[],"meta":{}} ';
        $transport = new RecordingServiceTransport(self::message(200, $body));
        $gateway = $this->gateway($transport);
        $result = $gateway->send(new ServiceCall('catalog', 'POST', '/items?sort=name', ['name'=>'item'], 'catalog-token'));
        self::assertTrue($result->isSuccessful());
        self::assertSame(ResponseProfile::MessageV1, $result->profile);
        self::assertInstanceOf(Envelope::class, $result->payload);
        self::assertSame($body, $result->payload->json());
        self::assertSame(42, $result->payload->data()->id);
        $request = $transport->singleRequests[0];
        self::assertSame('https://catalog.example.test/v1/items?sort=name', $request->url);
        self::assertSame('application/vnd.gemvc+json', $request->headers['Accept']);
        self::assertSame('application/json', $request->headers['Content-Type']);
        self::assertSame('Bearer catalog-token', $request->headers['Authorization']);
        self::assertSame('{"name":"item"}', $request->body);
    }

    public function testAuthenticationFailuresRemainValidatedResults(): void
    {
        foreach ([401, 403, 422, 503] as $status) {
            $transport = new RecordingServiceTransport(self::message($status, GemvcResponse::error($status, 'REQUEST_FAILED', 'Request failed.')->envelope->json()));
            $result = $this->gateway($transport)->send(new ServiceCall('catalog', 'GET', '/items'));
            self::assertInstanceOf(Envelope::class, $result->payload);
            self::assertSame($status, $result->statusCode);
            self::assertSame($status, $result->payload->status);
            self::assertFalse($result->isSuccessful());
            self::assertNull($result->payload->data());
            self::assertSame(1, count($result->payload->errors()));
        }
    }

    #[DataProvider('invalidMessages')]
    public function testRejectsWrongOrAmbiguousProtocolWithoutFallback(HttpResponse $response): void
    {
        $transport = new RecordingServiceTransport($response);
        try {
            $this->gateway($transport)->send(new ServiceCall('catalog', 'GET', '/items'));
            self::fail('Untrusted message accepted.');
        } catch (ProtocolException $e) {
            self::assertSame($response->statusCode, $e->httpStatus);
            self::assertCount(1, $transport->singleRequests);
            self::assertSame('Upstream response does not match the configured protocol.', $e->getMessage());
        }
    }

    public static function invalidMessages(): array
    {
        $valid = GemvcResponse::ok(['id'=>1])->envelope->json();
        return [
            [new HttpResponse(200, ['content-type'=>['application/json']], $valid, 0.0)],
            [new HttpResponse(200, ['content-type'=>['application/vnd.gemvc+encrypted']], $valid, 0.0)],
            [new HttpResponse(200, ['content-type'=>['application/vnd.gemvc+json','application/json']], $valid, 0.0)],
            [new HttpResponse(200, ['content-type'=>['application/vnd.gemvc+json'],'content-encoding'=>['gzip']], $valid, 0.0)],
            [new HttpResponse(200, [], $valid, 0.0)],
            [self::message(201, $valid)],
            [self::message(200, '{"version":1,"version":1,"status":200,"code":"SUCCESS","data":null,"errors":[],"meta":{}}')],
            [self::message(200, '{"version":2,"status":200,"code":"SUCCESS","data":null,"errors":[],"meta":{}}')],
            [self::message(204, '')],
            [self::message(200, 'not json')],
        ];
    }

    public function testBatchKeepsIndependentFailuresAndCredentialsIsolated(): void
    {
        $ok = self::message(200, GemvcResponse::ok(['id'=>42])->envelope->json());
        $auth = self::message(401, GemvcResponse::error(401, 'UNAUTHORIZED', 'Authentication required.')->envelope->json());
        $transport = new RecordingServiceTransport($ok);
        $transport->outcomes = [
            'billing' => new HttpResponse(422, ['content-type'=>['application/json']], '{"error":"invalid"}', 0.1),
            'wrong' => new HttpResponse(200, ['content-type'=>['application/json']], '{}', 0.1),
            'auth' => $auth,
            'catalog' => $ok,
            42 => new HttpClientException('private upstream details'),
        ];
        $results = $this->gateway($transport)->sendAll([
            'catalog' => new ServiceCall('catalog', 'GET', '/items', bearerToken: 'catalog-only'),
            'billing' => new ServiceCall('billing', 'GET', '/invoices'),
            'wrong' => new ServiceCall('catalog', 'GET', '/wrong'),
            'auth' => new ServiceCall('catalog', 'GET', '/private'),
            42 => new ServiceCall('billing', 'GET', '/unavailable'),
        ]);
        self::assertSame(['catalog','billing','wrong','auth',42], array_keys($results));
        self::assertInstanceOf(ServiceResult::class, $results['catalog']);
        self::assertInstanceOf(Envelope::class, $results['catalog']->payload);
        self::assertInstanceOf(ServiceResult::class, $results['billing']);
        self::assertSame(422, $results['billing']->statusCode);
        self::assertSame(['error'=>'invalid'], $results['billing']->payload);
        self::assertInstanceOf(ProtocolException::class, $results['wrong']);
        self::assertInstanceOf(ServiceResult::class, $results['auth']);
        self::assertSame(401, $results['auth']->statusCode);
        self::assertInstanceOf(ApiException::class, $results[42]);
        self::assertSame('API transport failed.', $results[42]->getMessage());
        self::assertSame('Bearer catalog-only', $transport->batchRequests['catalog']->headers['Authorization']);
        self::assertArrayNotHasKey('Authorization', $transport->batchRequests['billing']->headers);
        self::assertArrayNotHasKey('Authorization', $transport->batchRequests['auth']->headers);
        self::assertSame('https://billing.example.test/api/invoices', $transport->batchRequests['billing']->url);
        self::assertSame('application/json', $transport->batchRequests['billing']->headers['Accept']);
        self::assertSame(1, $transport->batches);
    }

    public function testRejectsUnknownServiceAndOverflowBeforeIo(): void
    {
        $transport = new RecordingServiceTransport(self::message(200, GemvcResponse::ok()->envelope->json()));
        $gateway = $this->gateway($transport, 2);
        foreach ([
            [new ServiceCall('catalog', 'GET', '/ok'), new ServiceCall('unknown', 'GET', '/x')],
            [new ServiceCall('catalog', 'GET', '/ok'), new ServiceCall('billing', 'GET', 'https://other.example.test/x')],
            [new ServiceCall('catalog', 'GET', '/ok'), new ServiceCall('catalog', 'GET', '/ok'), new ServiceCall('catalog', 'GET', '/ok')],
        ] as $calls) {
            try {
                $gateway->sendAll($calls);
                self::fail('Invalid batch accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $transport->batches);
            }
        }
        self::assertSame([], $gateway->sendAll([]));
    }

    public function testBodyLimitAlsoAppliesWithInjectedTransport(): void
    {
        $transport = new RecordingServiceTransport(self::message(200, GemvcResponse::ok(str_repeat('x', 500))->envelope->json()));
        $this->expectException(ProtocolException::class);
        $this->gateway($transport, 16, 128)->send(new ServiceCall('catalog', 'GET', '/items'));
    }

    public function testJsonProfileCannotSilentlyDecodeMessageProfile(): void
    {
        $transport = new RecordingServiceTransport(self::message(200, GemvcResponse::ok()->envelope->json()));
        $this->expectException(ProtocolException::class);
        $this->gateway($transport)->send(new ServiceCall('billing', 'GET', '/items'));
    }
}
