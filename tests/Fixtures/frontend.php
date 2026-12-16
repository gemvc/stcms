<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$root = getenv('STCMS_TEST_ROOT');
if ($root === false) {
    throw new RuntimeException('Fixture project root required.');
}
session_save_path($root . '/sessions');
if (in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/seed', '/seed-expired'], true)) {
    $session = new \Gemvc\Stcms\Auth\AuthSession();
    $session->signIn('fixture-token');
    if (str_starts_with($_SERVER['REQUEST_URI'], '/seed-expired')) {
        $_SESSION['_stcms_seen'] = time() - 1801;
    }
    session_write_close();
    echo 'seeded';
    return;
}
if (str_starts_with($_SERVER['REQUEST_URI'], '/dynamic/') || $_SERVER['REQUEST_URI'] === '/runtime-error') {
    $router = new \Gemvc\Stcms\Core\Router();
    $router->get('/dynamic/{id}', static function (\Gemvc\Stcms\Core\Request $request): \Gemvc\Stcms\Core\Response {
        return new \Gemvc\Stcms\Core\Response((string) $request->getRouteParam('id'));
    });
    $router->get('/runtime-error', static function (): never {
        throw new RuntimeException('private upstream details');
    });
    $engine = new \Gemvc\Stcms\Core\TemplateEngine([$root . '/pages'], $root);
    (new \Gemvc\Stcms\Core\Application($router, $engine))->run();
    return;
}
$bootstrap = new \Gemvc\Stcms\Core\Bootstrap($root);
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/aggregate') {
    $router = new \Gemvc\Stcms\Core\Router();
    $router->get('/aggregate', static function ($request, \Gemvc\Stcms\Core\Application $app): \Gemvc\Stcms\Core\Response {
        $results = $app->getServiceGateway()->sendAll([
            'catalog' => new \Gemvc\Stcms\Service\ServiceCall('catalog', 'GET', '/message/ok', bearerToken: 'catalog-only'),
            'billing' => new \Gemvc\Stcms\Service\ServiceCall('billing', 'GET', '/echo'),
            'auth' => new \Gemvc\Stcms\Service\ServiceCall('catalog', 'GET', '/message/auth'),
            'wrong' => new \Gemvc\Stcms\Service\ServiceCall('catalog', 'GET', '/message/plain'),
        ]);
        $out = [];
        foreach ($results as $key => $result) {
            if ($result instanceof \Gemvc\Stcms\Service\ServiceResult) {
                $out[$key] = [
                    'status' => $result->statusCode,
                    'data' => $result->payload instanceof \Gemvc\MessageEngine\Envelope ? $result->payload->data() : $result->payload,
                ];
            } else {
                $out[$key] = ['failure' => get_class($result)];
            }
        }
        return (new \Gemvc\Stcms\Core\Response())->json($out);
    });
    $bootstrap->createApplication($router)->run();
    return;
}
$bootstrap->runApp();
