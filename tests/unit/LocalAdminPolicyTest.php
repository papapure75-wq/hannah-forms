<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AccountController;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Core\AppSettings;
use App\Core\Auth;
use App\Core\Brand;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;

/**
 * Política de operación local controlada por el administrador:
 * 1) `/register` bloqueado (redirect a `/login` o 403 JSON) sin crear cuentas.
 * 2) Marca unificada global bajo control exclusivo del administrador: un
 *    usuario normal no puede editarla y ve la marca global del admin.
 * 3) Los cambios de marca hechos por el admin se reflejan en otras cuentas y
 *    en formularios públicos.
 */
class LocalAdminPolicyTest
{
    private ?int $adminId = null;
    private ?int $userId = null;
    private string $csrf = '';
    /** @var array<string, ?string> */
    private array $prevBrand = [];

    public function setUp(): void
    {
        try {
            Database::getInstance(Config::db())->fetch('SELECT 1 AS ok');
        } catch (\Throwable $e) {
            throw new \RuntimeException('SKIP: base de datos no disponible');
        }

        foreach ([Brand::NAME, Brand::COLOR] as $k) {
            $this->prevBrand[$k] = AppSettings::get($k);
        }

        $suffix = bin2hex(random_bytes(3));
        $this->adminId = User::create('Policy Admin', 'policy-admin-' . $suffix . '@test.local', 'clave-larga-123', 1);
        $this->userId  = User::create('Policy User', 'policy-user-' . $suffix . '@test.local', 'clave-larga-123', 2);
        $this->csrf = Csrf::token();
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        AppSettings::forgetForTesting();
        Config::forgetForTesting();
        unset($_POST, $_GET, $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_CSRF_TOKEN']);

        foreach ($this->prevBrand as $k => $v) {
            if ($v === null) {
                AppSettings::delete($k);
            } else {
                AppSettings::set($k, $v);
            }
        }

        Database::getInstance(Config::db())->execute("DELETE FROM users WHERE email LIKE 'policy-%@test.local'");
    }

    public function testRegisterEstaBloqueadoEnNavegadorYEnJson(): void
    {
        $db = Database::getInstance(Config::db());
        $antes = (int) $db->fetch('SELECT COUNT(*) AS c FROM users')['c'];

        // Navegador: GET y POST redirigen a /login con mensaje flash
        Response::setRecordHalt(true);
        (new AuthController())->showRegister();
        $hGet = Response::lastHalt();
        assertSame('redirect', $hGet['type'] ?? null);
        assertSame('/login', $hGet['url'] ?? null);
        assertTrue(Session::hasFlash('error'), 'debe explicar que las cuentas las gestiona el administrador');

        $_POST = [
            '_token'           => $this->csrf,
            'name'             => 'Intruso',
            'email'            => 'policy-intruso@test.local',
            'password'         => 'clave-larga-123',
            'password_confirm' => 'clave-larga-123',
        ];
        (new AuthController())->register();
        $hPost = Response::lastHalt();
        assertSame('redirect', $hPost['type'] ?? null);
        assertSame('/login', $hPost['url'] ?? null);

        // JSON/AJAX: 403 con mensaje controlado
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        ob_start();
        try {
            (new AuthController())->register();
        } finally {
            $body = (string) ob_get_clean();
        }
        $hJson = Response::lastHalt();
        assertSame(403, (int) ($hJson['status'] ?? 0));
        $decoded = json_decode($body, true);
        assertSame(false, $decoded['ok'] ?? null);

        $despues = (int) $db->fetch('SELECT COUNT(*) AS c FROM users')['c'];
        assertSame($antes, $despues, 'ninguna cuenta se creó desde /register');
    }

    public function testUsuarioNormalNoPuedeModificarMarcaYAdminRedirigeAGlobal(): void
    {
        // Usuario normal: /account/brand GET y POST cortan con 403
        Auth::assumeLoggedIn((int) $this->userId);
        Response::setRecordHalt(true);

        (new AccountController())->showBrand();
        $hGet = Response::lastHalt();
        assertSame('abort', $hGet['type'] ?? null);
        assertSame(403, (int) ($hGet['code'] ?? 0));

        $_POST = ['_token' => $this->csrf, 'instance_name' => 'Hack', 'instance_color' => '#123456'];
        (new AccountController())->updateBrand();
        $hPost = Response::lastHalt();
        assertSame('abort', $hPost['type'] ?? null);
        assertSame(403, (int) ($hPost['code'] ?? 0));

        // Admin: /account/brand redirige a la configuración global
        Auth::assumeLoggedIn((int) $this->adminId);
        (new AccountController())->showBrand();
        $hAdmin = Response::lastHalt();
        assertSame('redirect', $hAdmin['type'] ?? null);
        assertSame('/admin/settings/brand', $hAdmin['url'] ?? null);
    }

    public function testCambioDeMarcaPorAdminSeReflejaEnOtrasCuentasYPublico(): void
    {
        Auth::assumeLoggedIn((int) $this->adminId);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            '_token'         => $this->csrf,
            'instance_name'  => 'Institucion Global',
            'instance_color' => '#0f766e',
        ];
        Response::setRecordHalt(true);
        (new AdminController())->updateBrand();

        // Clave siempre global (sin prefijo u{id}:)
        assertSame('instance_name', Brand::key(Brand::NAME));
        assertSame('Institucion Global', Brand::name());
        assertSame('#0f766e', Brand::color());

        // Otra cuenta (usuario normal) ve exactamente la marca global del admin
        Auth::assumeLoggedIn((int) $this->userId);
        assertSame('Institucion Global', Brand::name());
        assertSame('#0f766e', Brand::color());

        // Visitante anónimo (formulario público / login) ve exactamente la misma marca
        Auth::forgetCache();
        Session::destroy();
        assertSame('Institucion Global', Brand::name());
        assertSame('#0f766e', Brand::color());
        assertTrue(str_contains(Brand::themeCss(), '--vf-primary:#0f766e'));
    }
}
