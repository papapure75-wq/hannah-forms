<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Guarda del instalador web (AG11): decide si el instalador se puede abrir y si
 * el servidor cumple los requisitos. Es pura y estática (salvo la ruta del lock,
 * que se puede fijar para el test) para probarla sin HTTP ni base de datos.
 *
 * El instalador es un entrypoint propio (`public/install.php`) que NO carga el
 * bootstrap: una vez instalada la app, el fichero seguiría siendo alcanzable por
 * URL, así que el primer trabajo del guard es cerrarlo. El marcador es un fichero
 * en disco (`storage/installed.lock`) porque no se puede preguntar a la BD: en
 * mitad de una instalación la BD puede no existir, y la pregunta «¿hay
 * instalación?» tiene que contestarse antes de conectar a nada.
 */
final class InstallGuard
{
    private static ?string $lockPathOverride = null;

    /**
     * Ruta del marcador. Por defecto `storage/installed.lock` de la instalación.
     */
    public static function lockPath(): string
    {
        if (self::$lockPathOverride !== null) {
            return self::$lockPathOverride;
        }

        return dirname(__DIR__, 2) . '/storage/installed.lock';
    }

    /**
     * Fija la ruta del lock para un test. `null` vuelve a la de la instalación.
     */
    public static function setLockPathForTesting(?string $path): void
    {
        self::$lockPathOverride = $path;
    }

    public static function estaInstalado(): bool
    {
        return is_file(self::lockPath());
    }

    /**
     * Indica si la instancia tiene tanto el marcador de instalación como el
     * fichero `.env`. Ambos son necesarios para arrancar la aplicación.
     */
    public static function instalacionCompleta(string $raiz): bool
    {
        return self::estaInstalado() && is_file(rtrim($raiz, '/') . '/.env');
    }

    /**
     * Crea automáticamente los subdirectorios de `storage/` requeridos por la
     * aplicación antes de validar permisos de escritura en el instalador.
     */
    public static function asegurarDirectorios(string $raiz): void
    {
        $raizLimpia = rtrim($raiz, '/');
        if (!is_dir($raizLimpia)) {
            return;
        }

        foreach (['storage', 'storage/uploads', 'storage/branding', 'storage/backups', 'storage/cache'] as $rel) {
            $dir = $raizLimpia . '/' . $rel;
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }

    /**
     * Calcula el prefijo URL base a partir de `$_SERVER['SCRIPT_NAME']` para
     * soportar despliegues tanto en la raíz del dominio como en subdirectorios.
     */
    public static function basePathDesdeScript(string $scriptName): string
    {
        $normalizado = str_replace('\\', '/', $scriptName);
        $dir = dirname($normalizado);
        if ($dir === '/' || $dir === '.' || $dir === '\\' || $dir === '') {
            return '';
        }

        return '/' . trim($dir, '/');
    }

    /**
     * Decide si una petición HTTP entrante a `public/index.php` debe redirigirse
     * al instalador (`install.php`). Devuelve `null` si la instancia ya está
     * instalada o si la ruta corresponde a un asset estático / al propio
     * instalador.
     *
     * @return array{status:int, location?:string, json?:array{ok:bool, installed:bool, redirect:string}}|null
     */
    public static function resolverRedireccionInstalacion(
        string $raiz,
        string $scriptName,
        string $requestUri,
        bool $wantsJson
    ): ?array {
        if (self::instalacionCompleta($raiz)) {
            return null;
        }

        $path = (string) (parse_url($requestUri, PHP_URL_PATH) ?? '/');
        if ($path === '') {
            $path = '/';
        }

        $basePath = self::basePathDesdeScript($scriptName);
        $relPath = $path;
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $relPath = substr($path, strlen($basePath)) ?: '/';
        }

        if (
            $relPath === '/install.php'
            || str_starts_with($relPath, '/install.php/')
            || $relPath === '/assets'
            || str_starts_with($relPath, '/assets/')
            || str_starts_with($relPath, '/favicon.')
        ) {
            return null;
        }

        $destino = $basePath . '/install.php';

        if ($wantsJson) {
            return [
                'status' => 503,
                'json'   => [
                    'ok'        => false,
                    'installed' => false,
                    'redirect'  => $destino,
                ],
            ];
        }

        return [
            'status'   => 302,
            'location' => $destino,
        ];
    }

    /**
     * Marca la instalación como completada. Escribe un JSON con la fecha (UTC),
     * el email del primer admin —sin la contraseña— y las versiones de app y
     * esquema. `0600`.
     *
     * La versión de esquema es el nombre del último fichero de migración
     * aplicado, no la versión de la app: una actualización puede traer código
     * nuevo sin migraciones, y son dos cosas distintas.
     *
     * @throws \RuntimeException si no se puede escribir.
     */
    public static function marcarInstalado(
        string $adminEmail,
        ?string $appVersion = null,
        ?string $schemaVersion = null
    ): void {
        self::escribirLock([
            'installed_at'   => gmdate('c'),
            'updated_at'     => gmdate('c'),
            'admin_email'    => $adminEmail,
            'php_version'    => PHP_VERSION,
            'app_version'    => $appVersion ?? \App\Core\Version::current(),
            'schema_version' => $schemaVersion,
        ]);
    }

