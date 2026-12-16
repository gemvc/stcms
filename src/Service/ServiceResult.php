<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

use Gemvc\MessageEngine\Envelope;

/** A validated response; valid HTTP errors are still results, not transport failures. */
final readonly class ServiceResult
{
    /** @param array<array-key,mixed>|Envelope $payload */
    public function __construct(
        public int $statusCode,
        public ResponseProfile $profile,
        public array|Envelope $payload,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }
}
