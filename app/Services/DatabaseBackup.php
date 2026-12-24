<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Copia de seguridad de la base de datos antes de una actualización.
 *
 * Se apoya en `mysqldump`/`mariadb-dump` y escribe el volcado directamente en
 * `storage/backups/` (fuera de `public/`). La contraseña NUNCA va en la línea
 * de comandos: se pasa por un fichero de credenciales temporal `0600` mediante
 * `--defaults-extra-file`, que es el mecanismo estándar de los clientes MySQL.
 *
 * Un fallo no deja un `.sql` a medias con pinta de backup válido: se borra el
 * parcial y se lanza. El actualizador decide entonces no migrar.
 */
final class DatabaseBackup
{
    private static ?string $binaryOverride = null;

    /** @var array{host:string,port:string,name:string,user:string,password:string,charset:string} */
    private array $db;
    private string $dir;

    public function __construct(array $db, string $dir)
    {
        $this->db = [
            'host'     => (string) ($db['host'] ?? ''),
            'port'     => (string) ($db['port'] ?? '3306'),
            'name'     => (string) ($db['name'] ?? ''),
            'user'     => (string) ($db['user'] ?? ''),
            'password' => (string) ($db['password'] ?? ''),
            'charset'  => (string) ($db['charset'] ?? 'utf8mb4'),
        ];
        $this->dir = rtrim($dir, '/\\');
    }

