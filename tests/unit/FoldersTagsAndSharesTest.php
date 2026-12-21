<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AnalyticsController;
use App\Controllers\BuilderController;
use App\Controllers\FormController;
use App\Controllers\ResponsesController;
use App\Core\Access;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Models\Form;
use App\Models\FormFolder;
use App\Models\FormShare;
use App\Models\FormTag;
use App\Models\RoleGroup;
use App\Models\Submission;
use App\Models\User;

/**
 * Cobertura integral de carpetas, etiquetas y propiedad compartida (migración 0026):
 *  - CRUD y aislamiento de carpetas/etiquetas + filtrado en Form::page().
 *  - Compartición por usuario individual y por grupo de roles.
 *  - Enforcement RBAC en endpoints críticos: viewer vs editor vs owner.
 *  - Revocación de acceso y exclusión de formularios en papelera aunque estén compartidos.
 */
class FoldersTagsAndSharesTest
{
    private ?int $ownerId = null;
    private ?int $guestId = null;
    private ?int $groupMemberId = null;
    private ?int $groupId = null;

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
        $this->ownerId = User::create('Owner FTS', "fts-owner-{$rand}@test.local", 'clave-larga-123', 2);
        $this->guestId = User::create('Guest FTS', "fts-guest-{$rand}@test.local", 'clave-larga-123', 2);
        $this->groupMemberId = User::create('Group Member FTS', "fts-member-{$rand}@test.local", 'clave-larga-123', 2);

        $this->groupId = RoleGroup::create('Grupo FTS ' . $rand, 'Grupo de prueba', [2]);
        RoleGroup::setUsers($this->groupId, [$this->groupMemberId]);
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        unset($_POST, $_GET, $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_CSRF_TOKEN']);

        $db = self::db();
        foreach ($this->formIds as $fid) {
            $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
        }
        if ($this->groupId !== null) {
            $db->execute('DELETE FROM role_groups WHERE id = :id', ['id' => $this->groupId]);
        }
        $db->execute("DELETE FROM users WHERE email LIKE 'fts-%@test.local'");
        $this->formIds = [];
        $this->ownerId = null;
        $this->guestId = null;
        $this->groupMemberId = null;
        $this->groupId = null;
    }

    private function conHalt(callable $fn): array
    {
        Response::setRecordHalt(true);
        ob_start();
        try {
            $fn();
        } finally {
            ob_end_clean();
            $halt = Response::lastHalt() ?? [];
            Response::setRecordHalt(false);
        }
        return $halt;
    }

    public function testCarpetasYEtiquetasCrudAislamientoYFiltradoEnDashboard(): void
    {
        $owner = (int) $this->ownerId;
        $guest = (int) $this->guestId;

        $f1 = Form::create($owner, 'Encuesta RRHH', 'Clima laboral');
        $f2 = Form::create($owner, 'Encuesta Ventas', 'Feedback clientes');
        $this->formIds[] = $f1;
        $this->formIds[] = $f2;

        // Crear, renombrar y asignar carpeta
        $folderId = FormFolder::create($owner, 'Recursos Humanos', 'blue');
        assertTrue(FormFolder::update($folderId, $owner, 'RRHH 2026', 'emerald'));
        // Otro usuario NO puede renombrar ni borrar la carpeta ajena
        assertFalse(FormFolder::update($folderId, $guest, 'Hackeada', 'rose'));
        assertFalse(FormFolder::delete($folderId, $guest));

        Form::setFolder($f1, $folderId);
        FormTag::syncForForm($f1, $owner, ['RRHH', 'Prioritario', 'rrhh']);

        $tagsF1 = FormTag::forForm($f1);
        assertSame(2, count($tagsF1), 'Las etiquetas se dedupen sin importar mayúsculas');
        $rrhhTagId = (int) $tagsF1[0]['id'];

        // Filtrado por carpeta específica y "Sin carpeta"
        $inFolder = Form::page($owner, false, ['carpeta' => (string) $folderId]);
        assertSame(1, $inFolder['total']);
        assertSame($f1, (int) $inFolder['items'][0]['id']);
        assertSame('RRHH 2026', (string) $inFolder['items'][0]['folder_name']);

        $noFolder = Form::page($owner, false, ['carpeta' => 'none']);
        assertSame(1, $noFolder['total']);
        assertSame($f2, (int) $noFolder['items'][0]['id']);

        // Filtrado por etiqueta
        $byTag = Form::page($owner, false, ['etiqueta' => (string) $rrhhTagId]);
        assertSame(1, $byTag['total']);
        assertSame($f1, (int) $byTag['items'][0]['id']);

        // Aislamiento: guest no puede asignar la carpeta de owner a su propio formulario
        $guestForm = Form::create($guest, 'Form Guest', 'Propio');
        $this->formIds[] = $guestForm;
        Auth::assumeLoggedIn($guest);
        $_POST = ['_token' => Csrf::token(), 'folder_id' => (string) $folderId, 'tags' => ''];
        $halt = $this->conHalt(static function () use ($guestForm): void {
            (new FormController())->organize($guestForm);
        });
        assertSame(403, (int) ($halt['code'] ?? 0), 'No se puede asignar una carpeta ajena');

        // Borrar carpeta deja los formularios sin carpeta (ON DELETE SET NULL)
        assertTrue(FormFolder::delete($folderId, $owner));
        $f1After = Form::find($f1, false);
        assertNull($f1After['folder_id']);
    }

