<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Core;

use Gemvc\Http\Client\HttpResponse;

/** JSON-array compatibility decoding shared by legacy and typed gateway APIs. */
final class JsonResponseDecoder
{
    /** @return array<array-key,mixed> */
    public static function decode(HttpResponse $response): array
    {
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
