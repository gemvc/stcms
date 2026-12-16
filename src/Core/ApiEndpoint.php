<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Core;

use Gemvc\Http\Client\HttpRequest;

/** Immutable trusted upstream URL, limits and request construction. */
final readonly class ApiEndpoint
{
    private string $baseUrl;

    public function __construct(
        string $baseUrl,
        public int $maxResponseBytes = 1048576,
        public int $maxHeaderBytes = 65536,
    ) {
        new HttpRequest('GET', $baseUrl, maxResponseBytes: $maxResponseBytes, maxHeaderBytes: $maxHeaderBytes);
        if (parse_url($baseUrl, PHP_URL_QUERY) !== null) {
            throw new \InvalidArgumentException('API_BASE_URL must not contain a query string.');
        }
        self::validatePath((string) parse_url($baseUrl, PHP_URL_PATH));
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /** @param array<string,string> $headers */
    public function request(string $method, string $endpoint, array $headers = [], ?string $body = null): HttpRequest
    {
        return new HttpRequest($method, $this->resolveEndpoint($endpoint), $headers, $body, $this->maxResponseBytes, $this->maxHeaderBytes);
    }

    /** @param array<array-key,mixed>|null $data */
    public function jsonRequest(
        string $method,
        string $endpoint,
        ?array $data,
        #[\SensitiveParameter] ?string $jwt = null,
        string $accept = 'application/json',
    ): HttpRequest {
        $headers = ['Accept' => $accept];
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
        return $this->request($method, $endpoint, $headers, $body);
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

}
