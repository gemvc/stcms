<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Service;

use Gemvc\Http\Client\HttpResponse;
use Gemvc\MessageEngine\Decoder;
use Gemvc\Stcms\Core\JsonResponseDecoder;

/** Pinned-profile decoding; never guesses a protocol or falls back to plaintext. */
final class ServiceResponseDecoder
{
    public static function decode(Upstream $upstream, HttpResponse $response): ServiceResult
    {
        try {
            $encoding = $response->header('Content-Encoding');
            if ($encoding !== null && strtolower(trim($encoding)) !== 'identity') {
                throw new \InvalidArgumentException('Unsupported content encoding.');
            }
            if (strlen($response->body) > $upstream->endpoint->maxResponseBytes) {
                throw new \InvalidArgumentException('Response body exceeds limit.');
            }
            if ($upstream->profile === ResponseProfile::Json
                && in_array($response->statusCode, [204, 205], true) && $response->body === '') {
                return new ServiceResult($response->statusCode, $upstream->profile, []);
            }
            $type = $response->header('Content-Type');
            if ($type === null || strtolower(trim(explode(';', $type, 2)[0])) !== $upstream->profile->mediaType()) {
                throw new \InvalidArgumentException('Unexpected media type.');
            }
            $payload = match ($upstream->profile) {
                ResponseProfile::Json => JsonResponseDecoder::decode($response),
                ResponseProfile::MessageV1 => (new Decoder($upstream->endpoint->maxResponseBytes))
                    ->decode($response->body, $response->statusCode, $type),
            };
            return new ServiceResult($response->statusCode, $upstream->profile, $payload);
        } catch (\Exception $e) {
            throw new ProtocolException($response->statusCode, $e);
        }
    }
}
