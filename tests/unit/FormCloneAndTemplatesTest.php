<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\FormController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Models\Field;
use App\Models\Form;
use App\Models\FormTemplate;
use App\Models\User;
use App\Services\FormCloneService;
use App\Services\FormSettings;
use App\Services\TemplateService;

/**
 * Cobertura integral de:
 *  - FormCloneService: clonado completo, remapeo de lógica condicional en
 *    preguntas, secciones y saltos de página, propietario nuevo, estado draft,
 *    y ausencia de respuestas/participantes/allowlist.
 *  - FormTemplate + TemplateService + FormController: guardar como plantilla
 *    (personal vs global), aislamiento por usuario, creación desde plantilla
 *    propia con lógica remapeada y eliminación con control de permisos RBAC.
 */
class FormCloneAndTemplatesTest
{
    private ?int $user1Id = null;
    private ?int $user2Id = null;
    private ?int $adminId = null;
    private string $csrfToken = '';

    /** @var list<int> */
    private array $formIds = [];
    /** @var list<int> */
    private array $templateIds = [];

    public function setUp(): void
    {
        try {
            Database::getInstance(Config::db())->fetch('SELECT 1 AS ok');
        } catch (\Throwable $e) {
            throw new \RuntimeException('SKIP: base de datos no disponible');
        }

        $rand = bin2hex(random_bytes(3));
        $this->user1Id = User::create('Clone User 1', "clonetpl-u1-{$rand}@test.local", 'clave-larga-123', 2);
        $this->user2Id = User::create('Clone User 2', "clonetpl-u2-{$rand}@test.local", 'clave-larga-123', 2);
        $this->adminId = User::create('Clone Admin', "clonetpl-adm-{$rand}@test.local", 'clave-larga-123', 1);
        $this->csrfToken = Csrf::token();
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        unset($_POST, $_GET, $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_CSRF_TOKEN']);

        $db = Database::getInstance(Config::db());
        foreach ($this->templateIds as $tid) {
            $db->execute('DELETE FROM form_templates WHERE id = :id', ['id' => $tid]);
        }
        foreach ($this->formIds as $fid) {
            $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
        }
        $db->execute("DELETE FROM users WHERE email LIKE 'clonetpl-%@test.local'");
        $this->formIds = [];
        $this->templateIds = [];
    }

    private function conHalt(callable $fn): array
    {
        Response::setRecordHalt(true);
        try {
            $fn();
        } finally {
            $halt = Response::lastHalt() ?? [];
            Response::setRecordHalt(false);
        }
        return $halt;
    }

    public function testClonarRemapeaLogicaCondicionalEnPreguntasSeccionesYPaginas(): void
    {
        $db = Database::getInstance(Config::db());
        $origId = Form::create((int) $this->user1Id, 'Encuesta Compleja', 'Con lógica y páginas');
        $this->formIds[] = $origId;
        Form::update($origId, 'Encuesta Compleja', 'Con lógica y páginas', 'published');

        $sourceId = Field::create($origId, 'radio', '¿Asististe?', '', '', true, [['value' => 'Sí'], ['value' => 'No']], [], 1);
        $secId = Field::create($origId, 'section', 'Detalles asistencia', '', '', false, [], [], 2);
        $childId = Field::create($origId, 'text', 'Comentario', 'Escribe...', '', false, [], [], 1, $secId, null, true);
        $pageId = Field::create($origId, 'page', 'Paso 2', '', '', false, [], [], 3);
        $db->execute('UPDATE fields SET show_header = 0 WHERE id = :id', ['id' => $pageId]);

        $logicRule = ['operator' => 'all', 'rules' => [['field_id' => $sourceId, 'op' => 'eq', 'value' => 'Sí']]];
        Field::setLogic($secId, $logicRule);
        Field::setLogic($childId, $logicRule);
        Field::setLogic($pageId, $logicRule);

        $copyId = FormCloneService::clone($origId, (int) $this->user2Id, 'Copia de ');
        $this->formIds[] = $copyId;

        $copy = Form::find($copyId);
        assertNotNull($copy);
        assertSame('Copia de Encuesta Compleja', $copy['title']);
        assertSame('draft', $copy['status']);
        assertSame((int) $this->user2Id, (int) $copy['user_id']);

        $byType = [];
        foreach ($copy['fields'] as $f) {
            $byType[$f['type']] = $f;
        }
        $newSourceId = (int) $byType['radio']['id'];
        assertTrue($newSourceId !== $sourceId, 'el campo fuente clonado tiene nuevo id');

        // Todas las reglas condicionales apuntan al nuevo ID clonado y nunca al original.
        assertSame($newSourceId, (int) $byType['section']['logic']['rules'][0]['field_id']);
        assertSame($newSourceId, (int) $byType['text']['logic']['rules'][0]['field_id']);
        assertSame($newSourceId, (int) $byType['page']['logic']['rules'][0]['field_id']);
        assertSame((int) $byType['section']['id'], (int) $byType['text']['parent_id']);
        assertSame(1, (int) ($byType['text']['is_pii'] ?? 0));
        assertSame(0, (int) ($byType['page']['show_header'] ?? 1));
    }

    public function testClonarNoCopiaRespuestasNiParticipantesNiAllowlist(): void
    {
        $db = Database::getInstance(Config::db());
        $origId = Form::create((int) $this->user1Id, 'Censo Privado', 'Con padrón');
        $this->formIds[] = $origId;
        $qId = Field::create($origId, 'text', 'Nombre', '', '', true, [], [], 1);

        // Respuesta en el origen
        $db->execute(
            'INSERT INTO submissions (form_id, ip_address) VALUES (:fid, :ip)',
            ['fid' => $origId, 'ip' => '127.0.0.1']
        );
        $subId = (int) $db->lastInsertId();
        $db->execute(
            'INSERT INTO answers (submission_id, field_id, value) VALUES (:sid, :fid, :val)',
            ['sid' => $subId, 'fid' => $qId, 'val' => 'Respuesta confidencial']
        );
        // Allowlist y participante en el origen
        $db->execute(
            'INSERT INTO form_access_emails (form_id, email) VALUES (:fid, :email)',
            ['fid' => $origId, 'email' => 'privado@test.local']
        );
        $db->execute(
            'INSERT INTO form_participants (form_id, cedula, nombre, correo, telefono, identifier_value, code) VALUES (:fid, :ced, :nom, :cor, :tel, :ident, :code)',
            ['fid' => $origId, 'ced' => 'V-99999999', 'nom' => 'Persona', 'cor' => 'p@test.local', 'tel' => '', 'ident' => 'V-99999999', 'code' => 'ABCD1234EFGH5678']
        );

        $copyId = FormCloneService::clone($origId, (int) $this->user1Id, 'Copia de ');
        $this->formIds[] = $copyId;

        $subs = (int) ($db->fetch('SELECT COUNT(*) AS c FROM submissions WHERE form_id = :fid', ['fid' => $copyId])['c'] ?? 0);
        $emails = (int) ($db->fetch('SELECT COUNT(*) AS c FROM form_access_emails WHERE form_id = :fid', ['fid' => $copyId])['c'] ?? 0);
        $parts = (int) ($db->fetch('SELECT COUNT(*) AS c FROM form_participants WHERE form_id = :fid', ['fid' => $copyId])['c'] ?? 0);

        assertSame(0, $subs, 'no copia respuestas');
        assertSame(0, $emails, 'no copia allowlist');
        assertSame(0, $parts, 'no copia padrón de participantes');
    }

    public function testGuardarUsarYEliminarPlantillaPropiaYAislamientoPorUsuario(): void
    {
        $origId = Form::create((int) $this->user1Id, 'Checklist Seguridad', 'Revisión diaria');
        $this->formIds[] = $origId;
        $q1 = Field::create($origId, 'radio', '¿Todo OK?', '', '', true, [['value' => 'Sí'], ['value' => 'No']], [], 1);
        $q2 = Field::create($origId, 'textarea', 'Incidencia', '', '', false, [], [], 2);
        Field::setLogic($q2, ['operator' => 'all', 'rules' => [['field_id' => $q1, 'op' => 'eq', 'value' => 'No']]]);

        $settings = FormSettings::defaults();
        $settings['quiz']['enabled'] = true;
        $settings['notify']['enabled'] = true;
        $settings['notify']['emails'] = ['secreto@empresa.com'];
        $settings['webhook']['secret'] = 'super-secreto';
        $settings['access']['mode'] = 'roster';
        Form::saveSettings($origId, $settings);

        // Usuario normal intenta guardar como global → el servidor fuerza `personal`.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $this->csrfToken;
        $_POST = [
            '_token'      => $this->csrfToken,
            'name'        => 'Mi Checklist Personal',
            'description' => 'Solo mía',
            'scope'       => 'global',
            'return_to'   => '/dashboard',
        ];
        Auth::assumeLoggedIn((int) $this->user1Id);
        $halt = $this->conHalt(static function () use ($origId): void {
            (new FormController())->saveAsTemplate($origId);
        });
        assertSame('redirect', (string) ($halt['type'] ?? ''));

        $listU1 = FormTemplate::listForUser((int) $this->user1Id, false);
        assertTrue(count($listU1) >= 1, 'u1 ve su plantilla');
        $own = null;
        foreach ($listU1 as $item) {
            if ($item['name'] === 'Mi Checklist Personal') {
                $own = $item;
                break;
            }
        }
        assertNotNull($own, 'se guardó la plantilla personal');
        $this->templateIds[] = (int) $own['id'];
        assertSame('personal', $own['scope'], 'un usuario sin admin.access no puede crear plantillas globales');
        assertSame(2, $own['questions']);

        // Aislamiento: u2 NO ve ni puede cargar la plantilla personal de u1.
        assertNull(FormTemplate::findVisibleFor((int) $own['id'], (int) $this->user2Id));
        assertNull(TemplateService::loadForUser('user:' . $own['id'], (int) $this->user2Id));

        // u2 recibe 403 al intentar eliminar la plantilla de u1.
        Auth::assumeLoggedIn((int) $this->user2Id);
        $_POST = ['_token' => $this->csrfToken];
        $haltDelDenied = $this->conHalt(static function () use ($own): void {
            (new FormController())->deleteTemplate((int) $own['id']);
        });
        assertSame(403, (int) ($haltDelDenied['code'] ?? 0));

        // u1 crea un nuevo formulario desde su plantilla propia y se sanitizan settings + lógica.
        $loaded = TemplateService::loadForUser('user:' . $own['id'], (int) $this->user1Id);
        assertNotNull($loaded);
        assertSame(true, (bool) ($loaded['settings']['quiz']['enabled'] ?? false));
        assertSame([], (array) ($loaded['settings']['notify']['emails'] ?? []));
        assertSame('', (string) ($loaded['settings']['webhook']['secret'] ?? ''));
        assertSame('public', (string) ($loaded['settings']['access']['mode'] ?? ''));

        $fromTplId = Form::create((int) $this->user1Id, $loaded['name'], $loaded['description']);
        $this->formIds[] = $fromTplId;
        Form::saveSettings($fromTplId, $loaded['settings']);
        $norm = TemplateService::normalizeStructure($loaded['fields']);
        assertNull($norm['error']);
        assertNull(TemplateService::apply($fromTplId, $norm['items']));

        $created = Form::find($fromTplId);
        assertNotNull($created);
        assertSame(2, count($created['fields']));
        $newQ1 = (int) $created['fields'][0]['id'];
        $newQ2 = $created['fields'][1];
        assertSame($newQ1, (int) $newQ2['logic']['rules'][0]['field_id'], 'la lógica condicional de la plantilla se remapea al crear');

        // Admin crea una plantilla global → u2 SÍ puede verla y cargarla.
        Auth::assumeLoggedIn((int) $this->adminId);
        $_POST = [
            '_token'      => $this->csrfToken,
            'name'        => 'Plantilla Global Corporativa',
            'description' => 'Para todos',
            'scope'       => 'global',
            'return_to'   => '/dashboard',
        ];
        $this->conHalt(static function () use ($origId): void {
            (new FormController())->saveAsTemplate($origId);
        });
        $listU2 = FormTemplate::listForUser((int) $this->user2Id, false);
        $globalTpl = null;
        foreach ($listU2 as $item) {
            if ($item['name'] === 'Plantilla Global Corporativa') {
                $globalTpl = $item;
                break;
            }
        }
        assertNotNull($globalTpl, 'u2 ve la plantilla global creada por admin');
        $this->templateIds[] = (int) $globalTpl['id'];
        assertSame('global', $globalTpl['scope']);
        assertFalse((bool) $globalTpl['can_delete'], 'u2 no puede eliminar una plantilla global de otro');

        // u1 sí puede eliminar su propia plantilla personal.
        Auth::assumeLoggedIn((int) $this->user1Id);
        $_POST = ['_token' => $this->csrfToken];
        $haltDelOk = $this->conHalt(static function () use ($own): void {
            (new FormController())->deleteTemplate((int) $own['id']);
        });
        assertSame('redirect', (string) ($haltDelOk['type'] ?? ''));
        assertNull(FormTemplate::find((int) $own['id']));
    }
}
