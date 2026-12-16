<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Core;

/** Upstream HTTP, transport or JSON protocol failure. */
final class ApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }
}
