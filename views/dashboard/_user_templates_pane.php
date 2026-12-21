<?php
use App\Core\View;

/**
 * Contenido de la pestaña «Mis plantillas» dentro de `#newFormModal`.
 * Reutilizado en el render inicial y en las respuestas JSON de guardar/eliminar plantilla.
 *
 * Variables: `$userTemplates`.
 */
$userTemplates = is_array($userTemplates ?? null) ? $userTemplates : [];
$vfTypeIcon = [
    'text' => 'fa-i-cursor', 'textarea' => 'fa-align-left', 'email' => 'fa-envelope',
    'number' => 'fa-hashtag', 'date' => 'fa-calendar', 'time' => 'fa-clock',
    'datetime-local' => 'fa-calendar-check', 'select' => 'fa-caret-down',
    'radio' => 'fa-circle-dot', 'checkbox' => 'fa-square-check',
    'url' => 'fa-link', 'tel' => 'fa-phone', 'scale' => 'fa-star',
    'range' => 'fa-sliders', 'nps' => 'fa-chart-column',
    'star' => 'fa-star-half-stroke', 'matrix' => 'fa-table',
    'ranking' => 'fa-list-ol', 'file' => 'fa-paperclip',
];
?>
<?php if ($userTemplates === []): ?>
    <div class="gf-tpl-empty-mine mb-3">
        <span class="gf-tpl-empty-icon" aria-hidden="true"><i class="fa-solid fa-bookmark"></i></span>
        <div class="fw-semibold small mb-1">Aún no tienes plantillas propias</div>
        <p class="text-muted small mb-0">Guarda cualquier formulario desde su menú <strong>⋮ → Guardar como plantilla</strong> para reutilizar su estructura en un clic.</p>
    </div>
<?php else: ?>
    <div class="app-tpl-grid mb-3">
        <?php foreach ($userTemplates as $uTpl):
            $uTipos = is_array($uTpl['types'] ?? null) ? $uTpl['types'] : [];
            $uIsGlobal = ($uTpl['scope'] ?? '') === 'global';
            $uKey = (string) ($uTpl['key'] ?? ('user:' . (int) $uTpl['id']));
        ?>
            <div class="gf-tpl-user-wrap">
                <label class="app-tpl-card gf-tpl-user-card">
                    <input class="visually-hidden" type="radio" name="template" value="<?= View::escape($uKey) ?>">
                    <span class="app-tpl-cover gf-tpl-user-cover">
                        <i class="fa-solid <?= View::escape($vfTypeIcon[(string) ($uTipos[0] ?? '')] ?? 'fa-bookmark') ?>"></i>
                        <span class="gf-tpl-scope-badge <?= $uIsGlobal ? 'is-global' : 'is-personal' ?>">
                            <?= $uIsGlobal ? 'Global' : 'Personal' ?>
                        </span>
                    </span>
                    <span class="app-tpl-body">
                        <span class="app-tpl-name"><?= View::escape((string) $uTpl['name']) ?></span>
                        <?php if (!empty($uTpl['description'])): ?>
                            <span class="app-tpl-desc"><?= View::escape((string) $uTpl['description']) ?></span>
                        <?php endif; ?>
                        <span class="app-tpl-q">
                            <?= (int) $uTpl['questions'] ?> pregunta<?= (int) $uTpl['questions'] === 1 ? '' : 's' ?><?php if ((int) ($uTpl['sections'] ?? 0) > 0): ?> · <?= (int) $uTpl['sections'] ?> <?= (int) $uTpl['sections'] === 1 ? 'sección' : 'secciones' ?><?php endif; ?>
                        </span>
                    </span>
                </label>
                <?php if (!empty($uTpl['can_delete'])): ?>
                <button type="button"
                        class="gf-tpl-delete-btn"
                        data-vf-delete-template="/templates/<?= (int) $uTpl['id'] ?>/delete"
                        data-vf-template-name="<?= View::escape((string) $uTpl['name']) ?>"
                        title="Eliminar plantilla"
                        aria-label="Eliminar plantilla <?= View::escape((string) $uTpl['name']) ?>">
                    <i class="fa-solid fa-trash" aria-hidden="true"></i>
                </button>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
