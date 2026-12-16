<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$root = getenv('STCMS_TEST_ROOT');
if ($root === false) {
    throw new RuntimeException('Fixture project root required.');
}
session_save_path($root . '/sessions');
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/seed') {
    session_start();
    $_SESSION['jwt'] = 'fixture-token';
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
$bootstrap->runApp();
