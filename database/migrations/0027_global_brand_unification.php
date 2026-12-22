<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Migración 0027 — Unificación de marca global de la instancia.
 *
 * Antes, la marca se guardaba con prefijo por cuenta (`u{id}:instance_*`).
 * Al unificar la identidad visual bajo control exclusivo del administrador
 * (`instance_*`), esta migración copia de forma idempotente la marca configurada
 * en la cuenta del administrador activo hacia las claves globales siempre que
 * no exista ya una clave global guardada.
 */
return static function (Database $db): void {
    $admin = $db->fetch(
        'SELECT u.id
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE r.name = :rol AND u.is_active = 1
         ORDER BY u.id ASC
         LIMIT 1',
        ['rol' => 'admin']
    );

    if ($admin !== null) {
        $adminId = (int) $admin['id'];
        $brandKeys = [
            'instance_name',
            'instance_color',
            'instance_color_grad_start',
            'instance_color_grad_end',
            'instance_color_bg',
            'instance_color_text',
            'instance_logo',
            'instance_favicon',
        ];

        foreach ($brandKeys as $baseKey) {
            $globalRow = $db->fetch(
                'SELECT key_name FROM app_settings WHERE key_name = :k LIMIT 1',
                ['k' => $baseKey]
            );
            if ($globalRow !== null) {
                continue;
            }

            $userRow = $db->fetch(
                'SELECT value FROM app_settings WHERE key_name = :k LIMIT 1',
                ['k' => 'u' . $adminId . ':' . $baseKey]
            );
            if ($userRow !== null && $userRow['value'] !== null && trim((string) $userRow['value']) !== '') {
                $db->query(
                    'INSERT IGNORE INTO app_settings (key_name, value) VALUES (:k, :v)',
                    ['k' => $baseKey, 'v' => (string) $userRow['value']]
                );
            }
        }
    }

    // Garantizar que no quede un interruptor de registro público activo en BD.
    $db->query(
        "DELETE FROM app_settings WHERE key_name = 'registration_enabled'"
    );
};
