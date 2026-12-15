<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Gemvc\Http\Request;
use Gemvc\Stcms\Integration\NativePageHandler;
use Gemvc\Stcms\Rendering\TwigPageRenderer;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$dir = sys_get_temp_dir() . '/stcms-test-' . bin2hex(random_bytes(12));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Cannot create test directory.');
}
try {
    file_put_contents($dir . '/page.twig', '<h1>{{ title }}</h1>');
    $renderer = new TwigPageRenderer($dir);
    $handler = new NativePageHandler($renderer, ['/en/home' => 'page.twig', '/broken' => 'missing.twig']);
    $request = new Request();
    $request->requestMethod = 'GET';
    $request->requestedUrl = '/en/home?test=1';
    $response = $handler->handle($request, ['title' => '<script>alert(1)</script>']);
    check($response !== null && $response->getStatusCode() === 200, 'Expected native HTML response.');
    $request->requestedUrl = '/api/User/profile';
    check($handler->handle($request) === null, 'API must remain untouched.');
    $request->requestedUrl = '/en/home';
    $request->requestMethod = 'POST';
    check($handler->handle($request) === null, 'POST must remain untouched.');
    $request->requestMethod = 'GET';
    $request->requestedUrl = '/broken';
    check($handler->handle($request)?->getStatusCode() === 500, 'Missing template must return sanitized 500.');
    $rejected = false;
    try {
        new NativePageHandler($renderer, ['/API/User/profile' => 'page.twig']);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }
    check($rejected, 'Reserved route must be rejected.');
    echo "Native page smoke checks passed.\n";
} finally {
    unlink($dir . '/page.twig');
    rmdir($dir);
}
