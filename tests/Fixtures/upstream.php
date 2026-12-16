<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Gemvc\MessageEngine\GemvcResponse;

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_string($path) && str_starts_with($path, '/v1/message/')) {
    if (($_SERVER['HTTP_ACCEPT'] ?? '') !== GemvcResponse::mediaType()) {
        GemvcResponse::error(406, 'NOT_ACCEPTABLE', 'Wrong profile.')->show();
        return;
    }
    if ($path === '/v1/message/auth') {
        GemvcResponse::error(401, 'UNAUTHORIZED', 'Authentication required.')->show();
        return;
    }
    if ($path === '/v1/message/plain') {
        header('Content-Type: application/json');
        echo '{"data":{"unexpected":true}}';
        return;
    }
    if ($path === '/v1/message/mismatch') {
        header('Content-Type: application/vnd.gemvc+json');
        http_response_code(201);
        echo GemvcResponse::ok(['unexpected'=>true])->envelope->json();
        return;
    }
    GemvcResponse::ok([
        'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
        'method' => $_SERVER['REQUEST_METHOD'],
        'body' => file_get_contents('php://input'),
    ])->show();
    return;
}
header('Content-Type: application/json');
if ($path === '/v1/empty') {
    http_response_code(204);
    return;
}
if ($path === '/v1/redirect') {
    header('Location: /v1/echo', true, 302);
    return;
}
if ($path === '/v1/large') {
    echo str_repeat('x', 8192);
    return;
}
if ($path === '/v1/auth/login') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (($data['password'] ?? null) !== 'correct') {
        http_response_code(401);
        echo '{"error":"private upstream login detail"}';
        return;
    }
    $token = match ($data['email'] ?? '') {
        'expired@example.test' => 'expired-token',
        'forbidden@example.test' => 'forbidden-token',
        'unavailable@example.test' => 'unavailable-token',
        'malformed@example.test' => '',
        default => 'fixture-token',
    };
    echo json_encode(['token' => $token, 'refresh_token' => 'private-refresh']);
    return;
}
if ($path === '/v1/user/profile') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) === 'Bearer forbidden-token') {
        http_response_code(403);
        echo '{"error":"forbidden"}';
        return;
    }
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) === 'Bearer unavailable-token') {
        http_response_code(503);
        echo '{"error":"unavailable"}';
        return;
    }
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) !== 'Bearer fixture-token') {
        http_response_code(401);
        echo '{"error":"unauthorized"}';
        return;
    }
    echo '{"data":{"name":"Authenticated User","token":"fixture-token","refresh_token":"private-refresh","password":"private-password","metadata":{"secret":"private"}}}';
    return;
}
if ($path !== '/v1/echo') {
    http_response_code(404);
    echo '{"error":"wrong API prefix"}';
    return;
}
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'body' => base64_encode(file_get_contents('php://input')),
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'query' => $_GET,
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
], JSON_THROW_ON_ERROR);
