<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\InstallGuard;

/**
 * Guarda del instalador (AG11): marcador de «ya instalado», escritura del lock
 * y comprobación de requisitos.
 */
class InstallGuardTest
{
    private string $dir;
    private string $raiz;

    public function setUp(): void
    {
        $this->raiz = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/vf_installguard_' . bin2hex(random_bytes(4));
        if (!mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('No se pudo crear el tmpdir de prueba');
        }
        InstallGuard::setLockPathForTesting($this->dir . '/installed.lock');
    }

    public function tearDown(): void
    {
        // Desmarcar ANTES de restaurar el lockPath real; hacerlo al revés
        // borraría `storage/installed.lock` de la instancia viva.
        InstallGuard::desmarcarParaTesting();
        InstallGuard::setLockPathForTesting(null);
        @rmdir($this->dir);
    }

    public function testSinMarcadorNoEstaInstalado(): void
    {
        assertFalse(InstallGuard::estaInstalado());
    }

    public function testMarcarYCerrarElInstalador(): void
    {
        InstallGuard::marcarInstalado('admin@test.local');

        assertTrue(InstallGuard::estaInstalado(), 'el marcador existe tras marcar');
        assertTrue(is_file($this->dir . '/installed.lock'));

        $contenido = (string) file_get_contents($this->dir . '/installed.lock');
        assertTrue(str_contains($contenido, 'admin@test.local'), 'guarda el email del admin');
        assertFalse(str_contains($contenido, 'password'), 'nunca guarda la contraseña');
    }

    public function testElMarcadorSeEscribe0600(): void
    {
        InstallGuard::marcarInstalado('admin@test.local');

        if (PHP_OS_FAMILY !== 'Windows') {
            $perms = fileperms($this->dir . '/installed.lock') & 0777;
            assertSame(0600, $perms);
        } else {
            assertTrue(is_file($this->dir . '/installed.lock') && is_readable($this->dir . '/installed.lock'));
        }
    }

    public function testDesmarcarBorraElMarcador(): void
    {
        InstallGuard::marcarInstalado('admin@test.local');
        InstallGuard::desmarcarParaTesting();

        assertFalse(InstallGuard::estaInstalado());
    }

    public function testElMarcadorGuardaLaVersionDeAppYEsquema(): void
    {
        InstallGuard::marcarInstalado('admin@test.local', '1.2.3', '0010_algo.php');

        $lock = InstallGuard::leerLock();

        assertSame('1.2.3', $lock['app_version'] ?? null);
        assertSame('0010_algo.php', $lock['schema_version'] ?? null);
        assertSame(PHP_VERSION, $lock['php_version'] ?? null);
        assertTrue(isset($lock['installed_at']), 'guarda la fecha de instalación');
        assertTrue(isset($lock['updated_at']), 'guarda la de actualización');
    }

    public function testActualizarLockPreservaLoQueNoSeToca(): void
    {
        InstallGuard::marcarInstalado('admin@test.local', '1.0.0', '0001_a.php');
        $antes = InstallGuard::leerLock();

        InstallGuard::actualizarLock([
            'app_version'    => '1.1.0',
            'schema_version' => '0002_b.php',
        ]);
        $despues = InstallGuard::leerLock();

        assertSame('1.1.0', $despues['app_version'] ?? null);
        assertSame('0002_b.php', $despues['schema_version'] ?? null);
        assertSame($antes['installed_at'] ?? null, $despues['installed_at'] ?? null);
        assertSame('admin@test.local', $despues['admin_email'] ?? null);
    }

    public function testUnLockIlegibleSeLeeComoArrayVacioPeroSigueInstalado(): void
    {
        file_put_contents($this->dir . '/installed.lock', 'no es json');

        assertTrue(InstallGuard::estaInstalado(), 'el fichero existe');
        assertSame([], InstallGuard::leerLock(), 'pero no hay datos legibles');
    }

