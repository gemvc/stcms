<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

use Gemvc\Stcms\Core\ApiEndpoint;

/** One server-configured API and an explicitly pinned response profile. */
final readonly class Upstream
{
    public ApiEndpoint $endpoint;

    public function __construct(
        string $baseUrl,
        public ResponseProfile $profile,
        int $maxResponseBytes = 1048576,
        int $maxHeaderBytes = 65536,
    ) {
        $this->endpoint = new ApiEndpoint($baseUrl, $maxResponseBytes, $maxHeaderBytes);
    }
}
