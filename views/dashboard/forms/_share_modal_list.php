<?php
use App\Core\View;

/**
 * Lista de accesos compartidos dentro de `#shareFormModal`.
 * Reutilizada en el render inicial y en las respuestas JSON de añadir/cambiar/revocar acceso.
 *
 * Variables: `$form`, `$shares`.
 */
$shares = is_array($shares ?? null) ? $shares : [];
$formId = (int) ($form['id'] ?? 0);
?>
<h6 class="small fw-bold text-uppercase text-muted mb-2">Accesos actuales (<?= count($shares) ?>)</h6>
<?php if ($shares === []): ?>
    <p class="text-muted small py-3 text-center mb-0">Este formulario aún no está compartido con nadie.</p>
<?php else: ?>
    <div class="d-flex flex-column gap-2">
        <?php foreach ($shares as $sh):
            $isGroup = !empty($sh['group_id']);
            $shLabel = $isGroup ? (string) ($sh['group_name'] ?? 'Grupo') : (string) ($sh['user_name'] ?? 'Usuario');
            $shSub = $isGroup ? 'Grupo de roles' : (string) ($sh['user_email'] ?? '');
            $nextLevel = ((string) $sh['access_level']) === 'editor' ? 'viewer' : 'editor';
            $nextLabel = $nextLevel === 'editor' ? 'Cambiar a Editor' : 'Cambiar a Lector';
        ?>
            <div class="gf-share-row d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="gf-share-avatar">
                        <i class="fa-solid <?= $isGroup ? 'fa-users' : 'fa-user' ?>" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="small fw-semibold text-truncate"><?= View::escape($shLabel) ?></div>
                        <div class="text-muted small text-truncate"><?= View::escape($shSub) ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="gf-shared-badge gf-shared-<?= View::escape((string) $sh['access_level']) ?>">
                        <?= ((string) $sh['access_level']) === 'editor' ? 'Editor' : 'Lector' ?>
                    </span>
                    <form method="post" action="/forms/<?= $formId ?>/shares/update" class="m-0" data-vf-live-share>
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="share_id" value="<?= (int) $sh['id'] ?>">
                        <input type="hidden" name="access_level" value="<?= $nextLevel ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $nextLabel ?></button>
                    </form>
                    <form method="post" action="/forms/<?= $formId ?>/shares/revoke" class="m-0"
                          data-vf-live-share
                          data-confirm="¿Revocar el acceso compartido de «<?= View::escape($shLabel) ?>» a este formulario?"
                          data-confirm-ok="Revocar acceso">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="share_id" value="<?= (int) $sh['id'] ?>">
                        <button type="submit" class="btn btn-sm gf-btn-danger-ghost" title="Revocar acceso" aria-label="Revocar acceso">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
