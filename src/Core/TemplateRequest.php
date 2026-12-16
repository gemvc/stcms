<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Core;

/** Public request metadata only; no request body, cookies or authorization header. */
final class TemplateRequest
{
    public function __construct(private string $method, private string $path, private array $query, private array $routeParams)
    {
    }

    public function getMethod(): string { return $this->method; }
    public function getPath(): string { return $this->path; }
    public function getQuery(?string $key = null): mixed { return $key === null ? $this->query : ($this->query[$key] ?? null); }
    public function getRouteParams(): array { return $this->routeParams; }
    public function getRouteParam(string $key): mixed { return $this->routeParams[$key] ?? null; }
    public function isGet(): bool { return $this->method === 'GET'; }
    public function isPost(): bool { return $this->method === 'POST'; }
}
