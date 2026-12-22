<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\AdminNavigation;

/**
 * La navegación del panel dejó de ser una fila de píldoras por pantalla: la
 * sidebar agrupa Administración y Ajustes, y cada ajuste tiene su URL. El mapa
 * vive en `AdminNavigation` para que la sidebar y el resumen no se separen; aquí
 * se ata esa única fuente.
 */
class AdminNavigationTest
{
    public function testCadaAjusteTieneRutaUnicaYSuGrupoExiste(): void
    {
        $items = AdminNavigation::settingsItems();
        $rutas = array_column($items, 'path');

        assertSame(count($rutas), count(array_unique($rutas)), 'no puede haber dos ajustes en la misma URL');

        $enGrupos = [];
        foreach (AdminNavigation::settingsGroups() as $grupo) {
            foreach ($grupo['keys'] as $key) {
                assertArrayHasKey($key, $items, 'el grupo menciona un ajuste que no existe: ' . $key);
                $enGrupos[] = $key;
            }
        }

        sort($enGrupos);
        $todas = array_keys($items);
        sort($todas);
        assertSame($todas, $enGrupos, 'cada ajuste aparece una vez en el resumen y ninguno se queda fuera');
    }

    public function testLasSeccionesDeFormularioExcluyenElResumenYLaSalud(): void
    {
        $secciones = AdminNavigation::settingsSections();

        assertArrayHasKey('brand', $secciones, 'las secciones de formulario están en la lista');
        assertArrayHasKey('webhook', $secciones, 'también las de comunicaciones');
        assertFalse(isset($secciones['registration']), 'registro público ya no aparece en ajustes');
        assertFalse(isset($secciones['overview']), 'el resumen es el destino del grupo, no una sección');
        assertFalse(isset($secciones['health']), 'la salud es una pantalla operativa, no un ajuste');
    }

    public function testElActivoDeAdminNoConfundeAjustesConAdmin(): void
    {
        assertSame('users', AdminNavigation::adminActiveKey('/admin'));
        assertSame('groups', AdminNavigation::adminActiveKey('/admin/groups'));
        assertSame('groups', AdminNavigation::adminActiveKey('/admin/groups/12/'));
        assertNull(AdminNavigation::adminActiveKey('/admin/settings'));
        assertNull(AdminNavigation::adminActiveKey('/admin/settings/registration'));
        assertNull(AdminNavigation::adminActiveKey('/admin/health'));
    }

    public function testElActivoDeAjustesReconoceElResumenLaSaludYLasSubrutas(): void
    {
        assertSame('overview', AdminNavigation::settingsActiveKey('/admin/settings'));
        assertSame('overview', AdminNavigation::settingsActiveKey('/admin/settings/'));
        assertSame('brand', AdminNavigation::settingsActiveKey('/admin/settings/brand'));
        assertSame('dashboard_limits', AdminNavigation::settingsActiveKey('/admin/settings/dashboard-limits'));
        assertSame('review', AdminNavigation::settingsActiveKey('/admin/settings/review/extra'));
        assertSame('health', AdminNavigation::settingsActiveKey('/admin/health'));
        assertNull(AdminNavigation::settingsActiveKey('/admin'));
    }

    public function testLaSidebarUsaDetallesNativosYNoUnaNavDePildoras(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/views/layouts/main.php');

        assertTrue(
            str_contains($layout, 'app-sidebar-group-toggle')
                && str_contains($layout, 'AdminNavigation::adminItems()')
                && str_contains($layout, 'AdminNavigation::settingsGroups()'),
            'la sidebar compone los dos grupos desde el mapa único'
        );
        assertFalse(
            str_contains($layout, 'app-admin-nav'),
            'la fila de píldoras de /admin ya no vive en el layout'
        );
    }
}
