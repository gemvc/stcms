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
    private string $baseUrl;

    public function __construct(
        string $baseUrl,
        ?HttpClientInterface $client = null,
        private readonly int $maxResponseBytes = 1048576,
        private readonly int $maxHeaderBytes = 65536,
    ) {
        // Use the transport's validation for HTTP(S), userinfo and fragment rules.
        new HttpRequest('GET', $baseUrl, maxResponseBytes: $maxResponseBytes, maxHeaderBytes: $maxHeaderBytes);
        if (parse_url($baseUrl, PHP_URL_QUERY) !== null) {
            throw new \InvalidArgumentException('API_BASE_URL must not contain a query string.');
        }
        self::validatePath((string) parse_url($baseUrl, PHP_URL_PATH));
        $this->baseUrl = rtrim($baseUrl, '/');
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
        $request = new HttpRequest(
            $method,
            $this->resolveEndpoint($endpoint),
            $headers,
            $body,
            $this->maxResponseBytes,
            $this->maxHeaderBytes,
        );

        try {
            return $this->client->send($request);
        } catch (HttpClientException $e) {
            throw new ApiException('API transport failed.', $e->getHttpCode(), $e);
        }
    }

    /** @return array<array-key, mixed> */
    public function get(string $endpoint, ?string $jwt = null): array
    {
        return $this->requestJson('GET', $endpoint, null, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function post(string $endpoint, array $data = [], ?string $jwt = null): array
    {
        return $this->requestJson('POST', $endpoint, $data, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function put(string $endpoint, array $data = [], ?string $jwt = null): array
    {
        return $this->requestJson('PUT', $endpoint, $data, $jwt);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function patch(string $endpoint, array $data = [], ?string $jwt = null): array
    {
        return $this->requestJson('PATCH', $endpoint, $data, $jwt);
    }

    /** @return array<array-key, mixed> */
    public function delete(string $endpoint, ?string $jwt = null): array
    {
        return $this->requestJson('DELETE', $endpoint, null, $jwt);
    }

    public function authenticate(string $email, string $password): ?string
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
        return $this->baseUrl;
    }

    /**
     * A leading slash is relative to the configured API prefix, not the host root.
     * Preserve query bytes; reject absolute URLs, authority overrides and path traversal.
     */
    private function resolveEndpoint(string $endpoint): string
    {
        if (str_starts_with($endpoint, '//')
            || preg_match('/\A[a-z][a-z0-9+.-]*:/i', $endpoint) === 1
            || preg_match('/[\x00-\x20\x7f]/', $endpoint) === 1
            || str_contains($endpoint, '\\') || str_contains($endpoint, '#')) {
            throw new \InvalidArgumentException('API endpoint must be relative to API_BASE_URL.');
        }

        $path = explode('?', $endpoint, 2)[0];
        self::validatePath($path);
        return $this->baseUrl . '/' . ltrim($endpoint, '/');
    }

    private static function validatePath(string $path): void
    {
        if (preg_match('/%(?![0-9a-f]{2})|%(?:2f|5c|25)/i', $path) === 1
            || str_contains($path, '//')) {
            throw new \InvalidArgumentException('Ambiguous API path.');
        }
        foreach (explode('/', $path) as $segment) {
            $decoded = rawurldecode($segment);
            if ($decoded === '.' || $decoded === '..' || str_contains($decoded, ';')
                || preg_match('/[\x00-\x1f\x7f]/', $decoded) === 1) {
                throw new \InvalidArgumentException('Ambiguous API path.');
            }
        }
    }

    /**
     * @param array<array-key, mixed>|null $data
     * @return array<array-key, mixed>
     */
    private function requestJson(string $method, string $endpoint, ?array $data, ?string $jwt): array
    {
        $headers = ['Accept' => 'application/json'];
        if ($jwt !== null && $jwt !== '') {
            $headers['Authorization'] = 'Bearer ' . $jwt;
        }
        $body = null;
        if ($data !== null) {
            $headers['Content-Type'] = 'application/json';
            try {
                $body = json_encode($data, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new ApiException('API request JSON encoding failed.', previous: $e);
            }
        }

        $response = $this->request($method, $endpoint, $headers, $body);
        if (!$response->isSuccessful()) {
            // Do not place upstream body, URL or bearer credentials in the public message.
            throw new ApiException('API returned an unsuccessful HTTP status.', $response->statusCode);
        }
        if (in_array($response->statusCode, [204, 205], true) && $response->body === '') {
            return [];
        }
        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException('API response is not valid JSON.', $response->statusCode, $e);
        }
        if (!is_array($decoded)) {
            throw new ApiException('API JSON response must contain an object or array.', $response->statusCode);
        }
        return $decoded;
    }
}
