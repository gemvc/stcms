<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Auth;

/** Server-side credentials and CSRF state. Never serialize this object to the browser. */
final class AuthSession
{
    private const IDLE_SECONDS = 1800;
    private const MAX_SECONDS = 43200;

    public function __construct(bool $secureCookie = true)
    {
        if (session_status() === PHP_SESSION_NONE) {
            if (!session_start([
                'use_cookies' => 1,
                'use_only_cookies' => 1,
                'use_strict_mode' => 1,
                'use_trans_sid' => 0,
                'cookie_lifetime' => 0,
                'cookie_path' => '/',
                'cookie_domain' => '',
                'cookie_secure' => $secureCookie,
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                'cache_limiter' => 'nocache',
            ])) {
                throw new \RuntimeException('Unable to start STCMS session.');
            }
        }

        // A host that opened the session earlier must have applied equivalent settings.
        $cookie = session_get_cookie_params();
        if (session_status() !== PHP_SESSION_ACTIVE
            || !(bool) ini_get('session.use_strict_mode')
            || !(bool) ini_get('session.use_only_cookies')
            || !(bool) ini_get('session.use_cookies')
            || (bool) ini_get('session.use_trans_sid')
            || !$cookie['httponly'] || ($secureCookie && !$cookie['secure'])
            || $cookie['domain'] !== '' || $cookie['path'] !== '/'
            || $cookie['lifetime'] !== 0
            || !in_array(strtolower($cookie['samesite']), ['lax', 'strict'], true)) {
            throw new \RuntimeException('STCMS requires a hardened cookie-only PHP session.');
        }

        if (isset($_SESSION['jwt'])) {
            $now = time();
            $issued = $_SESSION['_stcms_issued'] ?? null;
            $lastSeen = $_SESSION['_stcms_seen'] ?? null;
            if (!is_string($_SESSION['jwt']) || !self::validToken($_SESSION['jwt'])
                || !is_int($issued) || !is_int($lastSeen)
                || $issued > $now || $lastSeen > $now
                || $now - $issued >= self::MAX_SECONDS
                || $now - $lastSeen >= self::IDLE_SECONDS) {
                $this->signOut();
            } else {
                $_SESSION['_stcms_seen'] = $now;
            }
        }
    }

    public static function validToken(#[\SensitiveParameter] string $token): bool
    {
        return strlen($token) <= 8192 && preg_match('#^[A-Za-z0-9._~+/-]+=*$#D', $token) === 1;
    }

    public function token(): ?string
    {
        $token = $_SESSION['jwt'] ?? null;
        return is_string($token) && self::validToken($token) ? $token : null;
    }

    public function signIn(#[\SensitiveParameter] string $token): void
    {
        if (!self::validToken($token)) {
            throw new \InvalidArgumentException('Invalid upstream bearer token.');
        }
        $this->reset();
        $_SESSION['jwt'] = $token;
        $_SESSION['_stcms_issued'] = time();
        $_SESSION['_stcms_seen'] = time();
    }

    public function signOut(): void
    {
        $this->reset();
    }

    private function reset(): void
    {
        // Discard all previous account-scoped state, before creating the new session.
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to rotate STCMS session.');
        }
        $_SESSION['_stcms_csrf'] = bin2hex(random_bytes(32));
    }

    public function csrfToken(): string
    {
        $token = $_SESSION['_stcms_csrf'] ?? null;
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_stcms_csrf'] = $token;
        }
        return $token;
    }

    public function verifyCsrf(#[\SensitiveParameter] ?string $token): bool
    {
        return $token !== null && strlen($token) === 64 && hash_equals($this->csrfToken(), $token);
    }

    /** @return array<array-key, mixed> */
    public function data(): array
    {
        return $_SESSION;
    }

    public function set(string $key, mixed $value): void
    {
        if ($key === 'jwt' || str_starts_with($key, '_stcms_')) {
            throw new \InvalidArgumentException('Reserved STCMS session key.');
        }
        $_SESSION[$key] = $value;
    }
}
