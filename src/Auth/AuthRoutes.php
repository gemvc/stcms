<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Auth;

use Gemvc\Stcms\Core\ApiClient;
use Gemvc\Stcms\Core\ApiException;
use Gemvc\Stcms\Core\Response;

/** Fixed same-origin auth endpoints. No caller-selected URL, upstream or bearer token. */
final class AuthRoutes
{
    public function __construct(private AuthSession $session, private ApiClient $api)
    {
    }

    public static function isReserved(string $path): bool
    {
        return $path === '/_stcms' || str_starts_with($path, '/_stcms/');
    }

    public function handle(string $method, string $path): Response
    {
        $expected = match ($path) {
            '/_stcms/session', '/_stcms/profile' => 'GET',
            '/_stcms/login', '/_stcms/logout' => 'POST',
            default => null,
        };
        if ($expected === null) {
            return self::error('NOT_FOUND', 404);
        }
        if ($method !== $expected) {
            return self::error('METHOD_NOT_ALLOWED', 405)->setHeader('Allow', $expected);
        }
        if ($method === 'POST') {
            $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!is_string($csrf) || !$this->session->verifyCsrf($csrf)) {
                return self::error('INVALID_CSRF', 403);
            }
        }

        return match ($path) {
            '/_stcms/session' => $this->status(),
            '/_stcms/login' => $this->login(),
            '/_stcms/logout' => $this->logout(),
            '/_stcms/profile' => $this->profile(),
            default => self::error('NOT_FOUND', 404),
        };
    }

    private function status(): Response
    {
        return self::json([
            'authenticated' => $this->session->token() !== null,
            'csrfToken' => $this->session->csrfToken(),
        ]);
    }

    private function login(): Response
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $type = is_string($contentType) ? strtolower(trim(explode(';', $contentType, 2)[0])) : '';
        if ($type !== 'application/json') {
            return self::error('UNSUPPORTED_MEDIA_TYPE', 415);
        }
        $input = fopen('php://input', 'rb');
        if ($input === false) {
            return self::error('INVALID_REQUEST', 400);
        }
        try {
            $body = stream_get_contents($input, 16385);
        } finally {
            fclose($input);
        }
        if ($body === false) {
            return self::error('INVALID_REQUEST', 400);
        }
        if (strlen($body) > 16384) {
            return self::error('REQUEST_TOO_LARGE', 413);
        }
        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::error('INVALID_REQUEST', 400);
        }
        if (!is_array($data) || count($data) !== 2
            || !is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)
            || trim($data['email']) === '' || strlen($data['email']) > 254
            || $data['password'] === '' || strlen($data['password']) > 4096) {
            return self::error('INVALID_CREDENTIALS_INPUT', 400);
        }
        try {
            $result = $this->api->post('/auth/login', ['email' => $data['email'], 'password' => $data['password']]);
        } catch (ApiException $error) {
            return match ($error->httpStatus) {
                400, 401, 403, 422 => self::error('LOGIN_REJECTED', 401),
                429 => self::error('RATE_LIMITED', 429),
                default => self::error('UPSTREAM_UNAVAILABLE', 502),
            };
        }
        $token = $result['token'] ?? null;
        if (!is_string($token) || !AuthSession::validToken($token)) {
            return self::error('INVALID_UPSTREAM_RESPONSE', 502);
        }
        $this->session->signIn($token);
        return $this->status();
    }

    private function logout(): Response
    {
        $this->session->signOut();
        return $this->status();
    }

    private function profile(): Response
    {
        try {
            $profile = Profile::load($this->api, $this->session);
            return $profile === null
                ? self::error('AUTHENTICATION_REQUIRED', 401)
                : self::json(['user' => $profile]);
        } catch (ApiException $error) {
            return match ($error->httpStatus) {
                401 => self::error('AUTHENTICATION_REQUIRED', 401),
                403 => self::error('FORBIDDEN', 403),
                default => self::error('UPSTREAM_UNAVAILABLE', 502),
            };
        }
    }

    public static function error(string $code, int $status): Response
    {
        return self::json(['error' => $code], $status);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): Response
    {
        return new Response(json_encode($data, JSON_THROW_ON_ERROR), $status, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
