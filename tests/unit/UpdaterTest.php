<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Env;
use App\Core\Maintenance;
use App\Core\Version;
use App\Services\DatabaseBackup;
use App\Services\InstallGuard;
use App\Services\MigrationRunner;
use App\Services\Updater;

/**
 * Motor del actualizador: detección de versión, bloqueos, regularización de
 * locks legacy, backup fallido y exclusión mutua entre procesos.
 */
class UpdaterTest
{
    private string $raiz;
    private string $dir;
    private string $lock;
    private string $maint;
    private string $proceso;

    public function setUp(): void
    {
        $this->raiz = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/vf_updater_' . bin2hex(random_bytes(4));
        if (!mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('No se pudo crear el tmpdir de prueba');
        }

        $this->lock = $this->dir . '/installed.lock';
        $this->maint = $this->dir . '/maintenance.lock';
        $this->proceso = $this->dir . '/update.lock';
        InstallGuard::setLockPathForTesting($this->lock);
        Maintenance::setLockPathForTesting($this->maint);
        Updater::setLockPathForTesting($this->proceso);
        DatabaseBackup::setBinaryForTesting(null);
    }

    public function tearDown(): void
    {
        InstallGuard::setLockPathForTesting(null);
        Maintenance::setLockPathForTesting(null);
        Updater::setLockPathForTesting(null);
        DatabaseBackup::setBinaryForTesting(null);
        @unlink($this->lock);
        @unlink($this->maint);
        @unlink($this->proceso);
        @rmdir($this->dir);
    }

    public function testUnaInstalacionLegacySePuedeRegularizarSinMigraciones(): void
    {
        $this->escribirLockLegacy();

        $updater = $this->updater();
        $estado = $updater->estado();

        assertTrue($estado['instalado']);
        assertTrue($estado['legacy'], 'sin versiones es legacy');
        assertTrue($estado['regularizar']);
        assertTrue($estado['puede_actualizar']);
        assertSame([], $estado['bloqueos']);
        assertSame([], $estado['migraciones_pendientes']);

        $resultado = $updater->aplicar(false);

        assertTrue($resultado['ok']);
        $lock = json_decode((string) file_get_contents($this->lock), true);
        assertSame(Version::currentIn($this->raiz), $lock['app_version'] ?? null);
        assertSame(MigrationRunner::ultima($this->raiz . '/database/migrations'), $lock['schema_version'] ?? null);
        assertSame('a@test.local', $lock['admin_email'] ?? null, 'preserva el email del admin');
        assertFalse(Maintenance::estaActivo(), 'el mantenimiento se apaga al terminar');
    }

    public function testAlDiaNoOfreceActualizacion(): void
    {
        $this->escribirLock([
            'installed_at'   => gmdate('c'),
            'updated_at'     => gmdate('c'),
            'admin_email'    => 'a@test.local',
            'php_version'    => PHP_VERSION,
            'app_version'    => Version::currentIn($this->raiz),
            'schema_version' => MigrationRunner::ultima($this->raiz . '/database/migrations'),
        ]);

        $estado = $this->updater()->estado();

        assertFalse($estado['legacy']);
        assertSame([], $estado['bloqueos']);
        assertFalse($estado['puede_actualizar']);
    }

    public function testBloqueaSiElCodigoEsMasAntiguoQueLaBase(): void
    {
        $this->escribirLock([
            'installed_at'   => gmdate('c'),
            'admin_email'    => 'a@test.local',
            'app_version'    => '99.0.0',
            'schema_version' => MigrationRunner::ultima($this->raiz . '/database/migrations'),
        ]);

        $estado = $this->updater()->estado();

        assertFalse($estado['puede_actualizar']);
        assertTrue($this->contiene($estado['bloqueos'], 'más antiguo'), 'explica que el código es viejo');
    }

    public function testBloqueaUnEsquemaQueNoExisteEnEsteCodigo(): void
    {
        $this->escribirLock([
            'installed_at'   => gmdate('c'),
            'admin_email'    => 'a@test.local',
            'app_version'    => Version::currentIn($this->raiz),
            'schema_version' => '9999_no_existe.php',
        ]);

        $estado = $this->updater()->estado();

        assertFalse($estado['puede_actualizar']);
        assertTrue($this->contiene($estado['bloqueos'], 'no existe en este código'));
    }

    public function testUnBackupFallidoNoActualizaElLockNiDejaMantenimiento(): void
    {
        $this->escribirLockLegacy();
        DatabaseBackup::setBinaryForTesting('/bin/false');

        try {
            $this->updater()->aplicar(true);
            fail('se esperaba que el backup fallara');
        } catch (\RuntimeException $e) {
            assertTrue(str_contains($e->getMessage(), 'copia de seguridad'), 'el error es del backup');
        }

        $lock = json_decode((string) file_get_contents($this->lock), true);
        assertFalse(isset($lock['app_version']), 'el lock no se toca');
        assertFalse(Maintenance::estaActivo(), 'no se queda en mantenimiento');
    }

    public function testElLockDeProcesoSeEscribe0600(): void
    {
        $this->updater()->enCurso();

        $path = $this->proceso;
        assertTrue(is_file($path));
        if (PHP_OS_FAMILY !== 'Windows') {
            assertSame(0600, fileperms($path) & 0777);
        } else {
            assertTrue(is_readable($path));
        }
    }

    public function testEnCursoDetectaOtroProcesoConElLockTomado(): void
    {
        $path = $this->proceso;
        $fh = fopen($path, 'c+');
        assertTrue(is_resource($fh));

        try {
            assertTrue(flock($fh, LOCK_EX | LOCK_NB));
            assertTrue($this->updater()->enCurso(), 'otro proceso tiene el lock');
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public function testNoSePuedeAplicarConElLockDeProcesoTomado(): void
    {
        $path = $this->proceso;
        $fh = fopen($path, 'c+');
        assertTrue(is_resource($fh));

        try {
            assertTrue(flock($fh, LOCK_EX | LOCK_NB));

            try {
                $this->updater()->aplicar(false);
                fail('se esperaba el rechazo por actualización en curso');
            } catch (\RuntimeException $e) {
                assertTrue(str_contains($e->getMessage(), 'actualización en curso'));
            }
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function updater(): Updater
    {
        return new Updater(['database' => $this->config()], $this->raiz, $this->dir . '/backups');
    }

    private function escribirLockLegacy(): void
    {
        $this->escribirLock([
            'installed_at' => gmdate('c'),
            'updated_at'   => gmdate('c'),
            'admin_email'  => 'a@test.local',
            'php_version'  => PHP_VERSION,
        ]);
    }

    /** @param array<string,mixed> $datos */
    private function escribirLock(array $datos): void
    {
        file_put_contents($this->lock, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<int,string> $textos */
    private function contiene(array $textos, string $aguja): bool
    {
        foreach ($textos as $texto) {
            if (str_contains($texto, $aguja)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{host:string,port:string,name:string,user:string,password:string,charset:string}
     */
    private function config(): array
    {
        return [
            'host'     => (string) (Env::get('DB_HOST') ?? '127.0.0.1'),
            'port'     => (string) (Env::get('DB_PORT') ?? '3306'),
            'name'     => (string) (Env::get('DB_NAME') ?? ''),
            'user'     => (string) (Env::get('DB_USER') ?? ''),
            'password' => (string) (Env::get('DB_PASSWORD') ?? ''),
            'charset'  => (string) (Env::get('DB_CHARSET') ?? 'utf8mb4'),
        ];
    }
}
