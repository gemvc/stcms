<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Auth;

use Gemvc\Stcms\Core\ApiClient;
use Gemvc\Stcms\Core\ApiException;

/** Only explicitly selected scalar display fields may cross the presentation boundary. */
final class Profile
{
    /** @return array<string, string|int>|null */
    public static function load(ApiClient $api, AuthSession $session): ?array
    {
        $token = $session->token();
        if ($token === null) {
            return null;
        }
        try {
            $response = $api->get('/user/profile', $token);
        } catch (ApiException $error) {
            if ($error->httpStatus === 401) {
                $session->signOut();
            }
            throw $error;
        }
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            throw new ApiException('Invalid upstream profile.');
        }
        $profile = [];
        foreach (['id', 'name', 'email', 'username', 'firstName', 'lastName', 'role'] as $field) {
            $value = $data[$field] ?? null;
            if (is_int($value) || (is_string($value) && $value !== $token)) {
                $profile[$field] = $value;
            }
        }
        return $profile;
    }
}
