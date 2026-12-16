<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

use Gemvc\MessageEngine\GemvcResponse;

enum ResponseProfile: string
{
    case Json = 'json';
    case MessageV1 = 'message-v1';

    public function mediaType(): string
    {
        return match ($this) {
            self::Json => 'application/json',
            self::MessageV1 => GemvcResponse::mediaType(),
        };
    }
}