    public function testElInstaladorRealNoEstaMarcadoEnElRepo(): void
    {
        // Si el repo versionara el marcador, nadie podría instalar la app al
        // clonarlo. En una instalación viva el fichero SÍ existe en disco, así
        // que comprobamos que `.gitignore` lo excluye explícitamente.
        $gitignore = str_replace("\r\n", "\n", (string) file_get_contents($this->raiz . '/.gitignore'));
        assertTrue(str_contains($gitignore, 'storage/installed.lock'), '.gitignore debe excluir storage/installed.lock');
        assertTrue(str_contains($gitignore, "\n.env\n") || str_starts_with($gitignore, ".env\n"), '.gitignore debe excluir .env');
    }

    public function testRequisitosSobreLaRaizRealNoDanErrores(): void
    {
        $problemas = InstallGuard::revisarRequisitos($this->raiz);

        assertFalse(InstallGuard::hayErrores($problemas), 'este entorno cumple los requisitos');
    }

    public function testRequisitosDetectanUnDirectorioQueFalta(): void
    {
        $problemas = InstallGuard::revisarRequisitos('/ruta/que/no/existe');

        assertTrue(InstallGuard::hayErrores($problemas), 'una raíz inexistente da errores');
    }

    public function testAsegurarDirectoriosCreaSubcarpetasStorage(): void
    {
        $tmpRaiz = sys_get_temp_dir() . '/vf_install_dirs_' . bin2hex(random_bytes(4));
        mkdir($tmpRaiz, 0775, true);

        try {
            InstallGuard::asegurarDirectorios($tmpRaiz);
            foreach (['storage', 'storage/uploads', 'storage/branding', 'storage/backups', 'storage/cache'] as $rel) {
                assertTrue(is_dir($tmpRaiz . '/' . $rel), 'debe crear ' . $rel);
            }
        } finally {
            foreach (['storage/cache', 'storage/backups', 'storage/branding', 'storage/uploads', 'storage'] as $rel) {
                @rmdir($tmpRaiz . '/' . $rel);
            }
            @rmdir($tmpRaiz);
        }
    }

    public function testBasePathDesdeScriptSoportaRaizYSubdirectorio(): void
    {
        assertSame('', InstallGuard::basePathDesdeScript('/index.php'));
        assertSame('', InstallGuard::basePathDesdeScript('/install.php'));
        assertSame('/formularios', InstallGuard::basePathDesdeScript('/formularios/index.php'));
        assertSame('/a/b', InstallGuard::basePathDesdeScript('/a/b/install.php'));
    }

    public function testRedireccionInstalacionSinLockNiEnv(): void
    {
        $tmpRaiz = sys_get_temp_dir() . '/vf_install_redir_' . bin2hex(random_bytes(4));
        mkdir($tmpRaiz, 0775, true);

        try {
            // Navegador normal en raíz -> 302 a /install.php
            $r1 = InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/dashboard', false);
            assertNotNull($r1);
            assertSame(302, $r1['status']);
            assertSame('/install.php', $r1['location'] ?? null);

            // Navegador en subdirectorio -> 302 a /app/install.php
            $r2 = InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/app/index.php', '/app/login', false);
            assertNotNull($r2);
            assertSame(302, $r2['status']);
            assertSame('/app/install.php', $r2['location'] ?? null);

            // Petición AJAX/JSON -> 503 JSON
            $r3 = InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/dashboard', true);
            assertNotNull($r3);
            assertSame(503, $r3['status']);
            assertSame([
                'ok'        => false,
                'installed' => false,
                'redirect'  => '/install.php',
            ], $r3['json'] ?? null);

            // Assets e install.php nunca redirigen (cero bucles)
            assertNull(InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/assets/css/app.css', false));
            assertNull(InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/app/index.php', '/app/assets/js/app.js', false));
            assertNull(InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/install.php?paso=base', false));

            // Solo lock SIN .env -> sigue sin estar completa y redirige
            InstallGuard::marcarInstalado('admin@test.local');
            assertFalse(InstallGuard::instalacionCompleta($tmpRaiz));
            assertNotNull(InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/', false));

            // Lock + .env -> instalación completa, no redirige
            file_put_contents($tmpRaiz . '/.env', "APP_ENV=testing\n");
            assertTrue(InstallGuard::instalacionCompleta($tmpRaiz));
            assertNull(InstallGuard::resolverRedireccionInstalacion($tmpRaiz, '/index.php', '/', false));
        } finally {
            @unlink($tmpRaiz . '/.env');
            @rmdir($tmpRaiz);
        }
    }
}
