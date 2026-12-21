<?php
use App\Core\View;

/**
 * Lista de carpetas gestionables dentro de `#manageFoldersModal`.
 * Reutilizada en el render inicial y en las respuestas JSON de crear/actualizar/eliminar carpeta.
 *
 * Variables: `$folders`.
 */
$folders = is_array($folders ?? null) ? $folders : [];
?>
<?php if ($folders === []): ?>
    <p class="text-muted small text-center py-3 mb-0">Aún no tienes carpetas creadas.</p>
<?php else: ?>
    <div class="d-flex flex-column gap-2">
        <?php foreach ($folders as $fld): ?>
            <div class="gf-folder-manage-row d-flex flex-wrap align-items-center gap-2">
                <form method="post" action="/folders/<?= (int) $fld['id'] ?>/update" class="d-flex align-items-center gap-2 flex-grow-1 m-0" data-vf-dash-live="folder">
                    <?= \App\Core\Csrf::field() ?>
                    <span class="gf-folder-dot gf-folder-dot-<?= View::escape((string) ($fld['color'] ?? 'slate')) ?>" aria-hidden="true"></span>
                    <input type="text" name="name" value="<?= View::escape((string) $fld['name']) ?>" class="form-control form-control-sm" maxlength="80" required aria-label="Renombrar carpeta">
                    <select name="color" class="form-select form-select-sm gf-folder-color-select" aria-label="Color">
                        <?php foreach (['slate' => 'Gris', 'blue' => 'Azul', 'emerald' => 'Verde', 'amber' => 'Ámbar', 'rose' => 'Rosa', 'violet' => 'Violeta'] as $cKey => $cLabel): ?>
                            <option value="<?= $cKey ?>"<?= ((string) ($fld['color'] ?? 'slate')) === $cKey ? ' selected' : '' ?>><?= $cLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Guardar cambios" aria-label="Guardar cambios">
                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                    </button>
                </form>
                <form method="post" action="/folders/<?= (int) $fld['id'] ?>/delete" class="m-0"
                      data-vf-dash-live="folder"
                      data-confirm="¿Eliminar la carpeta «<?= View::escape((string) $fld['name']) ?>»? Los formularios que contiene no se eliminarán y quedarán sin carpeta."
                      data-confirm-ok="Eliminar carpeta">
                    <?= \App\Core\Csrf::field() ?>
                    <button type="submit" class="btn btn-sm gf-btn-danger-ghost" title="Eliminar carpeta" aria-label="Eliminar carpeta">
                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
