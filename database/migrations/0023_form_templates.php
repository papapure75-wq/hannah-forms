<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Migración 0023: tabla `form_templates` para plantillas propias (personales y
 * globales de la instancia).
 *
 * Las 6 plantillas base en `database/templates/*.json` permanecen intactas;
 * esta tabla guarda únicamente las plantillas creadas por usuarios desde sus
 * formularios existentes.
 */
return static function (Database $db): void {
    $existe = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_templates'"
    );
    if (((int) ($existe['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_templates (
                id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                owner_id        INT UNSIGNED NOT NULL,
                scope           ENUM('personal','global') NOT NULL DEFAULT 'personal',
                name            VARCHAR(190) NOT NULL,
                description     TEXT DEFAULT NULL,
                category        VARCHAR(80) DEFAULT NULL,
                icon            VARCHAR(60) DEFAULT NULL,
                schema_json     LONGTEXT NOT NULL,
                questions_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_form_templates_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
                KEY idx_form_templates_owner_scope (owner_id, scope),
                KEY idx_form_templates_scope_name (scope, name)
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_templates creada\n";
    }
};
