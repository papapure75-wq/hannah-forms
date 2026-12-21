<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/autoload.php';

$raiz = dirname(__DIR__);

// Redirección automática al instalador (estilo WordPress) antes de tocar la BD
// o fallar por falta de `.env`. Solo aplica a peticiones HTTP reales.
if (PHP_SAPI !== 'cli') {
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $wantsJson = str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest';

    $redireccion = \App\Services\InstallGuard::resolverRedireccionInstalacion(
        $raiz,
        (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'),
        (string) ($_SERVER['REQUEST_URI'] ?? '/'),
        $wantsJson
    );

    if ($redireccion !== null) {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        if (isset($redireccion['json'])) {
            http_response_code($redireccion['status']);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($redireccion['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            http_response_code($redireccion['status']);
            header('Location: ' . $redireccion['location']);
        }
        exit;
    }
}

// El modo mantenimiento se comprueba ANTES del bootstrap: durante una migración
// la base puede estar a medio camino y `config/bootstrap.php` mataría el proceso
// al no poder conectar. El lock vive en disco justo por eso.
if (is_file($raiz . '/.env')) {
    \App\Core\Env::load($raiz . '/.env');
}

$mantenimiento = \App\Core\Maintenance::activo();
if ($mantenimiento !== null) {
    $appMantenimiento = \App\Core\Config::get('app', []);

    http_response_code(503);
    header('Retry-After: 120');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    $frameMantenimiento = (string) ($appMantenimiento['frame_options'] ?? 'DENY');
    if ($frameMantenimiento !== '') {
        header('X-Frame-Options: ' . $frameMantenimiento);
    }

    $cspMantenimiento = (string) ($appMantenimiento['csp_policy'] ?? '');
    if ($cspMantenimiento !== '') {
        header('Content-Security-Policy: ' . $cspMantenimiento);
    }

    \App\Core\View::render('update/maintenance', [
        'motivo' => $mantenimiento['motivo'],
        'volver' => '/',
    ], 'update');
    exit;
}

require_once __DIR__ . '/../config/bootstrap.php';

use App\Core\Router;

// Headers de seguridad base.
// La CSP tiene default SEGURO en config/config.php (no hace falta tocar .env).
// Exige que los scripts estén externalizados, que ya es el caso: no hay
// <script> inline ni handlers en línea en ninguna vista. Para desactivarla
// del todo hay que poner CSP_POLICY= (vacío) a propósito.
// FRAME_OPTIONS permite DENY (default), SAMEORIGIN o vacío para embeber forms.
$app = \App\Core\Config::get('app', []);
$frameOptions = (string) ($app['frame_options'] ?? 'DENY');
if ($frameOptions !== '') {
    header('X-Frame-Options: ' . $frameOptions);
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$csp = (string) ($app['csp_policy'] ?? '');
if ($csp !== '') {
    header('Content-Security-Policy: ' . $csp);
}

$router = new Router();

require_once __DIR__ . '/../config/routes.php';

$router->dispatch(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'
);