    public function testCompartirPorUsuarioYGrupoEnforcementViewerVsEditorYRevocacion(): void
    {
        $owner = (int) $this->ownerId;
        $guest = (int) $this->guestId;
        $member = (int) $this->groupMemberId;
        $gid = (int) $this->groupId;

        $fid = Form::create($owner, 'Formulario Compartido', 'Colaboración');
        $this->formIds[] = $fid;
        $sid = Submission::create($fid, '127.0.0.1', 'TestAgent');

        // 1. Compartir con guest como VIEWER
        $shareUserId = FormShare::grant($fid, $guest, null, FormShare::LEVEL_VIEWER, $owner);
        assertSame('viewer', FormShare::effectiveLevel($fid, $guest));

        // Guest ve el formulario en su dashboard ("Compartidos conmigo")
        $sharedPage = Form::page($guest, false, ['propiedad' => 'shared']);
        assertSame(1, $sharedPage['total']);
        assertSame($fid, (int) $sharedPage['items'][0]['id']);

        // Política RBAC para VIEWER
        Auth::assumeLoggedIn($guest);
        assertTrue(Access::canView($owner, $fid), 'Viewer puede ver ficha');
        assertFalse(Access::canEdit($owner, $fid), 'Viewer NO puede editar');
        assertFalse(Access::canDelete($owner, $fid), 'Viewer NO puede eliminar');
        assertFalse(Access::canShare($owner), 'Viewer NO puede gestionar compartición');

        // Endpoints críticos: viewer bloqueado con 403 en builder, update, delete, share y borrar respuesta
        $tok = Csrf::token();
        $_POST = ['_token' => $tok, 'title' => 'Intento', 'description' => 'X'];

        $hBuilder = $this->conHalt(static function () use ($fid): void {
            (new BuilderController())->show($fid);
        });
        assertSame(403, (int) ($hBuilder['code'] ?? 0), 'Viewer recibe 403 en /builder');

        $hUpdate = $this->conHalt(static function () use ($fid): void {
            (new FormController())->update($fid);
        });
        assertSame(403, (int) ($hUpdate['code'] ?? 0), 'Viewer recibe 403 en /update');

        $hDelResp = $this->conHalt(static function () use ($fid, $sid): void {
            (new ResponsesController())->delete($fid, $sid);
        });
        assertSame(403, (int) ($hDelResp['code'] ?? 0), 'Viewer recibe 403 al intentar borrar respuesta');

        // Viewer SÍ puede acceder a analítica (no devuelve 403)
        $hAnalytics = $this->conHalt(static function () use ($fid): void {
            (new AnalyticsController())->show($fid);
        });
        assertTrue((int) ($hAnalytics['code'] ?? 200) !== 403, 'Viewer puede ver analítica');

        // 2. Subir a guest a EDITOR
        assertTrue(FormShare::updateLevel($shareUserId, $fid, FormShare::LEVEL_EDITOR));
        assertSame('editor', FormShare::effectiveLevel($fid, $guest));
        assertTrue(Access::canEdit($owner, $fid), 'Editor puede editar');
        assertFalse(Access::canDelete($owner, $fid), 'Editor NO puede eliminar/mover a papelera');
        assertFalse(Access::canShare($owner), 'Editor NO puede gestionar compartición');

        $hEditorDel = $this->conHalt(static function () use ($fid): void {
            (new FormController())->delete($fid);
        });
        assertSame(403, (int) ($hEditorDel['code'] ?? 0), 'Editor recibe 403 al intentar eliminar');

        $hEditorShare = $this->conHalt(static function () use ($fid, $member): void {
            $_POST = ['_token' => Csrf::token(), 'target_type' => 'user', 'target_id' => (string) $member, 'access_level' => 'viewer'];
            (new FormController())->addShare($fid);
        });
        assertSame(403, (int) ($hEditorShare['code'] ?? 0), 'Editor recibe 403 al intentar compartir');

        // 3. Compartir con GRUPO DE ROLES como EDITOR: el miembro del grupo hereda acceso
        $shareGroupId = FormShare::grant($fid, null, $gid, FormShare::LEVEL_EDITOR, $owner);
        Auth::assumeLoggedIn($member);
        assertSame('editor', FormShare::effectiveLevel($fid, $member));
        assertTrue(Access::canEdit($owner, $fid), 'Miembro de grupo editor hereda permiso de edición');
        assertFalse(Access::canDelete($owner, $fid), 'Miembro de grupo editor NO puede eliminar');

        $memberShared = Form::page($member, false, ['propiedad' => 'shared']);
        assertSame(1, $memberShared['total']);

        // 4. Si el formulario pasa a la papelera, desaparece para los usuarios compartidos
        assertTrue(Form::softDelete($fid, $owner));
        assertNull(FormShare::effectiveLevel($fid, $member), 'Formulario en papelera no concede acceso compartido');
        assertSame(0, Form::page($member, false, ['propiedad' => 'shared'])['total']);
        assertNotNull(Form::restore($fid));
        assertSame('editor', FormShare::effectiveLevel($fid, $member));

        // 5. Revocar ambos accesos quita todo permiso inmediatamente
        assertTrue(FormShare::revoke($shareUserId, $fid));
        assertTrue(FormShare::revoke($shareGroupId, $fid));
        assertNull(FormShare::effectiveLevel($fid, $guest));
        assertNull(FormShare::effectiveLevel($fid, $member));
        assertFalse(Access::canView($owner, $fid));
    }
}
