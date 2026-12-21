<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Migración 0026: organización por carpetas (`form_folders`, `forms.folder_id`),
 * etiquetas (`form_tags`, `form_tag_pivot`) y propiedad compartida por usuario
 * o grupo de roles (`form_shares`).
 */
return static function (Database $db): void {
    // 1. form_folders
    $tblFolders = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_folders'"
    );
    if (((int) ($tblFolders['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_folders (
                id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                owner_id   INT UNSIGNED NOT NULL,
                name       VARCHAR(80) NOT NULL,
                color      VARCHAR(20) NOT NULL DEFAULT 'slate',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_form_folders_owner_name (owner_id, name),
                CONSTRAINT fk_form_folders_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_folders creada\n";
    }

    // 2. forms.folder_id + índice + FK
    $colFolder = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND COLUMN_NAME = 'folder_id'"
    );
    if (((int) ($colFolder['c'] ?? 0)) === 0) {
        $db->query(
            "ALTER TABLE forms
                ADD COLUMN folder_id INT UNSIGNED NULL DEFAULT NULL
                    COMMENT 'Carpeta del propietario a la que pertenece el formulario'"
        );
        echo "  [DDL] forms.folder_id añadida\n";
    }

    $idxFolder = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms' AND INDEX_NAME = 'idx_forms_folder_id'"
    );
    if (((int) ($idxFolder['c'] ?? 0)) === 0) {
        $db->query('CREATE INDEX idx_forms_folder_id ON forms (folder_id)');
        echo "  [DDL] idx_forms_folder_id creado\n";
    }

    $fkFolder = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forms'
           AND CONSTRAINT_NAME = 'fk_forms_folder' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
    );
    if (((int) ($fkFolder['c'] ?? 0)) === 0) {
        $db->query(
            'ALTER TABLE forms
                ADD CONSTRAINT fk_forms_folder
                FOREIGN KEY (folder_id) REFERENCES form_folders(id) ON DELETE SET NULL'
        );
        echo "  [DDL] fk_forms_folder creada\n";
    }

    // 3. form_tags
    $tblTags = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_tags'"
    );
    if (((int) ($tblTags['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_tags (
                id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                owner_id   INT UNSIGNED NOT NULL,
                name       VARCHAR(50) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_form_tags_owner_name (owner_id, name),
                CONSTRAINT fk_form_tags_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_tags creada\n";
    }

    // 4. form_tag_pivot
    $tblPivot = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_tag_pivot'"
    );
    if (((int) ($tblPivot['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_tag_pivot (
                form_id INT UNSIGNED NOT NULL,
                tag_id  INT UNSIGNED NOT NULL,
                PRIMARY KEY (form_id, tag_id),
                KEY idx_ftp_tag (tag_id),
                CONSTRAINT fk_ftp_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
                CONSTRAINT fk_ftp_tag  FOREIGN KEY (tag_id)  REFERENCES form_tags(id) ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_tag_pivot creada\n";
    }

    // 5. form_shares
    $tblShares = $db->fetch(
        "SELECT COUNT(*) AS c FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'form_shares'"
    );
    if (((int) ($tblShares['c'] ?? 0)) === 0) {
        $db->query(
            "CREATE TABLE form_shares (
                id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                form_id      INT UNSIGNED NOT NULL,
                user_id      INT UNSIGNED NULL DEFAULT NULL,
                group_id     INT UNSIGNED NULL DEFAULT NULL,
                access_level ENUM('viewer','editor') NOT NULL DEFAULT 'viewer',
                shared_by    INT UNSIGNED NULL DEFAULT NULL,
                created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_form_shares_form_user (form_id, user_id),
                UNIQUE KEY uq_form_shares_form_group (form_id, group_id),
                KEY idx_form_shares_user (user_id),
                KEY idx_form_shares_group (group_id),
                CONSTRAINT chk_form_shares_target CHECK (
                    (user_id IS NOT NULL AND group_id IS NULL)
                    OR (user_id IS NULL AND group_id IS NOT NULL)
                ),
                CONSTRAINT fk_form_shares_form  FOREIGN KEY (form_id)   REFERENCES forms(id) ON DELETE CASCADE,
                CONSTRAINT fk_form_shares_user  FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_form_shares_group FOREIGN KEY (group_id)  REFERENCES role_groups(id) ON DELETE CASCADE,
                CONSTRAINT fk_form_shares_by    FOREIGN KEY (shared_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB"
        );
        echo "  [DDL] form_shares creada\n";
    }
};
