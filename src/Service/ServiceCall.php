<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

/** Construct these calls in trusted application code, not from arbitrary browser requests. */
final readonly class ServiceCall
{
    /** @param array<array-key,mixed>|null $data */
    public function __construct(
        public string $service,
        public string $method,
        public string $endpoint,
        public ?array $data = null,
        #[\SensitiveParameter] public ?string $bearerToken = null,
    ) {
    }
}
