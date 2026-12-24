<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Maintenance;

/**
 * Modo mantenimiento en disco: activo, caducidad, lock ilegible y liberación.
 */
class MaintenanceTest
{
    private string $dir;
    private string $lock;

    public function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/vf_maintenance_' . bin2hex(random_bytes(4));
        if (!mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('No se pudo crear el tmpdir de prueba');
        }
        $this->lock = $this->dir . '/maintenance.lock';
        Maintenance::setLockPathForTesting($this->lock);
    }

    public function tearDown(): void
    {
        Maintenance::setLockPathForTesting(null);
        @unlink($this->lock);
        @rmdir($this->dir);
    }

    public function testSinLockNoEstaActivo(): void
    {
        assertFalse(Maintenance::estaActivo());
        assertNull(Maintenance::activo());
    }

    public function testActivarEscribeElLockEn0600YDevuelveElMotivo(): void
    {
        Maintenance::activar('Migrando', 60);

        $activo = Maintenance::activo();
        assertNotNull($activo);
        assertSame('Migrando', $activo['motivo']);
        assertTrue($activo['expira'] > time(), 'todavía no ha caducado');
        if (PHP_OS_FAMILY !== 'Windows') {
            assertSame(0600, fileperms($this->lock) & 0777);
        } else {
            assertTrue(is_file($this->lock) && is_readable($this->lock));
        }
    }

    public function testDesactivarBorraElLock(): void
    {
        Maintenance::activar();
        Maintenance::desactivar();

        assertFalse(Maintenance::estaActivo());
        assertFalse(is_file($this->lock));
    }

    public function testUnLockCaducadoSeIgnoraYBorra(): void
    {
        file_put_contents($this->lock, json_encode([
            'expira' => time() - 1,
            'motivo' => 'Viejo',
        ]));

        assertNull(Maintenance::activo(), 'un lock caducado no bloquea');
        assertFalse(is_file($this->lock), 'y se limpia');
    }

    public function testUnLockIlegibleSeTrataComoActivoHastaElTtl(): void
    {
        file_put_contents($this->lock, 'esto no es json');

        assertTrue(Maintenance::estaActivo(), 'el lado seguro es bloquear');

        touch($this->lock, time() - Maintenance::TTL - 5);
        clearstatcache(true, $this->lock);

        assertFalse(Maintenance::estaActivo(), 'pasado el TTL se libera solo');
        assertFalse(is_file($this->lock));
    }
}
