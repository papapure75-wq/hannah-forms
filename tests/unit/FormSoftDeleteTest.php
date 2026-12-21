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
use App\Models\Submission;
use App\Services\Uploader;

/**
 * Pruebas de papelera de reciclaje (soft delete) de formularios:
 * mover a papelera, aislamiento de listados/contadores/acceso público/revisión,
 * restauración normal, restauración con colisión de slug, purga definitiva con
 * limpieza de adjuntos físicos y control de permisos por usuario.
 */
class FormSoftDeleteTest
{
    private static int $ownerId = 0;
    private static int $otherId = 0;
    private static array $formIds = [];
    private static array $tempFiles = [];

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

        if (self::$ownerId === 0) {
            $db = self::db();
            $db->execute(
                'INSERT INTO users (name, email, password_hash, role_id, is_active) VALUES (:n, :e, :p, 2, 1)',
                ['n' => 'Dueño Trash', 'e' => 'trash-owner@test.local', 'p' => 'x']
            );
            self::$ownerId = (int) $db->lastInsertId();

            $db->execute(
                'INSERT INTO users (name, email, password_hash, role_id, is_active) VALUES (:n, :e, :p, 2, 1)',
                ['n' => 'Otro Trash', 'e' => 'trash-other@test.local', 'p' => 'x']
            );
            self::$otherId = (int) $db->lastInsertId();
        }
    }

    public function tearDown(): void
    {
        Session::destroy();
        Response::setRecordHalt(false);
        Auth::forgetCache();
        unset($_POST, $_GET, $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_CSRF_TOKEN']);

        $db = self::db();
        foreach (self::$formIds as $fid) {
            try {
                $db->execute('DELETE FROM forms WHERE id = :id', ['id' => $fid]);
            } catch (\Throwable $e) {
            }
        }
        self::$formIds = [];

        foreach (self::$tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        self::$tempFiles = [];

        $db->execute("DELETE FROM users WHERE email IN ('trash-owner@test.local', 'trash-other@test.local')");
        self::$ownerId = 0;
        self::$otherId = 0;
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

    private function createTestForm(int $userId, string $title, string $slug, string $status = 'published'): int
    {
        $id = Form::create($userId, $title, 'Descripción de prueba');
        self::$formIds[] = $id;
        Form::update($id, $title, 'Descripción de prueba', $status, $slug);
        return $id;
    }

    public function testSoftDeleteOcultaDeListadosContadoresPublicoYRevisionYPreservaRespuestas(): void
    {
        $slug = 'encuesta-trash-' . bin2hex(random_bytes(4));
        $formId = $this->createTestForm(self::$ownerId, 'Encuesta Papelera', $slug, 'in_review');

        $fieldId = Field::create($formId, 'text', 'Nombre', position: 1);
        $subId = Submission::create($formId, '127.0.0.1', 'TestAgent');
        self::db()->execute(
            'INSERT INTO answers (submission_id, field_id, value) VALUES (:sid, :fid, :val)',
            ['sid' => $subId, 'fid' => $fieldId, 'val' => 'Ana']
        );

        // Antes de mover a papelera: visible en todo
        assertNotNull(Form::find($formId));
        assertNotNull(Form::findBySlug($slug));
        $countsBefore = Form::counts(self::$ownerId, false);
        assertSame(1, $countsBefore['total']);
        assertSame(1, $countsBefore['submissions']);
        assertSame(0, $countsBefore['trashed']);

        $pendingBefore = array_filter(Form::pendingReviews(), static fn (array $r): bool => (int) $r['id'] === $formId);
        assertSame(1, count($pendingBefore));

        // Mover a papelera
        assertTrue(Form::softDelete($formId, self::$ownerId));

        // Aislamiento total en consultas activas
        assertNull(Form::find($formId), 'Form::find debe excluir formularios en papelera');
        assertNull(Form::findBySlug($slug), 'Form::findBySlug (/e/{slug}) debe devolver null para formularios en papelera');

        $activePage = Form::page(self::$ownerId, false);
        assertSame(0, $activePage['total'], 'Form::page debe excluir formularios en papelera');

        $countsAfter = Form::counts(self::$ownerId, false);
        assertSame(0, $countsAfter['total'], 'counts.total debe excluir papelera');
        assertSame(0, $countsAfter['submissions'], 'counts.submissions debe excluir respuestas de formularios en papelera');
        assertSame(1, $countsAfter['trashed'], 'counts.trashed debe contar el formulario en papelera');

        $pendingAfter = array_filter(Form::pendingReviews(), static fn (array $r): bool => (int) $r['id'] === $formId);
        assertSame(0, count($pendingAfter), 'pendingReviews debe excluir formularios en papelera');

        // Aparece en trashedPage con sus respuestas preservadas
        $trashPage = Form::trashedPage(self::$ownerId, false);
        assertSame(1, $trashPage['total']);
        assertSame($formId, (int) $trashPage['items'][0]['id']);
        assertSame(1, (int) $trashPage['items'][0]['submissions_count']);
        assertSame($slug, $trashPage['items'][0]['original_slug']);
        assertSame(1, Form::submissionCount($formId), 'Las respuestas deben permanecer intactas en BD');
    }

    public function testRestaurarNormalRecuperaSlugOriginalYRespuestas(): void
    {
        $slug = 'restaurar-ok-' . bin2hex(random_bytes(4));
        $formId = $this->createTestForm(self::$ownerId, 'Formulario Restaurable', $slug, 'published');
        Submission::create($formId, '127.0.0.1', 'TestAgent');

        assertTrue(Form::softDelete($formId, self::$ownerId));
        assertNull(Form::findBySlug($slug));

        $res = Form::restore($formId);
        assertNotNull($res);
        assertFalse($res['slug_changed'], 'Sin colisión, debe conservar el slug original');
        assertSame($slug, $res['slug']);

        $restored = Form::find($formId);
        assertNotNull($restored);
        assertNull($restored['deleted_at']);
        assertNull($restored['deleted_by']);
        assertSame($slug, $restored['slug']);
        assertNotNull(Form::findBySlug($slug));
        assertSame(1, Form::submissionCount($formId));
    }

    public function testRestaurarConColisionDeSlugGeneraSlugUnico(): void
    {
        $slug = 'slug-ocupado-' . bin2hex(random_bytes(4));
        $formA = $this->createTestForm(self::$ownerId, 'Formulario A', $slug, 'published');

        // A va a la papelera, liberando el slug
        assertTrue(Form::softDelete($formA, self::$ownerId));

        // B toma exactamente el mismo slug mientras A está en la papelera
        $formB = $this->createTestForm(self::$ownerId, 'Formulario B', $slug, 'published');
        assertNotNull(Form::findBySlug($slug));
        assertSame($formB, (int) Form::findBySlug($slug)['id']);

        // Al restaurar A, detecta la colisión y asigna `<slug>-restaurado`
        $res = Form::restore($formA);
        assertNotNull($res);
        assertTrue($res['slug_changed'], 'Debe indicar que el slug cambió por colisión');
        assertSame($slug, $res['original_slug']);
        assertSame($slug . '-restaurado', $res['slug']);

        $a = Form::find($formA);
        assertNotNull($a);
        assertSame($slug . '-restaurado', $a['slug']);
        assertSame($formB, (int) Form::findBySlug($slug)['id'], 'El formulario B conserva su slug');
    }

    public function testPurgaDefinitivaBorraFormularioYAdjuntosFisicosYRespetaPermisos(): void
    {
        $slug = 'purga-adjunto-' . bin2hex(random_bytes(4));
        $formId = $this->createTestForm(self::$ownerId, 'Formulario con Adjunto', $slug, 'draft');
        $fieldId = Field::create($formId, 'file', 'Archivo', position: 1);
        $subId = Submission::create($formId, '127.0.0.1', 'TestAgent');

        // Crear un archivo físico en storage/uploads/YYYY/MM/
        $relDir = date('Y/m');
        $absDir = Uploader::baseDir() . '/' . $relDir;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0775, true);
        }
        $fileName = bin2hex(random_bytes(16)) . '.txt';
        $relPath = $relDir . '/' . $fileName;
        $absPath = $absDir . '/' . $fileName;
        file_put_contents($absPath, 'contenido-adjunto-trash');
        self::$tempFiles[] = $absPath;

        $meta = json_encode([
            'name'   => 'prueba.txt',
            'stored' => $relPath,
            'size'   => 23,
            'mime'   => 'text/plain',
            'thumb'  => null,
        ]);
        self::db()->execute(
            'INSERT INTO answers (submission_id, field_id, value) VALUES (:sid, :fid, :val)',
            ['sid' => $subId, 'fid' => $fieldId, 'val' => $meta]
        );

        assertTrue(Form::softDelete($formId, self::$ownerId));
        assertTrue(is_file($absPath), 'El archivo físico debe conservarse mientras el formulario está en papelera');

        // Otro usuario NO puede restaurar ni purgar un formulario ajeno (403)
        Auth::assumeLoggedIn(self::$otherId);
        $token = Csrf::token();
        $_POST = ['_token' => $token];
        $ctrl = new FormController();

        $haltRestore = $this->conHalt(static function () use ($ctrl, $formId): void {
            $ctrl->restore($formId);
        });
        assertSame(403, (int) ($haltRestore['code'] ?? 0), 'Otro usuario no puede restaurar un formulario ajeno');
        assertNotNull(Form::findTrashed($formId), 'El formulario debe seguir en papelera tras intento ajeno de restore');

        $haltPurge = $this->conHalt(static function () use ($ctrl, $formId): void {
            $ctrl->purge($formId);
        });
        assertSame(403, (int) ($haltPurge['code'] ?? 0), 'Otro usuario no puede purgar un formulario ajeno');
        assertNotNull(Form::findTrashed($formId), 'El formulario debe seguir en papelera tras intento ajeno de purge');
        assertTrue(is_file($absPath), 'El archivo físico debe seguir existiendo tras 403');

        // `trashedIdsForUser` solo devuelve los propios
        assertSame([], Form::trashedIdsForUser(self::$otherId));
        assertSame([$formId], Form::trashedIdsForUser(self::$ownerId));

        // El dueño sí puede purgar definitivamente (borra BD + archivo físico)
        Auth::assumeLoggedIn(self::$ownerId);
        $_POST = ['_token' => Csrf::token()];
        $haltPurgeOk = $this->conHalt(static function () use ($ctrl, $formId): void {
            $ctrl->purge($formId);
        });
        assertSame('redirect', (string) ($haltPurgeOk['type'] ?? ''));

        assertNull(Form::findTrashed($formId), 'Tras purgar no debe quedar en papelera');
        assertNull(Form::find($formId), 'Tras purgar no debe quedar activo');
        assertFalse(is_file($absPath), 'La purga definitiva debe eliminar el archivo físico en storage/');
    }
}
