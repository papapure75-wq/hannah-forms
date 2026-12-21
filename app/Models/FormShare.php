<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

/**
 * Propiedad compartida de formularios por usuario o por grupo de roles
 * (`form_shares`, migración 0026).
 *
 * Niveles:
 *  - `viewer`: solo lectura de ficha, vista previa, respuestas y analítica.
 *  - `editor`: editar estructura/ajustes, ver respuestas/analítica/padrón,
 *    duplicar; NO puede eliminar/mover a papelera ni gestionar compartición.
 *
 * Un formulario en papelera (`deleted_at IS NOT NULL`) nunca concede acceso
 * compartido.
 */
class FormShare
{
    public const LEVEL_VIEWER = 'viewer';
    public const LEVEL_EDITOR = 'editor';
    public const LEVELS = [self::LEVEL_VIEWER, self::LEVEL_EDITOR];

    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    /**
     * Nivel de acceso compartido efectivo para un usuario sobre un formulario
     * activo (`editor` gana sobre `viewer` si coincide directo + grupo).
     */
    public static function effectiveLevel(int $formId, int $userId): ?string
    {
        if ($formId <= 0 || $userId <= 0) {
            return null;
        }

        $row = self::db()->fetch(
            "SELECT MAX(CASE WHEN fs.access_level = 'editor' THEN 2 ELSE 1 END) AS lvl
             FROM form_shares fs
             JOIN forms f ON f.id = fs.form_id
             WHERE fs.form_id = :fid
               AND f.deleted_at IS NULL
               AND (
                   fs.user_id = :uid1
                   OR fs.group_id IN (
                       SELECT rgu.group_id FROM role_group_users rgu WHERE rgu.user_id = :uid2
                   )
               )",
            ['fid' => $formId, 'uid1' => $userId, 'uid2' => $userId]
        );

        $lvl = (int) ($row['lvl'] ?? 0);
        if ($lvl === 2) {
            return self::LEVEL_EDITOR;
        }
        if ($lvl === 1) {
            return self::LEVEL_VIEWER;
        }
        return null;
    }

