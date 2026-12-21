<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Compara la estructura viva de un formulario (`fields` en BD) contra el payload
 * entrante del builder para:
 *  1. Detectar cambios destructivos sobre preguntas existentes (eliminación,
 *     cambio de tipo o eliminación de opciones en preguntas de selección).
 *  2. Generar un resumen conciso de cambios para `form_change_log`.
 */
final class SchemaDiffService
{
    private const STRUCTURAL_TYPES = ['section', 'page'];
    private const LIST_OPTION_TYPES = ['radio', 'checkbox', 'select', 'ranking'];

    private const TYPE_LABELS = [
        'text'           => 'Texto',
        'textarea'       => 'Párrafo',
        'email'          => 'Email',
        'number'         => 'Número',
        'select'         => 'Desplegable',
        'radio'          => 'Opción única',
        'checkbox'       => 'Casillas',
        'date'           => 'Fecha',
        'scale'          => 'Escala',
        'url'            => 'URL',
        'tel'            => 'Teléfono',
        'time'           => 'Hora',
        'datetime-local' => 'Fecha y hora',
        'matrix'         => 'Matriz',
        'nps'            => 'NPS',
        'star'           => 'Estrellas',
        'range'          => 'Rango',
        'ranking'        => 'Ranking',
        'file'           => 'Archivo',
        'section'        => 'Sección',
        'page'           => 'Página',
    ];

    /**
     * @param array<int, array<string, mixed>> $existingFields Filas actuales de `Field::byForm()`
     * @param array<int, array<string, mixed>> $incomingItems  Array `fields` del payload JSON
     * @return array{
     *   breaking: array<int, array<string, mixed>>,
     *   has_breaking: bool,
     *   has_changes: bool,
     *   summary: string,
     *   counts: array{added:int,modified:int,deleted:int}
     * }
     */
    public static function analyze(array $existingFields, array $incomingItems): array
    {
        $existingById = [];
        foreach ($existingFields as $f) {
            if (isset($f['id'])) {
                $existingById[(int) $f['id']] = $f;
            }
        }

        $incomingById = [];
        $addedCount = 0;
        $modifiedCount = 0;
        $deletedCount = 0;
        $breaking = [];

        foreach ($incomingItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : 0;
            if ($id > 0 && isset($existingById[$id])) {
                $incomingById[$id] = $item;
            } else {
                $addedCount++;
            }
        }

        // 1. Preguntas existentes eliminadas
        foreach ($existingById as $id => $old) {
            if (isset($incomingById[$id])) {
                continue;
            }
            $deletedCount++;
            $oldType = (string) ($old['type'] ?? '');
            if (in_array($oldType, self::STRUCTURAL_TYPES, true)) {
                continue;
            }
            $label = self::displayLabel($old);
            $breaking[] = [
                'kind'     => 'field_deleted',
                'field_id' => $id,
                'label'    => $label,
                'detail'   => 'Se elimina la pregunta «' . $label . '» (' . self::typeLabel($oldType) . ')',
            ];
        }

        // 2. Cambios sobre campos existentes (tipo, opciones eliminadas, modificaciones)
        foreach ($incomingById as $id => $new) {
            $old = $existingById[$id];
            $oldType = (string) ($old['type'] ?? '');
            $newType = (string) ($new['type'] ?? '');
            $label = self::displayLabel($old);
            $isOldQuestion = !in_array($oldType, self::STRUCTURAL_TYPES, true);

            $oldOptions = self::decodeOptions($old['options'] ?? null);
            $newOptions = self::decodeOptions($new['options'] ?? null);

            $changed = false;
            if ($oldType !== $newType) {
                $changed = true;
                if ($isOldQuestion) {
                    $breaking[] = [
                        'kind'     => 'type_changed',
                        'field_id' => $id,
                        'label'    => $label,
                        'from'     => $oldType,
                        'to'       => $newType,
                        'detail'   => '«' . $label . '» cambia de tipo (' . self::typeLabel($oldType) . ' → ' . self::typeLabel($newType) . ')',
                    ];
                }
            } elseif ($isOldQuestion) {
                // Mismo tipo: comprobar eliminación de opciones en campos de selección
                $removed = self::removedOptions($oldType, $oldOptions, $newOptions);
                if ($removed !== []) {
                    $changed = true;
                    $preview = array_slice($removed, 0, 4);
                    $extra = count($removed) > 4 ? ' (+' . (count($removed) - 4) . ' más)' : '';
                    $breaking[] = [
                        'kind'     => 'options_removed',
                        'field_id' => $id,
                        'label'    => $label,
                        'removed'  => $removed,
                        'detail'   => 'Se eliminan opciones en «' . $label . '»: ' . implode(', ', $preview) . $extra,
                    ];
                }
            }

            if (!$changed && self::fieldContentChanged($old, $new, $oldOptions, $newOptions)) {
                $changed = true;
            }

            if ($changed) {
                $modifiedCount++;
            }
        }

        // Detectar reordenación si no hubo otros cambios de contenido
        $reordered = false;
        if ($addedCount === 0 && $deletedCount === 0 && $modifiedCount === 0) {
            $oldOrder = array_keys($existingById);
            $newOrder = array_keys($incomingById);
            if ($oldOrder !== $newOrder) {
                $reordered = true;
            }
        }

        $hasChanges = $addedCount > 0 || $deletedCount > 0 || $modifiedCount > 0 || $reordered;
        $summary = self::buildSummary($addedCount, $modifiedCount, $deletedCount, $reordered);

        return [
            'breaking'     => $breaking,
            'has_breaking' => $breaking !== [],
            'has_changes'  => $hasChanges,
            'summary'      => $summary,
            'counts'       => [
                'added'    => $addedCount,
                'modified' => $modifiedCount,
                'deleted'  => $deletedCount,
            ],
        ];
    }

