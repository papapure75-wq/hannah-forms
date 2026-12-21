<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\FormController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Form;
use App\Models\User;

/**
 * Pruebas de respuestas JSON duales (`Accept: application/json` / `X-Requested-With`)
 * en las acciones en vivo de `/dashboard` y `/forms/{id}`, incluyendo validación
 * CSRF (419), validación de entrada (422) y permisos RBAC (403).
 */
class LiveAjaxActionsTest
{
    private ?int $ownerId = null;
    private ?int $otherId = null;
    /** @var list<int> */
    private array $formIds = [];

    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    public function setUp(): void
    {
        try {
            self::db()->fetch('SELECT 1 AS ok');
        } catch (\Throwable $e) {
            throw new \RuntimeException('SKIP: base de datos no disponible');
        }

        $rand = bin2hex(random_bytes(3));
        $this->ownerId = User::create('Ajax Owner', "ajax-owner-{$rand}@test.local", 'clave-larga-123', 2);
        $this->otherId = User::create('Ajax Other', "ajax-other-{$rand}@test.local", 'clave-larga-123', 2);
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        unset($_POST, $_GET, $_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['REQUEST_METHOD']);

        $db = self::db();
        foreach ($this->formIds as $fid) {
            $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
        }
        $db->execute("DELETE FROM users WHERE email LIKE 'ajax-%@test.local'");
        $this->formIds = [];
        $this->ownerId = null;
        $this->otherId = null;
    }

    private function callJson(callable $fn): array
    {
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        Response::setRecordHalt(true);
        ob_start();
        try {
            $fn();
        } finally {
            $out = (string) ob_get_clean();
            $halt = Response::lastHalt() ?? [];
            Response::setRecordHalt(false);
            unset($_SERVER['HTTP_ACCEPT']);
        }
        $decoded = json_decode($out, true);
        return [
            'status' => (int) ($halt['status'] ?? $halt['code'] ?? 200),
            'type'   => (string) ($halt['type'] ?? ''),
            'body'   => is_array($decoded) ? $decoded : [],
        ];
    }

