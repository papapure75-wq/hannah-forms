<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Migración 0024: papelera de reciclaje (soft delete) para `forms`.
 *
 * Añade `deleted_at` (DATETIME NULL, indexado) y `deleted_by` (INT UNSIGNED
 * NULL, FK a `users.id` ON DELETE SET NULL). Las respuestas y adjuntos se
 * conservan intactos mientras el formulario está en la papelera y solo se
 * purgan al eliminarlo definitivamente.
 */
return static function (Database $db): void {
    $colDeletedAt = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND COLUMN_NAME = 'deleted_at'"
    );
    if (((int) ($colDeletedAt['c'] ?? 0)) === 0) {
        $db->query(
            "ALTER TABLE forms
                ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL
                    COMMENT 'Instante UTC en que se movió a la papelera; NULL = activo'"
        );
        echo "  [DDL] forms.deleted_at añadida\n";
    }

    $colDeletedBy = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND COLUMN_NAME = 'deleted_by'"
    );
    if (((int) ($colDeletedBy['c'] ?? 0)) === 0) {
        $db->query(
            "ALTER TABLE forms
                ADD COLUMN deleted_by INT UNSIGNED NULL DEFAULT NULL
                    COMMENT 'Usuario que movió el formulario a la papelera'"
        );
        echo "  [DDL] forms.deleted_by añadida\n";
    }

    $idx = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND INDEX_NAME = 'idx_forms_deleted_at'"
    );
    if (((int) ($idx['c'] ?? 0)) === 0) {
        $db->query('CREATE INDEX idx_forms_deleted_at ON forms (deleted_at)');
        echo "  [DDL] idx_forms_deleted_at creado\n";
    }

    $fk = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms'
           AND CONSTRAINT_NAME = 'fk_forms_deleted_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
    );
    if (((int) ($fk['c'] ?? 0)) === 0) {
        $db->query(
            'ALTER TABLE forms
                ADD CONSTRAINT fk_forms_deleted_by
                FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL'
        );
        echo "  [DDL] fk_forms_deleted_by creada\n";
    }
};
