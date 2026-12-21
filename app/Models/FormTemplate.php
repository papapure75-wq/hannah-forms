<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

/**
 * Plantillas reutilizables guardadas por usuarios (`form_templates`).
 *
 * Dos alcances:
 * - `personal`: solo visible y usable por su dueño (`owner_id`).
 * - `global`:   visible y usable por cualquier usuario autenticado de la instancia
 *               (solo un administrador puede crear plantillas globales).
 */
final class FormTemplate
{
    public const SCOPE_PERSONAL = 'personal';
    public const SCOPE_GLOBAL   = 'global';

    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    /**
     * Lista las plantillas visibles para `$userId` (sus personales + globales).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForUser(int $userId, bool $isAdmin = false): array
    {
        try {
            $rows = self::db()->fetchAll(
                "SELECT t.*, u.name AS owner_name
                 FROM form_templates t
                 LEFT JOIN users u ON u.id = t.owner_id
                 WHERE t.owner_id = :uid OR t.scope = 'global'
                 ORDER BY t.created_at DESC, t.id DESC",
                ['uid' => $userId]
            );
        } catch (\Throwable $e) {
            // Degradación segura si la migración aún no se aplicó.
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $schema = json_decode((string) ($row['schema_json'] ?? ''), true);
            $fields = is_array($schema['fields'] ?? null) ? $schema['fields'] : [];
            $sections = 0;
            $types = [];
            foreach ($fields as $f) {
                if (!is_array($f)) {
                    continue;
                }
                $type = (string) ($f['type'] ?? '');
                if ($type === 'section') {
                    $sections++;
                } elseif ($type !== '' && $type !== 'page' && !in_array($type, $types, true) && count($types) < 6) {
                    $types[] = $type;
                }
            }

            $id = (int) $row['id'];
            $ownerId = (int) $row['owner_id'];
            $out[] = [
                'id'          => $id,
                'key'         => 'user:' . $id,
                'owner_id'    => $ownerId,
                'owner_name'  => (string) ($row['owner_name'] ?? ''),
                'scope'       => (string) ($row['scope'] ?? self::SCOPE_PERSONAL),
                'name'        => (string) ($row['name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'category'    => (string) ($row['category'] ?? ''),
                'icon'        => (string) ($row['icon'] ?? ''),
                'questions'   => (int) ($row['questions_count'] ?? 0),
                'sections'    => $sections,
                'types'       => $types,
                'can_delete'  => $isAdmin || $ownerId === $userId,
                'created_at'  => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = self::db()->fetch('SELECT * FROM form_templates WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }

    /**
     * Devuelve la plantilla solo si `$userId` puede verla/usarla (es suya o global).
     *
     * @return array<string, mixed>|null
     */
    public static function findVisibleFor(int $id, int $userId): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = self::db()->fetch(
            "SELECT * FROM form_templates WHERE id = :id AND (owner_id = :uid OR scope = 'global')",
            ['id' => $id, 'uid' => $userId]
        );
        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $schema payload declarativo (`TemplateService::exportPayload`)
     */
    public static function create(
        int $ownerId,
        string $scope,
        string $name,
        string $description,
        array $schema,
        int $questionsCount,
        ?string $category = null,
        ?string $icon = null
    ): int {
        $scope = $scope === self::SCOPE_GLOBAL ? self::SCOPE_GLOBAL : self::SCOPE_PERSONAL;
        $json = json_encode($schema, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('No se pudo serializar la estructura de la plantilla.');
        }

        self::db()->execute(
            'INSERT INTO form_templates (owner_id, scope, name, description, category, icon, schema_json, questions_count)
             VALUES (:owner_id, :scope, :name, :description, :category, :icon, :schema_json, :questions_count)',
            [
                'owner_id'        => $ownerId,
                'scope'           => $scope,
                'name'            => mb_substr(trim($name), 0, 190),
                'description'     => trim($description) !== '' ? trim($description) : null,
                'category'        => ($category !== null && trim($category) !== '') ? mb_substr(trim($category), 0, 80) : null,
                'icon'            => ($icon !== null && trim($icon) !== '') ? mb_substr(trim($icon), 0, 60) : null,
                'schema_json'     => $json,
                'questions_count' => max(0, $questionsCount),
            ]
        );

        return (int) self::db()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        self::db()->execute('DELETE FROM form_templates WHERE id = :id', ['id' => $id]);
    }

    /** @param array<string, mixed> $template */
    public static function canManage(array $template, int $userId, bool $isAdmin): bool
    {
        return $isAdmin || (int) ($template['owner_id'] ?? 0) === $userId;
    }
}
