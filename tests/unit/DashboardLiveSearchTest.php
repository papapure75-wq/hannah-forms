<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\DashboardController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Models\Form;
use App\Models\FormFolder;
use App\Models\User;

/**
 * Pruebas del endpoint AJAX de búsqueda y filtros en vivo de `/dashboard`,
 * compatibilidad HTML para peticiones normales y contratos del portal del menú ⋮.
 */
class DashboardLiveSearchTest
{
    private ?int $ownerId = null;
    /** @var list<int> */
    private array $formIds = [];
    /** @var list<int> */
    private array $folderIds = [];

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
        $this->ownerId = User::create('Dash Live', "dashlive-{$rand}@test.local", 'clave-larga-123', 2);
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        unset($_GET, $_POST, $_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['REQUEST_METHOD']);

        $db = self::db();
        foreach ($this->formIds as $fid) {
            $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
        }
        foreach ($this->folderIds as $fldId) {
            $db->execute('DELETE FROM form_folders WHERE id = :id', ['id' => $fldId]);
        }
        $db->execute("DELETE FROM users WHERE email LIKE 'dashlive-%@test.local'");
        $db->execute("DELETE FROM cache WHERE cache_key LIKE 'dash:stats:%'");
        $this->formIds = [];
        $this->folderIds = [];
        $this->ownerId = null;
    }

    /** @return array{status:int,body:array<string,mixed>,raw:string} */
    private function callDashboardJson(array $query): array
    {
        $_GET = $query;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        Response::setRecordHalt(true);
        ob_start();
        try {
            (new DashboardController())->index();
        } finally {
            $raw = (string) ob_get_clean();
            $halt = Response::lastHalt() ?? [];
            Response::setRecordHalt(false);
            unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);
        }

        $decoded = json_decode($raw, true);
        return [
            'status' => (int) ($halt['status'] ?? $halt['code'] ?? 200),
            'body'   => is_array($decoded) ? $decoded : [],
            'raw'    => $raw,
        ];
    }

    public function testDashboardAjaxFiltraPorTextoEstadoCarpetaYPapeleraSinDevolverBuscador(): void
    {
        $owner = (int) $this->ownerId;
        $folderId = FormFolder::create($owner, 'Carpeta Alfa', 'blue');
        assertNotNull($folderId);
        $this->folderIds[] = (int) $folderId;

        $fPub = Form::create($owner, 'Encuesta Norte Publicada', 'Descripción norte');
        $fDraft = Form::create($owner, 'Encuesta Sur Borrador', 'Descripción sur');
        $fTrash = Form::create($owner, 'Encuesta Vieja Papelera', 'Para borrar');
        $this->formIds = [$fPub, $fDraft, $fTrash];

        self::db()->execute("UPDATE forms SET status = 'published', folder_id = :fld WHERE id = :id", [
            'fld' => (int) $folderId,
            'id'  => $fPub,
        ]);
        Form::softDelete($fTrash, $owner);

        Auth::assumeLoggedIn($owner);

        // 1. Búsqueda por texto `q=Norte`
        $resQ = $this->callDashboardJson(['q' => 'Norte']);
        assertSame(200, $resQ['status']);
        assertTrue((bool) ($resQ['body']['ok'] ?? false));
        assertSame(1, (int) ($resQ['body']['total'] ?? -1));
        $htmlQ = (string) ($resQ['body']['html'] ?? '');
        assertTrue(str_contains($htmlQ, 'Encuesta Norte Publicada'), 'debe incluir la tarjeta coincidente');
        assertFalse(str_contains($htmlQ, 'Encuesta Sur Borrador'), 'no debe incluir tarjetas no coincidentes');
        assertFalse(str_contains($htmlQ, 'id="dashSearch"'), 'el fragmento AJAX nunca debe reemplazar el input del buscador');
        assertFalse(str_contains($htmlQ, 'id="newFormModal"'), 'el fragmento AJAX no incluye modales ni chrome');

        // 2. Filtro por estado `estado=draft`
        $resDraft = $this->callDashboardJson(['estado' => 'draft']);
        assertSame(200, $resDraft['status']);
        assertSame(1, (int) ($resDraft['body']['total'] ?? -1));
        assertTrue(str_contains((string) ($resDraft['body']['html'] ?? ''), 'Encuesta Sur Borrador'));
        assertFalse(str_contains((string) ($resDraft['body']['html'] ?? ''), 'Encuesta Norte Publicada'));

        // 3. Filtro por carpeta
        $resFolder = $this->callDashboardJson(['carpeta' => (string) $folderId]);
        assertSame(200, $resFolder['status']);
        assertSame(1, (int) ($resFolder['body']['total'] ?? -1));
        assertTrue(str_contains((string) ($resFolder['body']['html'] ?? ''), 'Encuesta Norte Publicada'));

        // 4. Pestaña Papelera (`estado=trash`)
        $resTrash = $this->callDashboardJson(['estado' => 'trash']);
        assertSame(200, $resTrash['status']);
        assertTrue((bool) ($resTrash['body']['in_trash'] ?? false));
        assertSame(1, (int) ($resTrash['body']['total'] ?? -1));
        assertTrue(str_contains((string) ($resTrash['body']['html'] ?? ''), 'Encuesta Vieja Papelera'));
        assertTrue(str_contains((string) ($resTrash['body']['empty_trash_html'] ?? ''), 'btnEmptyTrashForm'));
        assertTrue(str_contains((string) ($resTrash['body']['banners_html'] ?? ''), 'gf-trash-banner'));

        // 5. Búsqueda sin resultados devuelve #dashNoResults con enlace de reinicio
        $resEmpty = $this->callDashboardJson(['q' => 'zzzz-inexistente-999']);
        assertSame(200, $resEmpty['status']);
        assertSame(0, (int) ($resEmpty['body']['total'] ?? -1));
        assertTrue(str_contains((string) ($resEmpty['body']['html'] ?? ''), 'id="dashNoResults"'));
        assertTrue(str_contains((string) ($resEmpty['body']['html'] ?? ''), 'data-vf-dash-reset'));
    }

    public function testDashboardPeticionNormalSigueDevolviendoHtmlCompleto(): void
    {
        $owner = (int) $this->ownerId;
        $f = Form::create($owner, 'Formulario Html Normal', 'Desc');
        $this->formIds[] = $f;

        Auth::assumeLoggedIn($owner);
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['HTTP_ACCEPT']);

        ob_start();
        try {
            (new DashboardController())->index();
        } finally {
            $html = (string) ob_get_clean();
        }

        assertTrue(str_contains($html, 'id="dashSearch"'), 'petición normal devuelve el buscador completo');
        assertTrue(str_contains($html, 'id="dashResults"'), 'petición normal incluye el contenedor #dashResults');
        assertTrue(str_contains($html, 'Formulario Html Normal'), 'petición normal pinta las tarjetas');
    }

    public function testContratosDePortalMenuYBuscadorEnVivo(): void
    {
        $root = dirname(__DIR__, 2);
        $card = (string) file_get_contents($root . '/views/dashboard/_form_card.php');
        $themeJs = (string) file_get_contents($root . '/public/assets/js/theme-gf.js');
        $themeCss = (string) file_get_contents($root . '/public/assets/css/theme-gf.css');
        $dashJs = (string) file_get_contents($root . '/public/assets/js/dashboard.js');

        assertTrue(str_contains($card, 'data-bs-display="static"'), 'el trigger ⋮ desactiva Popper para evitar conflicto con el portal');
        assertTrue(str_contains($card, 'data-vf-form-id='), 'el formulario de papelera conserva el id del formulario al portarse a body');
        assertTrue(str_contains($themeJs, 'vf-dd-portal') && str_contains($themeJs, 'document.body.appendChild(menu)'), 'theme-gf.js portalea el menú a document.body');
        assertTrue(str_contains($themeCss, '.dropdown-menu.vf-dd-portal'), 'theme-gf.css define posicionamiento fixed y z-index del portal');
        assertTrue(str_contains($themeCss, 'min-width: 260px'), 'el buscador tiene ancho mínimo cómodo para no cortar el placeholder');
        assertTrue(str_contains($dashJs, 'AbortController') && str_contains($dashJs, 'replaceState'), 'dashboard.js cancela peticiones previas y sincroniza la URL sin recargar');
    }
}
