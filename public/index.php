<?php

declare(strict_types=1);

// Con el servidor integrado de PHP, deja que sirva directamente los archivos estáticos.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Vigilante\App;
use Vigilante\Http\Controller\AuthController;
use Vigilante\Http\Controller\FeedController;
use Vigilante\Http\Controller\WatchController;
use Vigilante\Http\HttpError;
use Vigilante\Http\Router;
use Vigilante\Http\Session;
use Vigilante\Http\View;

$app = App::boot();
$config = $app->config;
$view = new View(dirname(__DIR__) . '/templates');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");

try {
    Session::start(str_starts_with($config->appUrl(), 'https://'));

    if ($method === 'POST' && !Session::verifyCsrf($_POST['_csrf'] ?? null)) {
        throw HttpError::forbidden('La sesión ha caducado o el formulario no es válido. Recarga la página y vuelve a intentarlo.');
    }

    $auth = static fn () => new AuthController($app->users(), $view, $config);
    $watches = static function () use ($app, $view, $config): WatchController {
        $userId = Session::userId();
        if ($userId === null || $app->users()->find($userId) === null) {
            redirect('/login');
        }

        return new WatchController(
            $userId,
            $app->watches(),
            $app->snapshots(),
            $view,
            $app->fetcher(),
            $app->checker(),
            $config->int('WATCH_MIN_FREQUENCY', 5),
            $config->appUrl(),
        );
    };

    $router = new Router();
    $router->get('/', static fn () => redirect(Session::userId() ? '/vigilancias' : '/login'));
    $router->get('/login', static fn () => $auth()->showLogin());
    $router->post('/login', static fn () => $auth()->login());
    $router->get('/registro', static fn () => $auth()->showRegister());
    $router->post('/registro', static fn () => $auth()->register());
    $router->post('/logout', static fn () => $auth()->logout());

    $router->get('/vigilancias', static fn () => $watches()->index());
    $router->get('/vigilancias/nueva', static fn () => $watches()->create());
    $router->post('/vigilancias/nueva', static fn () => $watches()->store());
    $router->get('/vigilancias/{id}', static fn (string $id) => $watches()->show($id));
    $router->get('/vigilancias/{id}/editar', static fn (string $id) => $watches()->edit($id));
    $router->post('/vigilancias/{id}/editar', static fn (string $id) => $watches()->update($id));
    $router->post('/vigilancias/{id}/borrar', static fn (string $id) => $watches()->delete($id));
    $router->post('/vigilancias/{id}/comprobar', static fn (string $id) => $watches()->checkNow($id));
    $router->get('/vigilancias/{id}/cambios/{snapshotId}', static fn (string $id, string $snapshotId) => $watches()->diff($id, $snapshotId));

    $router->get('/feed/{token:hex}.xml', static fn (string $token) => (new FeedController($app->watches(), $app->snapshots(), $config->appUrl()))->show($token));

    echo $router->dispatch($method, $path);
} catch (HttpError $e) {
    echo $view->render('error', ['title' => 'Error', 'message' => $e->getMessage()], $e->getCode() ?: 400);
} catch (Throwable $e) {
    error_log((string) $e);
    $message = $config->bool('APP_DEBUG') ? $e->getMessage() : 'Algo ha fallado. Revisa el registro de errores del servidor.';
    echo $view->render('error', ['title' => 'Error', 'message' => $message], 500);
}
