<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Models\Field;
use App\Models\Form;

/**
 * Clonado completo y transaccional de formularios.
 *
 * Copia estructura (secciones, saltos de página, preguntas, opciones,
 * validaciones, marca PII, `show_header` y configuración), remapea todos los
 * IDs de `parent_id` y de las reglas de lógica condicional (`logic.rules`) a
 * los nuevos IDs recién insertados, genera un slug único y deja la copia en
 * `draft`. Nunca copia respuestas, adjuntos, padrón ni allowlist.
 */
final class FormCloneService
{
    /**
     * Clona el formulario `$sourceFormId`.
     *
     * @param int         $sourceFormId ID del formulario origen
     * @param int|null    $newOwnerId   Propietario de la copia (null = conserva el del origen)
     * @param string|null $titlePrefix  Prefijo del título (ej. 'Copia de '); null = sufijo legacy ' (copia)'
     * @return int ID del nuevo formulario clonado
     */
    public static function clone(int $sourceFormId, ?int $newOwnerId = null, ?string $titlePrefix = null): int
    {
        $form = Form::find($sourceFormId);
        if ($form === null) {
            throw new \RuntimeException('Formulario no encontrado para duplicar.');
        }

        $baseTitle = trim((string) ($form['title'] ?? ''));
        if ($baseTitle === '') {
            $baseTitle = 'Formulario sin título';
        }

        if ($titlePrefix !== null) {
            $copyTitle = $titlePrefix . mb_substr($baseTitle, 0, max(1, 190 - mb_strlen($titlePrefix)));
        } else {
            $suffix = ' (copia)';
            $copyTitle = mb_substr($baseTitle, 0, max(1, 190 - mb_strlen($suffix))) . $suffix;
        }

        $slug = Form::uniqueSlug($copyTitle);
        $ownerId = ($newOwnerId !== null && $newOwnerId > 0) ? $newOwnerId : (int) $form['user_id'];
        $settings = Form::settingsFrom($form);

        $db = Database::getInstance(Config::db());
        $db->beginTransaction();
        try {
            $db->execute(
                'INSERT INTO forms (user_id, title, description, slug, status, settings)
                 VALUES (:user_id, :title, :description, :slug, :status, :settings)',
                [
                    'user_id'     => $ownerId,
                    'title'       => $copyTitle,
                    'description' => (string) ($form['description'] ?? ''),
                    'slug'        => $slug,
                    'status'      => 'draft',
                    'settings'    => json_encode($settings, JSON_UNESCAPED_UNICODE),
                ]
            );
            $newId = (int) $db->lastInsertId();

            $idMap = [];
            $pendingLogic = [];

            foreach ((array) ($form['fields'] ?? []) as $field) {
                $oldFieldId = (int) ($field['id'] ?? 0);
                $oldParent = $field['parent_id'] ?? null;
                $parentId = ($oldParent !== null && $oldParent !== '')
                    ? ($idMap[(int) $oldParent] ?? null)
                    : null;

                $newFieldId = Field::create(
                    $newId,
                    (string) ($field['type'] ?? 'text'),
                    (string) ($field['label'] ?? ''),
                    (string) ($field['placeholder'] ?? ''),
                    (string) ($field['help_text'] ?? ''),
                    (bool) ($field['is_required'] ?? false),
                    (array) ($field['options'] ?? []),
                    (array) ($field['validations'] ?? []),
                    (int) ($field['position'] ?? 0),
                    $parentId,
                    null,
                    (int) ($field['is_pii'] ?? 0) === 1
                );

                if (array_key_exists('show_header', $field) && (int) $field['show_header'] === 0) {
                    $db->execute(
                        'UPDATE fields SET show_header = 0 WHERE id = :id',
                        ['id' => $newFieldId]
                    );
                }

                $idMap[$oldFieldId] = $newFieldId;

                if (is_array($field['logic'] ?? null) && !empty($field['logic']['rules']) && is_array($field['logic']['rules'])) {
                    $pendingLogic[$newFieldId] = $field['logic'];
                }
            }

            // Remapeo de lógica condicional: cada `field_id` de cada regla pasa
            // del ID del formulario origen al nuevo ID clonado.
            foreach ($pendingLogic as $newFieldId => $logic) {
                $remapped = self::remapLogic($logic, $idMap, $newFieldId);
                if ($remapped !== null) {
                    Field::setLogic($newFieldId, $remapped);
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        Form::bumpDashboardCache();
        return $newId;
    }

    /**
     * Remapea los `field_id` de un bloque de lógica usando `$idMap`.
     *
     * @param array<string, mixed> $logic
     * @param array<int, int>      $idMap old_id => new_id
     * @return array<string, mixed>|null
     */
    private static function remapLogic(array $logic, array $idMap, int $selfNewId): ?array
    {
        $operator = in_array($logic['operator'] ?? 'all', ['all', 'any'], true)
            ? (string) $logic['operator']
            : 'all';

        $rules = [];
        foreach ((array) ($logic['rules'] ?? []) as $rule) {
            if (!is_array($rule) || !isset($rule['op'])) {
                continue;
            }
            $oldRef = (int) ($rule['field_id'] ?? 0);
            if ($oldRef <= 0 || !isset($idMap[$oldRef])) {
                continue;
            }
            $newRef = $idMap[$oldRef];
            if ($newRef === $selfNewId) {
                continue;
            }
            $rules[] = [
                'field_id' => $newRef,
                'op'       => (string) $rule['op'],
                'value'    => (string) ($rule['value'] ?? ''),
            ];
        }

        return $rules === [] ? null : ['operator' => $operator, 'rules' => $rules];
    }
}
