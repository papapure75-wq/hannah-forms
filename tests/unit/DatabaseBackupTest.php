<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Env;
use App\Services\DatabaseBackup;

/**
 * Copia de seguridad previa a la actualización. El dump real solo corre si hay
 * `mysqldump`/`mariadb-dump`; sin binario se prueba el camino de error.
 */
class DatabaseBackupTest
{
    private string $dir;

    public function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/vf_backup_' . bin2hex(random_bytes(4));
        DatabaseBackup::setBinaryForTesting(null);
    }

    public function tearDown(): void
    {
        DatabaseBackup::setBinaryForTesting(null);
        foreach (glob($this->dir . '/*') ?: [] as $fichero) {
            @unlink($fichero);
        }
        @rmdir($this->dir);
    }

    public function testSinBinarioLanzaUnMensajeQueLoExplica(): void
    {
        DatabaseBackup::setBinaryForTesting('');

        try {
            (new DatabaseBackup($this->config(), $this->dir))->crear();
            fail('se esperaba un error por falta de binario');
        } catch (\RuntimeException $e) {
            assertTrue(str_contains($e->getMessage(), 'mysqldump'), 'nombra el binario que falta');
            assertTrue(str_contains($e->getMessage(), 'mariadb-dump'), 'nombra la alternativa');
        }
    }

    public function testUnBinarioQueFallaNoDejaUnSqlParcial(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (!is_dir($this->dir)) {
                mkdir($this->dir, 0700, true);
            }
            $fake = $this->dir . '/fail-dump.bat';
            file_put_contents($fake, "@echo fallo simulado 1>&2\r\n@exit /b 1\r\n");
            DatabaseBackup::setBinaryForTesting($fake);
        } else {
            DatabaseBackup::setBinaryForTesting('/bin/false');
        }

        try {
            (new DatabaseBackup($this->config(), $this->dir))->crear();
            fail('se esperaba un error del cliente');
        } catch (\RuntimeException $e) {
            assertTrue(str_contains($e->getMessage(), 'copia de seguridad falló'), 'el mensaje es del backup');
        }

        assertSame([], glob($this->dir . '/*.sql') ?: [], 'no queda un .sql a medias');
    }

    public function testGeneraUnDumpRealEn0600SiHayBinario(): void
    {
        $binario = DatabaseBackup::binary();
        if ($binario === null) {
            assertTrue(true, 'entorno sin mysqldump/mariadb-dump: se omite el dump real');
            return;
        }

        $resultado = (new DatabaseBackup($this->config(), $this->dir))->crear();

        assertTrue(is_file($resultado['ruta']), 'el archivo existe');
        assertTrue($resultado['tamano'] > 0, 'el archivo no está vacío');
        assertTrue(str_ends_with($resultado['fichero'], '.sql'), 'extensión .sql');
        if (PHP_OS_FAMILY !== 'Windows') {
            assertSame(0600, fileperms($resultado['ruta']) & 0777, 'el backup es 0600');
        } else {
            assertTrue(is_readable($resultado['ruta']), 'el backup es legible en Windows');
        }
        assertTrue(
            str_contains((string) file_get_contents($resultado['ruta']), 'CREATE TABLE'),
            'el volcado contiene el esquema'
        );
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
