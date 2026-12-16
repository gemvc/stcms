<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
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
if ($path === '/v1/user/profile') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) !== 'Bearer fixture-token') {
        http_response_code(401);
        echo '{"error":"unauthorized"}';
        return;
    }
    echo '{"data":{"name":"Authenticated User"}}';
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