    public function testRequestWantsJsonDetectaAcceptYXRequestedWith(): void
    {
        unset($_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH']);
        assertFalse(Request::wantsJson());

        $_SERVER['HTTP_ACCEPT'] = 'application/json, text/plain, */*';
        assertTrue(Request::wantsJson());
        assertTrue(Response::wantsJson());

        unset($_SERVER['HTTP_ACCEPT']);
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        assertTrue(Request::wantsJson());
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    public function testAccionesEnVivoDashboardYFichaRespondenJsonConCsrfYPermisos(): void
    {
        $owner = (int) $this->ownerId;
        $other = (int) $this->otherId;
        $fid = Form::create($owner, 'Form Live Ajax', 'Descripción');
        $this->formIds[] = $fid;

        Auth::assumeLoggedIn($owner);
        $tok = Csrf::token();
        $ctrl = new FormController();

        // 1. Duplicar → 200 JSON con card_html, url y stats
        $_POST = ['_token' => $tok];
        $dup = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->duplicate($fid);
        });
        assertSame(200, $dup['status']);
        assertTrue((bool) ($dup['body']['ok'] ?? false));
        $copyId = (int) ($dup['body']['data']['form_id'] ?? 0);
        assertTrue($copyId > 0);
        $this->formIds[] = $copyId;
        assertTrue(str_contains((string) ($dup['body']['data']['card_html'] ?? ''), 'Copia de Form Live Ajax'));
        assertNotNull($dup['body']['csrf_token'] ?? null);

        // 2. Mover a papelera desde dashboard (context=dashboard) → 200 JSON SIN redirect
        $_POST = ['_token' => $tok, 'context' => 'dashboard'];
        $trash = $this->callJson(static function () use ($ctrl, $copyId): void {
            $ctrl->delete($copyId);
        });
        assertSame(200, $trash['status']);
        assertTrue((bool) ($trash['body']['ok'] ?? false));
        assertFalse(isset($trash['body']['redirect']), 'Desde dashboard no debe incluir redirect');
        assertSame(1, (int) ($trash['body']['data']['stats']['trashed'] ?? 0));

        // 3. Restaurar y volver a papelera + purgar definitivamente por JSON
        $_POST = ['_token' => $tok];
        $restore = $this->callJson(static function () use ($ctrl, $copyId): void {
            $ctrl->restore($copyId);
        });
        assertSame(200, $restore['status']);
        assertSame(0, (int) ($restore['body']['data']['stats']['trashed'] ?? -1));

        $_POST = ['_token' => $tok, 'context' => 'dashboard'];
        $this->callJson(static function () use ($ctrl, $copyId): void {
            $ctrl->delete($copyId);
        });
        $_POST = ['_token' => $tok];
        $purge = $this->callJson(static function () use ($ctrl, $copyId): void {
            $ctrl->purge($copyId);
        });
        assertSame(200, $purge['status']);
        assertTrue((bool) ($purge['body']['ok'] ?? false));

        // 4. Carpetas CRUD por JSON + validación 422 en duplicado
        $_POST = ['_token' => $tok, 'name' => 'Carpeta Live', 'color' => 'blue'];
        $fCreate = $this->callJson(static function () use ($ctrl): void {
            $ctrl->createFolder();
        });
        assertSame(200, $fCreate['status']);
        $folderId = (int) ($fCreate['body']['data']['folder_id'] ?? 0);
        assertTrue($folderId > 0);
        assertTrue(str_contains((string) ($fCreate['body']['data']['modal_list_html'] ?? ''), 'Carpeta Live'));

        $fDup = $this->callJson(static function () use ($ctrl): void {
            $ctrl->createFolder();
        });
        assertSame(422, $fDup['status'], 'Carpeta duplicada debe responder 422 JSON');
        assertFalse((bool) ($fDup['body']['ok'] ?? true));

        // 5. Organización en ficha por JSON
        $_POST = ['_token' => $tok, 'folder_id' => (string) $folderId, 'tags' => 'Ajax, 2026'];
        $org = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->organize($fid);
        });
        assertSame(200, $org['status']);
        assertSame(2, count((array) ($org['body']['data']['tags'] ?? [])));

        // 6. Plantillas propias (guardar con 422 vacío, guardar ok y eliminar ok por JSON)
        $_POST = ['_token' => $tok, 'name' => '', 'description' => ''];
        $tplBad = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->saveAsTemplate($fid);
        });
        assertSame(422, $tplBad['status']);

        $_POST = ['_token' => $tok, 'name' => 'Plantilla Live', 'description' => 'Prueba', 'scope' => 'personal'];
        $tplOk = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->saveAsTemplate($fid);
        });
        assertSame(200, $tplOk['status']);
        $tplId = (int) ($tplOk['body']['data']['template_id'] ?? 0);
        assertTrue($tplId > 0);
        assertTrue(str_contains((string) ($tplOk['body']['data']['templates_html'] ?? ''), 'Plantilla Live'));

        $_POST = ['_token' => $tok];
        $tplDel = $this->callJson(static function () use ($ctrl, $tplId): void {
            $ctrl->deleteTemplate($tplId);
        });
        assertSame(200, $tplDel['status']);

        // 7. Compartir por JSON (add, update, revoke) + 403 para usuario ajeno + 419 por CSRF inválido
        $_POST = ['_token' => $tok, 'target_type' => 'user', 'target_id' => (string) $other, 'access_level' => 'viewer'];
        $shAdd = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->addShare($fid);
        });
        assertSame(200, $shAdd['status']);
        assertSame(1, (int) ($shAdd['body']['data']['count'] ?? 0));
        assertTrue(str_contains((string) ($shAdd['body']['data']['list_html'] ?? ''), 'Ajax Other'));

        // CSRF inválido → 419 JSON
        $_POST = ['_token' => 'invalido', 'target_type' => 'user', 'target_id' => (string) $other, 'access_level' => 'editor'];
        $shCsrf = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->addShare($fid);
        });
        assertSame(419, $shCsrf['status']);
        assertFalse((bool) ($shCsrf['body']['ok'] ?? true));

        // Usuario ajeno intentando compartir → 403 JSON
        Auth::assumeLoggedIn($other);
        $_POST = ['_token' => Csrf::token(), 'target_type' => 'user', 'target_id' => (string) $owner, 'access_level' => 'editor'];
        $shDenied = $this->callJson(static function () use ($ctrl, $fid): void {
            $ctrl->addShare($fid);
        });
        assertSame(403, $shDenied['status']);
        assertFalse((bool) ($shDenied['body']['ok'] ?? true));

        // Limpiar carpeta por JSON
        Auth::assumeLoggedIn($owner);
        $_POST = ['_token' => Csrf::token()];
        $fDel = $this->callJson(static function () use ($ctrl, $folderId): void {
            $ctrl->deleteFolder($folderId);
        });
        assertSame(200, $fDel['status']);
    }
}