    /**
     * Binario disponible, o `null` si no hay ninguno. Preferimos `mysqldump`
     * porque es el nombre más común; `mariadb-dump` es el de MariaDB moderno.
     */
    public static function binary(): ?string
    {
        if (self::$binaryOverride !== null) {
            return self::$binaryOverride === '' ? null : self::$binaryOverride;
        }

        $esWindows = PHP_OS_FAMILY === 'Windows';
        $nombres = $esWindows
            ? ['mysqldump.exe', 'mariadb-dump.exe', 'mysqldump', 'mariadb-dump']
            : ['mysqldump', 'mariadb-dump'];

        $candidatos = [];
        foreach ($nombres as $nombre) {
            foreach (explode(PATH_SEPARATOR, (string) (getenv('PATH') ?: '')) as $dir) {
                $dir = rtrim($dir, '/\\');
                if ($dir !== '') {
                    $candidatos[] = $dir . DIRECTORY_SEPARATOR . $nombre;
                }
            }
            if ($esWindows) {
                $phpParent = dirname(dirname(PHP_BINARY));
                $candidatos[] = $phpParent . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $nombre;
                $candidatos[] = 'C:\\xampp\\mysql\\bin\\' . $nombre;
            } else {
                $candidatos[] = '/usr/bin/' . $nombre;
                $candidatos[] = '/usr/local/bin/' . $nombre;
            }
        }

        foreach ($candidatos as $ruta) {
            if (is_file($ruta) && is_executable($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    /**
     * Seam de test: `null` vuelve a buscar el binario real; `''` simula que no
     * hay ninguno.
     */
    public static function setBinaryForTesting(?string $binary): void
    {
        self::$binaryOverride = $binary;
    }

    /**
     * Crea el volcado y devuelve sus datos.
     *
     * @return array{ruta:string,fichero:string,tamano:int,creado_en:string}
     * @throws \RuntimeException si no hay binario, no se puede escribir o el
     *                           cliente devuelve un error.
     */
    public function crear(): array
    {
        $binary = self::binary();
        if ($binary === null) {
            throw new \RuntimeException(
                'No se encontró `mysqldump` ni `mariadb-dump` en el servidor; no se puede hacer la copia de seguridad.'
            );
        }

        if ($this->db['name'] === '') {
            throw new \RuntimeException('No hay nombre de base de datos para la copia de seguridad.');
        }

        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('No se pudo crear el directorio de copias de seguridad.');
        }

        $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $this->db['name']) ?: 'base';
        $fichero = $base . '-' . gmdate('Ymd-His') . '.sql';
        $ruta = $this->dir . '/' . $fichero;

        $credenciales = $this->crearCredenciales();
        $errorFile = null;

        try {
            // El fichero se crea con `0600` ANTES de que el cliente escriba:
            // mysqldump lo abre/trunca pero conserva el modo, así no hay una
            // ventana en la que el volcado esté legible por el umask del proceso.
            if (!@touch($ruta)) {
                throw new \RuntimeException('No se pudo preparar el archivo de la copia de seguridad.');
            }
            @chmod($ruta, 0600);

            // stderr va a un fichero, no a un pipe: si el cliente escribe más
            // de lo que cabe en el buffer del pipe, el proceso se bloquea
            // esperando que alguien lea y `proc_close()` espera al proceso: un
            // interbloqueo con el mantenimiento puesto. El stdout no se usa
            // porque el volcado va a `--result-file`.
            $errorFile = tempnam(sys_get_temp_dir(), 'vf_db_err_');
            if ($errorFile === false) {
                throw new \RuntimeException('No se pudo preparar el archivo de errores de la copia.');
            }
            @chmod($errorFile, 0600);

            $cmd = [
                $binary,
                '--defaults-extra-file=' . $credenciales,
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--no-tablespaces',
                '--default-character-set=' . ($this->db['charset'] !== '' ? $this->db['charset'] : 'utf8mb4'),
                '--result-file=' . $ruta,
                $this->db['name'],
            ];

            $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $descriptores = [
                0 => ['file', $nullDevice, 'r'],
                1 => ['file', $nullDevice, 'w'],
                2 => ['file', $errorFile, 'w'],
            ];

            $proceso = @proc_open($cmd, $descriptores, $tuberias);
            if (!is_resource($proceso)) {
                throw new \RuntimeException('No se pudo ejecutar el cliente de copia de seguridad.');
            }

            $codigo = proc_close($proceso);
            $error = (string) @file_get_contents($errorFile);

            if ($codigo !== 0) {
                @unlink($ruta);
                $detalle = trim($error);
                throw new \RuntimeException(
                    'La copia de seguridad falló'
                    . ($detalle !== '' ? ': ' . $detalle : ' (código ' . $codigo . ').')
                );
            }
        } catch (\Throwable $e) {
            @unlink($ruta);
            throw $e;
        } finally {
            @unlink($credenciales);
            if ($errorFile !== null) {
                @unlink($errorFile);
            }
        }

        clearstatcache(true, $ruta);
        if (!is_file($ruta) || filesize($ruta) === 0) {
            @unlink($ruta);
            throw new \RuntimeException('La copia de seguridad no generó un archivo válido.');
        }

        @chmod($ruta, 0600);

        return [
            'ruta'      => $ruta,
            'fichero'   => $fichero,
            'tamano'    => (int) filesize($ruta),
            'creado_en' => gmdate('c'),
        ];
    }

    /**
     * Fichero temporal `[client]` con las credenciales. Se borra siempre en el
     * `finally` de `crear()`.
     */
    private function crearCredenciales(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'vf_db_');
        if ($tmp === false) {
            throw new \RuntimeException('No se pudo crear el fichero temporal de credenciales.');
        }

        @chmod($tmp, 0600);

        $contenido = "[client]\n"
            . 'host="' . self::escaparOpcion($this->db['host']) . "\"\n"
            . 'port=' . (int) $this->db['port'] . "\n"
            . 'user="' . self::escaparOpcion($this->db['user']) . "\"\n"
            . 'password="' . self::escaparOpcion($this->db['password']) . "\"\n";

        if (file_put_contents($tmp, $contenido) === false) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo escribir el fichero temporal de credenciales.');
        }

        @chmod($tmp, 0600);

        return $tmp;
    }

    private static function escaparOpcion(string $valor): string
    {
        return str_replace(["\\", "\"", "\n", "\r"], ["\\\\", "\\\"", "\\n", "\\r"], $valor);
    }
}