    /**
     * @param mixed $raw
     * @return array<mixed>
     */
    private static function decodeOptions(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * @param array<mixed> $oldOpts
     * @param array<mixed> $newOpts
     * @return array<int, string>
     */
    private static function removedOptions(string $type, array $oldOpts, array $newOpts): array
    {
        if (in_array($type, self::LIST_OPTION_TYPES, true)) {
            $oldList = self::normalizeOptionList($oldOpts);
            $newSet = array_flip(self::normalizeOptionList($newOpts));
            $removed = [];
            foreach ($oldList as $opt) {
                if (!isset($newSet[$opt])) {
                    $removed[] = $opt;
                }
            }
            return $removed;
        }

        if ($type === 'matrix') {
            $removed = [];
            foreach (['rows' => 'fila', 'cols' => 'columna', 'columns' => 'columna'] as $key => $kind) {
                if (!isset($oldOpts[$key]) || !is_array($oldOpts[$key])) {
                    continue;
                }
                $oldItems = self::normalizeOptionList($oldOpts[$key]);
                $newRaw = $newOpts[$key] ?? ($key === 'cols' ? ($newOpts['columns'] ?? []) : ($key === 'columns' ? ($newOpts['cols'] ?? []) : []));
                $newSet = array_flip(self::normalizeOptionList(is_array($newRaw) ? $newRaw : []));
                foreach ($oldItems as $item) {
                    if (!isset($newSet[$item])) {
                        $removed[] = $kind . ' «' . $item . '»';
                    }
                }
            }
            return $removed;
        }

        return [];
    }

    /**
     * @param array<mixed> $list
     * @return array<int, string>
     */
    private static function normalizeOptionList(array $list): array
    {
        $out = [];
        foreach ($list as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $s = trim((string) $item);
            if ($s !== '') {
                $out[] = $s;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @param array<mixed> $oldOptions
     * @param array<mixed> $newOptions
     */
    private static function fieldContentChanged(array $old, array $new, array $oldOptions, array $newOptions): bool
    {
        if (trim((string) ($old['label'] ?? '')) !== trim((string) ($new['label'] ?? ''))) {
            return true;
        }
        if (trim((string) ($old['placeholder'] ?? '')) !== trim((string) ($new['placeholder'] ?? ''))) {
            return true;
        }
        if (trim((string) ($old['help_text'] ?? '')) !== trim((string) ($new['help_text'] ?? ''))) {
            return true;
        }
        if ((bool) ($old['is_required'] ?? false) !== (bool) ($new['is_required'] ?? false)) {
            return true;
        }
        if ((bool) ($old['is_pii'] ?? false) !== (bool) ($new['is_pii'] ?? false)) {
            return true;
        }
        if (json_encode($oldOptions) !== json_encode($newOptions)) {
            return true;
        }
        return false;
    }

    /** @param array<string, mixed> $field */
    private static function displayLabel(array $field): string
    {
        $label = trim((string) ($field['label'] ?? ''));
        return $label !== '' ? $label : 'Pregunta sin título';
    }

    private static function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? $type;
    }

    private static function buildSummary(int $added, int $modified, int $deleted, bool $reordered): string
    {
        $parts = [];
        if ($added > 0) {
            $parts[] = $added === 1 ? '1 elemento agregado' : $added . ' elementos agregados';
        }
        if ($modified > 0) {
            $parts[] = $modified === 1 ? '1 elemento modificado' : $modified . ' elementos modificados';
        }
        if ($deleted > 0) {
            $parts[] = $deleted === 1 ? '1 elemento eliminado' : $deleted . ' elementos eliminados';
        }
        if ($parts === [] && $reordered) {
            $parts[] = 'Orden de elementos actualizado';
        }
        return $parts === [] ? 'Estructura guardada' : implode(', ', $parts);
    }
}
