<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;

/**
 * Trazabilidad ligera de cambios de estructura en formularios publicados o con
 * respuestas (`form_change_log`, migración 0025).
 */
class FormChangeLog
{
    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    public static function record(
        int $formId,
        ?int $userId,
        int $schemaVersion,
        string $summary,
        bool $hadResponses
    ): int {
        $summary = trim($summary);
        if ($summary === '') {
            $summary = 'Estructura actualizada';
        }
        if (mb_strlen($summary, 'UTF-8') > 500) {
            $summary = mb_substr($summary, 0, 497, 'UTF-8') . '…';
        }

        $db = self::db();
        $validUserId = null;
        if ($userId !== null && $userId > 0) {
            $exists = $db->fetch('SELECT 1 AS ok FROM users WHERE id = :id', ['id' => $userId]);
            if ($exists !== null) {
                $validUserId = $userId;
            }
        }

        $db->execute(
            'INSERT INTO form_change_log (form_id, user_id, schema_version, summary, had_responses)
             VALUES (:form_id, :user_id, :schema_version, :summary, :had_responses)',
            [
                'form_id'        => $formId,
                'user_id'        => $validUserId,
                'schema_version' => max(1, $schemaVersion),
                'summary'        => $summary,
                'had_responses'  => $hadResponses ? 1 : 0,
            ]
        );

        return $db->lastInsertId();
    }

    /**
     * Últimos cambios registrados de un formulario, del más reciente al más antiguo.
     *
     * @return array<int, array{id:int,form_id:int,user_id:?int,user_name:?string,schema_version:int,summary:string,had_responses:int,created_at:string}>
     */
    public static function recentForForm(int $formId, int $limit = 15): array
    {
        $limit = max(1, min(100, $limit));
        return self::db()->fetchAll(
            "SELECT l.id, l.form_id, l.user_id, l.schema_version, l.summary, l.had_responses, l.created_at,
                    u.name AS user_name
             FROM form_change_log l
             LEFT JOIN users u ON u.id = l.user_id
             WHERE l.form_id = :fid
             ORDER BY l.id DESC
             LIMIT $limit",
            ['fid' => $formId]
        );
    }
}