    /**
     * Datos del lock de instalación. Devuelve `[]` si no existe o no es un JSON
     * válido: quien lo lea tiene que tratar ese caso como «versión desconocida»,
     * no como «no instalado» (`estaInstalado()` es la puerta para eso).
     *
     * @return array<string, mixed>
     */
    public static function leerLock(): array
    {
        $path = self::lockPath();
        if (!is_file($path)) {
            return [];
        }

        $contenido = @file_get_contents($path);
        if ($contenido === false || trim($contenido) === '') {
            return [];
        }

        $datos = json_decode($contenido, true);

        return is_array($datos) ? $datos : [];
    }

    /**
     * Actualiza el lock preservando las claves que no se tocan. Es el camino de
     * la actualización: el admin y la fecha de instalación no se reescriben.
     *
     * @param array<string, mixed> $cambios
     */
    public static function actualizarLock(array $cambios): void
    {
        self::escribirLock(array_merge(self::leerLock(), $cambios));
    }

    /**
     * Escritura atómica del lock (`0600`). Escribe en un temporal del mismo
     * directorio y renombra, para que una caída a mitad no deje el marcador
     * truncado y la app crea que no está instalada.
     *
     * @param array<string, mixed> $datos
     * @throws \RuntimeException si no se puede escribir.
     */
    private static function escribirLock(array $datos): void
    {
        $path = self::lockPath();
        $dir = dirname($path);

        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear el directorio del marcador de instalación.');
        }

        $contenido = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $tmp = $dir . '/.installed.lock.tmp.' . bin2hex(random_bytes(6));

        if (file_put_contents($tmp, $contenido) === false) {
            throw new \RuntimeException('No se pudo escribir el marcador de instalación.');
        }

        @chmod($tmp, 0600);

        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo reemplazar el marcador de instalación.');
        }

        @chmod($path, 0600);
    }

    /**
     * Desmarca (solo para tests o reinstalación deliberada).
     */
    public static function desmarcarParaTesting(): void
    {
        $path = self::lockPath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Comprueba los requisitos del servidor. Devuelve una lista de problemas
     * (vacía = todo bien). Cada problema es `['nivel' => 'error'|'aviso', 'texto' => ...]`,
     * de modo que la vista pueda pintar los avisos sin ocultar un error real.
     *
     * @return array<int, array{nivel: string, texto: string}>
     */
    public static function revisarRequisitos(string $raiz): array
    {
        $problemas = [];

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $problemas[] = [
                'nivel' => 'error',
                'texto' => 'PHP 8.2 o superior (este servidor tiene ' . PHP_VERSION . ').',
            ];
        }

        $extensiones = ['pdo_mysql', 'mbstring', 'fileinfo', 'openssl'];
        foreach ($extensiones as $ext) {
            if (!extension_loaded($ext)) {
                $problemas[] = [
                    'nivel' => 'error',
                    'texto' => 'La extensión de PHP `' . $ext . '` no está activa.',
                ];
            }
        }

        // Los directorios de escritura: uploads y branding viven fuera de
        // public/ y la app escribe ahí (adjuntos, logo, favicon).
        foreach (['storage', 'storage/uploads', 'storage/branding'] as $rel) {
            $dir = $raiz . '/' . $rel;
            if (!is_dir($dir)) {
                $problemas[] = [
                    'nivel' => 'error',
                    'texto' => 'Falta el directorio `' . $rel . '/`.',
                ];
            } elseif (!is_writable($dir)) {
                $problemas[] = [
                    'nivel' => 'error',
                    'texto' => 'El directorio `' . $rel . '/` no tiene permiso de escritura.',
                ];
            }
        }

        // El .env debe poder escribirse (o crearse): es el paso final.
        $envPath = $raiz . '/.env';
        if (is_file($envPath) && !is_writable($envPath)) {
            $problemas[] = [
                'nivel' => 'error',
                'texto' => 'El fichero `.env` existe pero no tiene permiso de escritura.',
            ];
        } elseif (!is_file($envPath) && !is_writable($raiz)) {
            $problemas[] = [
                'nivel' => 'aviso',
                'texto' => 'No se puede crear el `.env` (la raíz no es escribible); crea el fichero a mano.',
            ];
        }

        return $problemas;
    }

    public static function hayErrores(array $problemas): bool
    {
        foreach ($problemas as $p) {
            if (($p['nivel'] ?? '') === 'error') {
                return true;
            }
        }

        return false;
    }
}
