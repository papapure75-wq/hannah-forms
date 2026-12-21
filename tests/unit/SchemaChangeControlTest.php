<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\BuilderController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Field;
use App\Models\Form;
use App\Models\FormChangeLog;
use App\Models\Submission;
use App\Models\User;
use App\Services\SchemaDiffService;

/**
 * Cobertura del control de cambios de estructura en formularios publicados o
 * con respuestas:
 *  - SchemaDiffService: cambios seguros vs. destructivos (borrar pregunta,
 *    cambiar tipo, quitar opciones en radio/checkbox/select/ranking/matrix).
 *  - BuilderController::saveStructure(): bloqueo 409 Conflict cuando hay
 *    respuestas y cambios destructivos sin confirmar; guardado exitoso con
 *    confirmación, incremento de `schema_version` y trazabilidad en
 *    `form_change_log`.
 */
class SchemaChangeControlTest
{
    private ?int $userId = null;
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
        $this->userId = User::create('Schema User', "schemactrl-{$rand}@test.local", 'clave-larga-123', 2);
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Request::setRequestBodyForTests(null);
        Auth::forgetCache();
        unset(
            $_POST,
            $_GET,
            $_SERVER['REQUEST_METHOD'],
            $_SERVER['CONTENT_TYPE'],
            $_SERVER['HTTP_X_CSRF_TOKEN']
        );

