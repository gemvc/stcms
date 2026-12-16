<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

final class ProtocolException extends \RuntimeException
{
    public function __construct(public readonly int $httpStatus, ?\Throwable $previous = null)
    {
        parent::__construct('Upstream response does not match the configured protocol.', $httpStatus, $previous);
    }
}