    /**
     * Carga en lote el nivel compartido efectivo para un usuario en un listado
     * de formularios (para pintar badges en `/dashboard` sin N+1).
     *
     * @param array<int, int> $formIds
     * @return array<int, string> form_id => 'editor'|'viewer'
     */
    public static function effectiveLevelsForForms(array $formIds, int $userId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $formIds), static fn (int $i): bool => $i > 0)));
        if ($ids === [] || $userId <= 0) {
            return [];
        }

        $placeholders = [];
        $params = ['uid1' => $userId, 'uid2' => $userId];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':f' . $i;
            $params['f' . $i] = $id;
        }

        $rows = self::db()->fetchAll(
            "SELECT fs.form_id,
                    MAX(CASE WHEN fs.access_level = 'editor' THEN 2 ELSE 1 END) AS lvl
             FROM form_shares fs
             WHERE fs.form_id IN (" . implode(', ', $placeholders) . ")
               AND (
                   fs.user_id = :uid1
                   OR fs.group_id IN (
                       SELECT rgu.group_id FROM role_group_users rgu WHERE rgu.user_id = :uid2
                   )
               )
             GROUP BY fs.form_id",
            $params
        );

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['form_id']] = ((int) $r['lvl']) === 2 ? self::LEVEL_EDITOR : self::LEVEL_VIEWER;
        }
        return $out;
    }

    /**
     * Accesos compartidos de un formulario (para el modal «Compartir»).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forForm(int $formId): array
    {
        return self::db()->fetchAll(
            'SELECT fs.id, fs.form_id, fs.user_id, fs.group_id, fs.access_level, fs.shared_by, fs.created_at,
                    u.name AS user_name, u.email AS user_email,
                    g.name AS group_name,
                    sb.name AS shared_by_name
             FROM form_shares fs
             LEFT JOIN users u ON u.id = fs.user_id
             LEFT JOIN role_groups g ON g.id = fs.group_id
             LEFT JOIN users sb ON sb.id = fs.shared_by
             WHERE fs.form_id = :fid
             ORDER BY fs.group_id IS NULL ASC, COALESCE(g.name, u.name) ASC, fs.id ASC',
            ['fid' => $formId]
        );
    }

    public static function find(int $shareId, int $formId): ?array
    {
        return self::db()->fetch(
            'SELECT * FROM form_shares WHERE id = :id AND form_id = :fid',
            ['id' => $shareId, 'fid' => $formId]
        );
    }

    /**
     * Otorga o actualiza el acceso compartido a un usuario o a un grupo.
     */
    public static function grant(int $formId, ?int $userId, ?int $groupId, string $level, ?int $sharedBy): int
    {
        if (!in_array($level, self::LEVELS, true)) {
            throw new \InvalidArgumentException('Nivel de acceso inválido.');
        }

        $hasUser = $userId !== null && $userId > 0;
        $hasGroup = $groupId !== null && $groupId > 0;
        if ($hasUser === $hasGroup) {
            throw new \InvalidArgumentException('Debes elegir exactamente un usuario o un grupo de roles.');
        }

        $db = self::db();
        if ($hasUser) {
            $existing = $db->fetch(
                'SELECT id FROM form_shares WHERE form_id = :fid AND user_id = :uid',
                ['fid' => $formId, 'uid' => $userId]
            );
            if ($existing !== null) {
                $db->execute(
                    'UPDATE form_shares SET access_level = :lvl, shared_by = :by WHERE id = :id',
                    ['lvl' => $level, 'by' => $sharedBy, 'id' => (int) $existing['id']]
                );
                Form::bumpDashboardCache();
                return (int) $existing['id'];
            }
            $db->execute(
                'INSERT INTO form_shares (form_id, user_id, group_id, access_level, shared_by)
                 VALUES (:fid, :uid, NULL, :lvl, :by)',
                ['fid' => $formId, 'uid' => $userId, 'lvl' => $level, 'by' => $sharedBy]
            );
        } else {
            $existing = $db->fetch(
                'SELECT id FROM form_shares WHERE form_id = :fid AND group_id = :gid',
                ['fid' => $formId, 'gid' => $groupId]
            );
            if ($existing !== null) {
                $db->execute(
                    'UPDATE form_shares SET access_level = :lvl, shared_by = :by WHERE id = :id',
                    ['lvl' => $level, 'by' => $sharedBy, 'id' => (int) $existing['id']]
                );
                Form::bumpDashboardCache();
                return (int) $existing['id'];
            }
            $db->execute(
                'INSERT INTO form_shares (form_id, user_id, group_id, access_level, shared_by)
                 VALUES (:fid, NULL, :gid, :lvl, :by)',
                ['fid' => $formId, 'gid' => $groupId, 'lvl' => $level, 'by' => $sharedBy]
            );
        }

        $id = $db->lastInsertId();
        Form::bumpDashboardCache();
        return $id;
    }

    public static function updateLevel(int $shareId, int $formId, string $level): bool
    {
        if (!in_array($level, self::LEVELS, true)) {
            return false;
        }
        $affected = self::db()->execute(
            'UPDATE form_shares SET access_level = :lvl WHERE id = :id AND form_id = :fid',
            ['lvl' => $level, 'id' => $shareId, 'fid' => $formId]
        );
        if ($affected > 0) {
            Form::bumpDashboardCache();
            return true;
        }
        return false;
    }

    public static function revoke(int $shareId, int $formId): bool
    {
        $affected = self::db()->execute(
            'DELETE FROM form_shares WHERE id = :id AND form_id = :fid',
            ['id' => $shareId, 'fid' => $formId]
        );
        if ($affected > 0) {
            Form::bumpDashboardCache();
            return true;
        }
        return false;
    }

    /**
     * Lista de usuarios activos candidatos para compartir (excluyendo al dueño).
     *
     * @return array<int, array{id:int,name:string,email:string}>
     */
    public static function shareableUsers(int $excludeUserId): array
    {
        return self::db()->fetchAll(
            'SELECT id, name, email FROM users WHERE is_active = 1 AND id <> :uid ORDER BY name ASC, id ASC LIMIT 200',
            ['uid' => $excludeUserId]
        );
    }

    /**
     * Lista de grupos de roles disponibles para compartir.
     *
     * @return array<int, array{id:int,name:string}>
     */
    public static function shareableGroups(): array
    {
        return self::db()->fetchAll(
            'SELECT id, name FROM role_groups ORDER BY name ASC, id ASC LIMIT 100'
        );
    }
}