        $db = self::db();
        foreach ($this->formIds as $fid) {
            $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
        }
        $db->execute("DELETE FROM users WHERE email LIKE 'schemactrl-%@test.local'");
        $this->formIds = [];
        $this->userId = null;
    }

    private function callSaveStructure(int $formId, array $payload): array
    {
        Auth::assumeLoggedIn((int) $this->userId);
        $token = Csrf::token();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
        Request::setRequestBodyForTests((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        Response::setRecordHalt(true);
        ob_start();
        try {
            (new BuilderController())->saveStructure($formId);
        } finally {
            $out = (string) ob_get_clean();
            $halt = Response::lastHalt() ?? [];
            Response::setRecordHalt(false);
            Request::setRequestBodyForTests(null);
        }

        $decoded = json_decode($out, true);
        return [
            'halt' => $halt,
            'code' => (int) ($halt['status'] ?? $halt['code'] ?? 200),
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }

    public function testSchemaDiffDetectaCambiosSegurosVsDestructivos(): void
    {
        $existing = [
            ['id' => 10, 'type' => 'text', 'label' => 'Nombre', 'options' => '[]', 'is_required' => 1],
            ['id' => 11, 'type' => 'radio', 'label' => 'Plan', 'options' => '["Básico","Pro","Empresa"]', 'is_required' => 1],
            ['id' => 12, 'type' => 'matrix', 'label' => 'Evaluación', 'options' => '{"rows":["Calidad","Precio"],"cols":["Malo","Bueno"]}', 'is_required' => 0],
        ];

        // 1. Cambios seguros: renombrar etiqueta, agregar opción nueva y agregar pregunta nueva
        $safePayload = [
            ['id' => 10, '_uid' => 'field-1', 'type' => 'text', 'label' => 'Nombre completo', 'options' => [], 'is_required' => true],
            ['id' => 11, '_uid' => 'field-2', 'type' => 'radio', 'label' => 'Plan', 'options' => ['Básico', 'Pro', 'Empresa', 'VIP'], 'is_required' => true],
            ['id' => 12, '_uid' => 'field-3', 'type' => 'matrix', 'label' => 'Evaluación', 'options' => ['rows' => ['Calidad', 'Precio'], 'cols' => ['Malo', 'Bueno', 'Excelente']], 'is_required' => false],
            ['id' => null, '_uid' => 'field-4', 'type' => 'email', 'label' => 'Correo', 'options' => [], 'is_required' => false],
        ];
        $safe = SchemaDiffService::analyze($existing, $safePayload);
        assertFalse($safe['has_breaking'], 'Renombrar, agregar opciones y añadir pregunta son cambios seguros');
        assertTrue($safe['has_changes']);
        assertSame(1, $safe['counts']['added']);
        assertSame(0, $safe['counts']['deleted']);

        // 2. Cambios destructivos: eliminar pregunta 10, cambiar tipo de 11 a text, eliminar fila en matrix 12
        $breakingPayload = [
            ['id' => 11, '_uid' => 'field-2', 'type' => 'text', 'label' => 'Plan', 'options' => [], 'is_required' => true],
            ['id' => 12, '_uid' => 'field-3', 'type' => 'matrix', 'label' => 'Evaluación', 'options' => ['rows' => ['Calidad'], 'cols' => ['Malo', 'Bueno']], 'is_required' => false],
        ];
        $diff = SchemaDiffService::analyze($existing, $breakingPayload);
        assertTrue($diff['has_breaking'], 'Debe detectar los 3 cambios destructivos');
        assertSame(3, count($diff['breaking']));

        $kinds = array_column($diff['breaking'], 'kind');
        assertTrue(in_array('field_deleted', $kinds, true));
        assertTrue(in_array('type_changed', $kinds, true));
        assertTrue(in_array('options_removed', $kinds, true));
    }

    public function testBloqueo409SinConfirmacionYGuardadoConConfirmacionEHistorial(): void
    {
        $formId = Form::create((int) $this->userId, 'Encuesta Activa', 'Con respuestas');
        $this->formIds[] = $formId;
        Form::update($formId, 'Encuesta Activa', 'Con respuestas', 'published');

        $f1 = Field::create($formId, 'text', 'Nombre', position: 1);
        $f2 = Field::create($formId, 'radio', 'Satisfacción', options: ['Alta', 'Media', 'Baja'], position: 2);

        // Registrar 1 respuesta para activar el bloqueo de integridad
        Submission::create($formId, '127.0.0.1', 'TestAgent');

        // 1. Cambio seguro (añadir pregunta nueva + editar etiqueta) → 200 sin confirmación, v1 → v2, log registrado
        $resSafe = $this->callSaveStructure($formId, [
            'title'       => 'Encuesta Activa',
            'description' => 'Con respuestas',
            'status'      => 'published',
            'fields'      => [
                ['id' => $f1, '_uid' => 'field-1', 'type' => 'text', 'label' => 'Nombre completo', 'options' => []],
                ['id' => $f2, '_uid' => 'field-2', 'type' => 'radio', 'label' => 'Satisfacción', 'options' => ['Alta', 'Media', 'Baja']],
                ['id' => null, '_uid' => 'field-3', 'type' => 'email', 'label' => 'Correo', 'options' => []],
            ],
        ]);
        assertSame(200, $resSafe['code'], 'Un cambio seguro no debe bloquearse');
        assertTrue((bool) ($resSafe['body']['ok'] ?? false));
        assertSame(2, (int) ($resSafe['body']['schema_version'] ?? 0), 'Debe incrementar schema_version a 2');

        $afterSafe = Form::find($formId);
        assertSame(2, (int) ($afterSafe['schema_version'] ?? 0));
        $logAfterSafe = FormChangeLog::recentForForm($formId);
        assertSame(1, count($logAfterSafe));
        assertSame(2, (int) $logAfterSafe[0]['schema_version']);
        assertSame(1, (int) $logAfterSafe[0]['had_responses']);

        // 2. Cambio destructivo (eliminar pregunta f1 y quitar opción "Baja" de f2) SIN confirmar → 409 Conflict
        $destructiveFields = [
            ['id' => $f2, '_uid' => 'field-2', 'type' => 'radio', 'label' => 'Satisfacción', 'options' => ['Alta', 'Media']],
        ];
        $resBlocked = $this->callSaveStructure($formId, [
            'title'       => 'Encuesta Activa',
            'description' => 'Con respuestas',
            'status'      => 'published',
            'fields'      => $destructiveFields,
        ]);
        assertSame(409, $resBlocked['code'], 'Debe responder 409 Conflict sin confirmación explícita');
        assertSame('breaking_changes', (string) ($resBlocked['body']['code'] ?? ''));
        assertTrue(count($resBlocked['body']['breaking_changes'] ?? []) >= 2);

        // Verificar que la BD no se alteró tras el 409
        $afterBlock = Form::find($formId);
        assertSame(2, (int) ($afterBlock['schema_version'] ?? 0), 'schema_version no debe cambiar tras 409');
        assertSame(3, count($afterBlock['fields']), 'Los campos no deben borrarse tras 409');

        // 3. Mismo cambio destructivo CON confirm_breaking_changes = 1 → 200, v2 → v3, log registrado
        $resConfirmed = $this->callSaveStructure($formId, [
            'title'                    => 'Encuesta Activa',
            'description'              => 'Con respuestas',
            'status'                   => 'published',
            'confirm_breaking_changes' => 1,
            'fields'                   => $destructiveFields,
        ]);
        assertSame(200, $resConfirmed['code'], 'Con confirmación explícita debe guardar');
        assertTrue((bool) ($resConfirmed['body']['ok'] ?? false));
        assertSame(3, (int) ($resConfirmed['body']['schema_version'] ?? 0));

        $afterConfirm = Form::find($formId);
        assertSame(3, (int) ($afterConfirm['schema_version'] ?? 0));
        assertSame(1, count($afterConfirm['fields']), 'Deben quedar solo los campos confirmados');

        $logFinal = FormChangeLog::recentForForm($formId);
        assertSame(2, count($logFinal));
        assertSame(3, (int) $logFinal[0]['schema_version']);
        assertTrue(str_contains((string) $logFinal[0]['summary'], 'cambios destructivos confirmados'));
    }
}
