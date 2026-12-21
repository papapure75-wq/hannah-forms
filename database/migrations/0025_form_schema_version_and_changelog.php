<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Migración 0025: versionado ligero de estructura (`forms.schema_version`,
 * `forms.schema_updated_at`) y tabla de trazabilidad `form_change_log`.
 */
return static function (Database $db): void {
    $colVersion = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND COLUMN_NAME = 'schema_version'"
    );
    if (((int) ($colVersion['c'] ?? 0)) === 0) {
        $db->query(
            "ALTER TABLE forms
                ADD COLUMN schema_version INT UNSIGNED NOT NULL DEFAULT 1
                    COMMENT 'Versión incremental de la estructura del formulario'"
        );
        echo "  [DDL] forms.schema_version añadida\n";
    }

    $colUpdated = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND COLUMN_NAME = 'schema_updated_at'"
    );
    if (((int) ($colUpdated['c'] ?? 0)) === 0) {
        $db->query(
            "ALTER TABLE forms
                ADD COLUMN schema_updated_at DATETIME NULL DEFAULT NULL
                    COMMENT 'Instante UTC del último cambio de estructura versionado'"
        );
        echo "  [DDL] forms.schema_updated_at añadida\n";
    }

    $tbl = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_change_log'"
    );
    if (((int) ($tbl['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_change_log (
                id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                form_id        INT UNSIGNED NOT NULL,
                user_id        INT UNSIGNED NULL DEFAULT NULL,
                schema_version INT UNSIGNED NOT NULL,
                summary        VARCHAR(500) NOT NULL,
                had_responses  TINYINT(1) NOT NULL DEFAULT 0,
                created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_form_change_log_form_created (form_id, created_at, id),
                CONSTRAINT fk_form_change_log_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
                CONSTRAINT fk_form_change_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_change_log creada\n";
    }
};
