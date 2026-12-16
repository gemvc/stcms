<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Core;

use Gemvc\Http\Client\Exception\HttpClientException;
use Gemvc\Http\Client\HttpClient;
use Gemvc\Http\Client\HttpClientInterface;
use Gemvc\Http\Client\HttpRequest;
use Gemvc\Http\Client\HttpResponse;

/**
 * HTTP boundary for a single configured upstream.
 *
 * The base URL is trusted server configuration, never a browser-provided URL.
 * JSON convenience methods retain the existing array-returning API.
 */
class ApiClient
{
    private HttpClientInterface $client;
    private ApiEndpoint $endpoint;

    public function __construct(
        string $baseUrl,
        ?HttpClientInterface $client = null,
        int $maxResponseBytes = 1048576,
        int $maxHeaderBytes = 65536,
    ) {
        $this->endpoint = new ApiEndpoint($baseUrl, $maxResponseBytes, $maxHeaderBytes);
        $this->client = $client ?? (new HttpClient())->setTimeouts(10, 30)->setUserAgent('STCMS/1.0');
    }

    /**
     * Raw request/response transport for protocol adapters.
     * HTTP error statuses remain responses; transport failures throw ApiException.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $endpoint, array $headers = [], ?string $body = null): HttpResponse
    {
        return $this->send($this->endpoint->request($method, $endpoint, $headers, $body));
    }

    private function send(HttpRequest $request): HttpResponse
    {
        try {
            return $this->client->send($request);
        } catch (HttpClientException $e) {
            throw new ApiException('API transport failed.', $e->getHttpCode(), $e);
        }
    }

    /** @return array<array-key, mixed> */
    public function get(string $endpoint, #[\SensitiveParameter] ?string $jwt = null): array
    {
        return $this->requestJson('GET', $endpoint, null, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function post(string $endpoint, array $data = [], #[\SensitiveParameter] ?string $jwt = null): array
    {
        return $this->requestJson('POST', $endpoint, $data, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function put(string $endpoint, array $data = [], #[\SensitiveParameter] ?string $jwt = null): array
    {
        return $this->requestJson('PUT', $endpoint, $data, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function patch(string $endpoint, array $data = [], #[\SensitiveParameter] ?string $jwt = null): array
    {
        return $this->requestJson('PATCH', $endpoint, $data, $jwt);
    }

    /** @return array<array-key, mixed> */
    public function delete(string $endpoint, #[\SensitiveParameter] ?string $jwt = null): array
    {
        return $this->requestJson('DELETE', $endpoint, null, $jwt);
    }

    public function authenticate(string $email, #[\SensitiveParameter] string $password): ?string
    {
        try {
            $response = $this->post('/auth/login', ['email' => $email, 'password' => $password]);
            $token = $response['token'] ?? null;
            return is_string($token) && $token !== '' ? $token : null;
        } catch (ApiException) {
            return null;
        }
    }

    public function getBaseUrl(): string
    {
        return $this->endpoint->getBaseUrl();
    }

    /**
     * @param array<array-key, mixed>|null $data
     * @return array<array-key, mixed>
     */
    private function requestJson(string $method, string $endpoint, ?array $data, #[\SensitiveParameter] ?string $jwt): array
    {
        $response = $this->send($this->endpoint->jsonRequest($method, $endpoint, $data, $jwt));
        if (!$response->isSuccessful()) {
            // Do not place upstream body, URL or bearer credentials in the public message.
            throw new ApiException('API returned an unsuccessful HTTP status.', $response->statusCode);
        }
        return JsonResponseDecoder::decode($response);
    }
}
