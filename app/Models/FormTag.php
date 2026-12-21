<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

/**
 * Etiquetas personales para clasificar formularios (`form_tags` + `form_tag_pivot`,
 * migración 0026).
 */
class FormTag
{
    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    public static function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if (mb_strlen($name, 'UTF-8') > 50) {
            $name = mb_substr($name, 0, 50, 'UTF-8');
        }
        return trim($name);
    }

    /**
     * Etiquetas del propietario con conteo de formularios activos.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forOwner(int $ownerId): array
    {
        return self::db()->fetchAll(
            'SELECT t.*,
                    (SELECT COUNT(*)
                     FROM form_tag_pivot p
                     JOIN forms f ON f.id = p.form_id
                     WHERE p.tag_id = t.id AND f.deleted_at IS NULL) AS forms_count
             FROM form_tags t
             WHERE t.owner_id = :uid
             ORDER BY t.name ASC, t.id ASC',
            ['uid' => $ownerId]
        );
    }

    public static function findOrCreate(int $ownerId, string $name): ?int
    {
        $name = self::normalizeName($name);
        if ($name === '') {
            return null;
        }

        $row = self::db()->fetch(
            'SELECT id FROM form_tags WHERE owner_id = :uid AND name = :name',
            ['uid' => $ownerId, 'name' => $name]
        );
        if ($row !== null) {
            return (int) $row['id'];
        }

        self::db()->execute(
            'INSERT INTO form_tags (owner_id, name) VALUES (:uid, :name)',
            ['uid' => $ownerId, 'name' => $name]
        );
        return self::db()->lastInsertId();
    }

    /**
     * Etiquetas asignadas a un formulario.
     *
     * @return array<int, array{id:int,name:string,owner_id:int}>
     */
    public static function forForm(int $formId): array
    {
        return self::db()->fetchAll(
            'SELECT t.id, t.name, t.owner_id
             FROM form_tag_pivot p
             JOIN form_tags t ON t.id = p.tag_id
             WHERE p.form_id = :fid
             ORDER BY t.name ASC, t.id ASC',
            ['fid' => $formId]
        );
    }

    /**
     * Carga en lote las etiquetas de un listado de formularios (sin N+1).
     *
     * @param array<int, int> $formIds
     * @return array<int, array<int, array{id:int,name:string}>>
     */
    public static function forForms(array $formIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $formIds), static fn (int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':f' . $i;
            $params['f' . $i] = $id;
        }

        $rows = self::db()->fetchAll(
            'SELECT p.form_id, t.id, t.name
             FROM form_tag_pivot p
             JOIN form_tags t ON t.id = p.tag_id
             WHERE p.form_id IN (' . implode(', ', $placeholders) . ')
             ORDER BY t.name ASC, t.id ASC',
            $params
        );

        $map = [];
        foreach ($rows as $r) {
            $fid = (int) $r['form_id'];
            $map[$fid][] = ['id' => (int) $r['id'], 'name' => (string) $r['name']];
        }
        return $map;
    }

    /**
     * Sincroniza las etiquetas de un formulario exclusivamente bajo `$ownerId`.
     *
     * @param array<int, string> $tagNames
     */
    public static function syncForForm(int $formId, int $ownerId, array $tagNames): void
    {
        $cleanNames = [];
        foreach ($tagNames as $raw) {
            $n = self::normalizeName((string) $raw);
            if ($n !== '' && !in_array(mb_strtolower($n, 'UTF-8'), array_map(static fn (string $x): string => mb_strtolower($x, 'UTF-8'), $cleanNames), true)) {
                $cleanNames[] = $n;
            }
        }
        // Tope razonable de 12 etiquetas por formulario
        $cleanNames = array_slice($cleanNames, 0, 12);

        $db = self::db();
        $db->transaccionar(static function () use ($db, $formId, $ownerId, $cleanNames): void {
            $db->execute('DELETE FROM form_tag_pivot WHERE form_id = :fid', ['fid' => $formId]);
            foreach ($cleanNames as $name) {
                $tagId = self::findOrCreate($ownerId, $name);
                if ($tagId !== null) {
                    $db->execute(
                        'INSERT IGNORE INTO form_tag_pivot (form_id, tag_id) VALUES (:fid, :tid)',
                        ['fid' => $formId, 'tid' => $tagId]
                    );
                }
            }
        });
        Form::bumpDashboardCache();
    }
}
