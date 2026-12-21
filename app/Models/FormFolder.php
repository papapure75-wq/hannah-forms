<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

/**
 * Carpetas personales para organizar formularios (`form_folders`, migración 0026).
 */
class FormFolder
{
    public const COLORS = ['slate', 'blue', 'emerald', 'amber', 'rose', 'violet'];

    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    public static function sanitizeColor(string $color): string
    {
        $c = strtolower(trim($color));
        return in_array($c, self::COLORS, true) ? $c : 'slate';
    }

    /**
     * Carpetas del propietario con conteo de formularios activos.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forOwner(int $ownerId): array
    {
        return self::db()->fetchAll(
            'SELECT ff.*,
                    (SELECT COUNT(*) FROM forms f WHERE f.folder_id = ff.id AND f.deleted_at IS NULL) AS forms_count
             FROM form_folders ff
             WHERE ff.owner_id = :uid
             ORDER BY ff.name ASC, ff.id ASC',
            ['uid' => $ownerId]
        );
    }

    public static function findForOwner(int $id, int $ownerId): ?array
    {
        return self::db()->fetch(
            'SELECT * FROM form_folders WHERE id = :id AND owner_id = :uid',
            ['id' => $id, 'uid' => $ownerId]
        );
    }

    public static function create(int $ownerId, string $name, string $color = 'slate'): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            throw new \InvalidArgumentException('El nombre de la carpeta debe tener entre 1 y 80 caracteres.');
        }

        $exists = self::db()->fetch(
            'SELECT id FROM form_folders WHERE owner_id = :uid AND name = :name',
            ['uid' => $ownerId, 'name' => $name]
        );
        if ($exists !== null) {
            throw new \RuntimeException('Ya tienes una carpeta con ese nombre.');
        }

        self::db()->execute(
            'INSERT INTO form_folders (owner_id, name, color) VALUES (:uid, :name, :color)',
            ['uid' => $ownerId, 'name' => $name, 'color' => self::sanitizeColor($color)]
        );
        $id = self::db()->lastInsertId();
        Form::bumpDashboardCache();
        return $id;
    }

    public static function update(int $id, int $ownerId, string $name, string $color = 'slate'): bool
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            throw new \InvalidArgumentException('El nombre de la carpeta debe tener entre 1 y 80 caracteres.');
        }

        $folder = self::findForOwner($id, $ownerId);
        if ($folder === null) {
            return false;
        }

        $dup = self::db()->fetch(
            'SELECT id FROM form_folders WHERE owner_id = :uid AND name = :name AND id <> :id',
            ['uid' => $ownerId, 'name' => $name, 'id' => $id]
        );
        if ($dup !== null) {
            throw new \RuntimeException('Ya tienes otra carpeta con ese nombre.');
        }

        self::db()->execute(
            'UPDATE form_folders SET name = :name, color = :color WHERE id = :id AND owner_id = :uid',
            ['id' => $id, 'uid' => $ownerId, 'name' => $name, 'color' => self::sanitizeColor($color)]
        );
        Form::bumpDashboardCache();
        return true;
    }

    public static function delete(int $id, int $ownerId): bool
    {
        $affected = self::db()->execute(
            'DELETE FROM form_folders WHERE id = :id AND owner_id = :uid',
            ['id' => $id, 'uid' => $ownerId]
        );
        if ($affected > 0) {
            Form::bumpDashboardCache();
            return true;
        }
        return false;
    }
}
