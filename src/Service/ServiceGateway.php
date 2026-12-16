<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

use Gemvc\Http\Client\AsyncHttpClient;
use Gemvc\Http\Client\Exception\HttpClientException;
use Gemvc\Http\Client\HttpBatchClientInterface;
use Gemvc\Http\Client\HttpClient;
use Gemvc\Http\Client\HttpClientInterface;
use Gemvc\Http\Client\HttpRequest;
use Gemvc\Stcms\Core\ApiException;

/** Server-side gateway for independent, allowlisted upstream calls. */
final class ServiceGateway
{
    private HttpClientInterface $http;
    private HttpBatchClientInterface $batch;

    /** @param array<string,Upstream> $services */
    public function __construct(
        private readonly array $services,
        ?HttpClientInterface $http = null,
        ?HttpBatchClientInterface $batch = null,
        private readonly int $maxBatchSize = 16,
    ) {
        if ($maxBatchSize < 1) {
            throw new \InvalidArgumentException('Batch limit must be positive.');
        }
        foreach ($services as $name => $upstream) {
            self::validateUpstream($name, $upstream);
        }
        $this->http = $http ?? (new HttpClient())->setTimeouts(10, 30)->setUserAgent('STCMS/1.0');
        $this->batch = $batch ?? (new AsyncHttpClient())->setTimeouts(10, 30)->setMaxConcurrency(4)->setUserAgent('STCMS/1.0');
    }

    public function send(ServiceCall $call): ServiceResult
    {
        [$upstream, $request] = $this->prepare($call);
        try {
            $response = $this->http->send($request);
        } catch (HttpClientException $e) {
            throw self::transportError($e);
        }
        return ServiceResponseDecoder::decode($upstream, $response);
    }

    /**
     * Validate the entire batch before performing I/O. Then keep each result or
     * independent failure under its original key.
     *
     * @param array<array-key,ServiceCall> $calls
     * @return array<array-key,ServiceResult|ApiException|ProtocolException>
     */
    public function sendAll(array $calls): array
    {
        if (count($calls) > $this->maxBatchSize) {
            throw new \InvalidArgumentException('Too many service calls.');
        }
        $upstreams = [];
        $requests = [];
        foreach ($calls as $key => $call) {
            self::validateCall($call);
            [$upstreams[$key], $requests[$key]] = $this->prepare($call);
        }
        if ($requests === []) {
            return [];
        }
        try {
            $responses = $this->batch->sendAll($requests);
        } catch (HttpClientException $e) {
            throw self::transportError($e);
        }
        $results = [];
        foreach ($requests as $key => $_) {
            $response = $responses[$key] ?? null;
            if ($response instanceof HttpClientException) {
                $results[$key] = self::transportError($response);
                continue;
            }
            if (!$response instanceof \Gemvc\Http\Client\HttpResponse) {
                $results[$key] = new ApiException('API transport returned no result.');
                continue;
            }
            try {
                $results[$key] = ServiceResponseDecoder::decode($upstreams[$key], $response);
            } catch (ProtocolException $e) {
                $results[$key] = $e;
            }
        }
        return $results;
    }

    private static function validateUpstream(mixed $name, mixed $upstream): void
    {
        if (!is_string($name) || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $name) !== 1 || !$upstream instanceof Upstream) {
            throw new \InvalidArgumentException('Invalid upstream definition.');
        }
    }

    private static function validateCall(mixed $call): void
    {
        if (!$call instanceof ServiceCall) {
            throw new \InvalidArgumentException('Every entry must be a ServiceCall.');
        }
    }

    /** @return array{Upstream,HttpRequest} */
    private function prepare(ServiceCall $call): array
    {
        $upstream = $this->services[$call->service] ?? throw new \InvalidArgumentException('Unknown upstream service.');
        return [$upstream, $upstream->endpoint->jsonRequest(
            $call->method, $call->endpoint, $call->data, $call->bearerToken, $upstream->profile->mediaType()
        )];
    }

    private static function transportError(HttpClientException $e): ApiException
    {
        return new ApiException('API transport failed.', $e->getHttpCode(), $e);
    }
}
