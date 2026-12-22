<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Mapa único de la navegación del panel de administración.
 *
 * La sidebar y el resumen de ajustes leen de aquí: una etiqueta o una ruta que
 * se cambie en un solo sitio no puede quedar distinta en la otra superficie.
 */
final class AdminNavigation
{
    /**
     * @return array<string, array{path:string,label:string,icon:string,permission:string}>
     */
    public static function adminItems(): array
    {
        return [
            'users' => [
                'path'       => '/admin',
                'label'      => 'Usuarios',
                'icon'       => 'fa-users',
                'permission' => 'admin.users',
            ],
            'groups' => [
                'path'       => '/admin/groups',
                'label'      => 'Grupos de roles',
                'icon'       => 'fa-layer-group',
                'permission' => 'admin.groups',
            ],
            'roles' => [
                'path'       => '/admin/roles',
                'label'      => 'Roles y permisos',
                'icon'       => 'fa-key',
                'permission' => 'admin.roles',
            ],
            'security_log' => [
                'path'       => '/admin/security-log',
                'label'      => 'Log de seguridad',
                'icon'       => 'fa-shield-halved',
                'permission' => 'logs.view',
            ],
            'forms' => [
                'path'       => '/admin/forms',
                'label'      => 'Formularios',
                'icon'       => 'fa-clipboard-list',
                'permission' => 'admin.access',
            ],
        ];
    }

    /**
     * @return array<string, array{path:string,label:string,icon:string,permission:string,group:string}>
     */
    public static function settingsItems(): array
    {
        return [
            'overview' => [
                'path'       => '/admin/settings',
                'label'      => 'Resumen',
                'icon'       => 'fa-sliders',
                'permission' => 'admin.access',
                'group'      => '',
            ],
            'instance' => [
                'path'       => '/admin/settings/instance',
                'label'      => 'Identidad operativa',
                'icon'       => 'fa-earth-americas',
                'permission' => 'admin.access',
                'group'      => 'General',
            ],
            'brand' => [
                'path'       => '/admin/settings/brand',
                'label'      => 'Marca de la instancia',
                'icon'       => 'fa-palette',
                'permission' => 'admin.access',
                'group'      => 'General',
            ],
            'review' => [
                'path'       => '/admin/settings/review',
                'label'      => 'Revisión de formularios',
                'icon'       => 'fa-user-check',
                'permission' => 'admin.access',
                'group'      => 'Acceso',
            ],
            'session' => [
                'path'       => '/admin/settings/session',
                'label'      => 'Sesión y cookies',
                'icon'       => 'fa-cookie-bite',
                'permission' => 'admin.access',
                'group'      => 'Acceso',
            ],
            'mail' => [
                'path'       => '/admin/settings/mail',
                'label'      => 'Correo (SMTP)',
                'icon'       => 'fa-envelope',
                'permission' => 'admin.access',
                'group'      => 'Comunicaciones',
            ],
            'webhook' => [
                'path'       => '/admin/settings/webhook',
                'label'      => 'Webhook',
                'icon'       => 'fa-satellite-dish',
                'permission' => 'admin.access',
                'group'      => 'Comunicaciones',
            ],
            'network' => [
                'path'       => '/admin/settings/network',
                'label'      => 'Red y cabeceras',
                'icon'       => 'fa-network-wired',
                'permission' => 'admin.access',
                'group'      => 'Seguridad',
            ],
            'turnstile' => [
                'path'       => '/admin/settings/turnstile',
                'label'      => 'Anti-bot (Turnstile)',
                'icon'       => 'fa-shield-halved',
                'permission' => 'admin.access',
                'group'      => 'Seguridad',
            ],
            'uploads' => [
                'path'       => '/admin/settings/uploads',
                'label'      => 'Subidas de archivos',
                'icon'       => 'fa-file-arrow-up',
                'permission' => 'admin.access',
                'group'      => 'Seguridad',
            ],
            'dashboard_limits' => [
                'path'       => '/admin/settings/dashboard-limits',
                'label'      => 'Cupos del dashboard',
                'icon'       => 'fa-gauge-high',
                'permission' => 'admin.access',
                'group'      => 'Límites',
            ],
            'health' => [
                'path'       => '/admin/health',
                'label'      => 'Salud del sitio',
                'icon'       => 'fa-heart-pulse',
                'permission' => 'admin.access',
                'group'      => 'Operación',
            ],
        ];
    }

    /**
     * Secciones de formulario. `overview` y `health` quedan fuera: el primero es
     * el destino del grupo y la segunda es una pantalla operativa, no un ajuste.
     * La navegación visible vive en la sidebar; esta lista resuelve el activo y
     * enumera las vistas de sección.
     *
     * @return array<string, array{path:string,label:string,icon:string,permission:string,group:string}>
     */
    public static function settingsSections(): array
    {
        return array_filter(
            self::settingsItems(),
            static fn (array $item, string $key): bool => $key !== 'overview' && $key !== 'health',
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * @return array<int, array{title:string,keys:array<int,string>}>
     */
    public static function settingsGroups(): array
    {
        return [
            ['title' => '', 'keys' => ['overview']],
            ['title' => 'General', 'keys' => ['instance', 'brand']],
            ['title' => 'Acceso', 'keys' => ['review', 'session']],
            ['title' => 'Comunicaciones', 'keys' => ['mail', 'webhook']],
            ['title' => 'Seguridad', 'keys' => ['network', 'turnstile', 'uploads']],
            ['title' => 'Límites', 'keys' => ['dashboard_limits']],
            ['title' => 'Operación', 'keys' => ['health']],
        ];
    }

    public static function adminActiveKey(string $path): ?string
    {
        $path = self::normalize($path);

        foreach (self::adminItems() as $key => $item) {
            if ($key === 'users') {
                if ($path === '/admin') {
                    return $key;
                }
                continue;
            }

            if (str_starts_with($path, $item['path'])) {
                return $key;
            }
        }

        return null;
    }

    public static function settingsActiveKey(string $path): ?string
    {
        $path = self::normalize($path);

        if ($path === '/admin/settings') {
            return 'overview';
        }
        if ($path === '/admin/health') {
            return 'health';
        }

        foreach (self::settingsSections() as $key => $item) {
            if ($path === $item['path'] || str_starts_with($path, $item['path'] . '/')) {
                return $key;
            }
        }

        return null;
    }

    private static function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
