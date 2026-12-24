<?php
use App\Core\View;

/**
 * Tarjeta individual de formulario activo en `/dashboard` (`#dashGrid`).
 * Reutilizada tanto en el render inicial como en la respuesta JSON de duplicar.
 *
 * Variables: `$form`, `$user`, `$tagsByForm`, `$sharesByForm`, `$activity`, `$canCreate`, `$canReview`.
 */
$subCount = (int) ($form['submissions_count'] ?? 0);
$lastAt = (string) ($form['last_submission_at'] ?? '');
$lastText = $lastAt === '' ? 'Sin respuestas aún' : View::relative($lastAt);
$publicUrl = '/e/' . $form['slug'];
$fid = (int) $form['id'];
$isOwner = (int) $form['user_id'] === (int) $user['id'];
$shareLvl = !$isOwner ? (($sharesByForm ?? [])[$fid] ?? null) : null;
$cardCanEdit = \App\Core\Access::canEdit((int) $form['user_id'], $fid);
$cardCanDelete = \App\Core\Access::canDelete((int) $form['user_id'], $fid);
$cardFolder = trim((string) ($form['folder_name'] ?? ''));
$cardFolderColor = (string) ($form['folder_color'] ?? 'slate');
$cardTags = array_slice(($tagsByForm ?? [])[$fid] ?? [], 0, 3);
?>
<div class="col-md-6 col-xl-4 app-dash-card-col paginate-item"
     data-vf-form-card="<?= $fid ?>"
     data-status="<?= View::escape($form['status']) ?>"
     data-title="<?= View::escape(mb_strtolower($form['title'] . ' ' . ($form['description'] ?? ''))) ?>"
     data-subs="<?= $subCount ?>"
     data-updated="<?= View::timestamp($form['updated_at']) ?>"
     data-activity="<?= $lastAt === '' ? 0 : View::timestamp($lastAt) ?>">
    <div class="card border-0 shadow-sm app-form-card h-100 app-dash-card">
        <div class="card-body d-flex flex-column">
            <div class="d-flex align-items-start justify-content-between mb-2">
                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span class="app-status app-status-<?= View::escape($form['status']) ?>">
                        <?= View::escape(\App\Models\Form::statusLabel((string) $form['status'])) ?>
                    </span>
                    <?php if ($shareLvl !== null): ?>
                        <span class="gf-shared-badge gf-shared-<?= View::escape($shareLvl) ?>">
                            <i class="fa-solid fa-user-group me-1" aria-hidden="true"></i>Compartido · <?= $shareLvl === 'editor' ? 'Editor' : 'Lector' ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="app-sub-count small text-muted d-none d-sm-inline">
                        <i class="fa-solid fa-file-lines me-1"></i><?= $subCount ?>
                    </span>
                    <div class="dropdown app-dash-dd">
                        <button class="btn btn-sm btn-light app-dd-btn" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-label="Más acciones">
                            <i class="fa-solid fa-ellipsis-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 app-dash-menu">
                            <li><a class="dropdown-item" href="#" data-role="copy" data-url="<?= View::escape($publicUrl) ?>"><i class="fa-solid fa-link me-2 text-muted"></i>Copiar enlace</a></li>
                            <li><a class="dropdown-item" href="<?= $publicUrl ?>" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square me-2 text-muted"></i>Abrir público</a></li>
                            <?php if ($cardCanEdit && ($canCreate ?? \App\Core\Auth::can('forms.create'))): ?>
                            <li>
                                <form method="post" action="/forms/<?= $fid ?>/duplicate" class="m-0" data-vf-dash-live="duplicate">
                                    <?= \App\Core\Csrf::field() ?>
                                    <button type="submit" class="dropdown-item"><i class="fa-solid fa-clone me-2 text-muted"></i>Duplicar</button>
                                </form>
                            </li>
                            <?php endif; ?>
                            <?php if ($cardCanEdit): ?>
                            <li>
                                <button type="button" class="dropdown-item"
                                        data-vf-save-template
                                        data-form-id="<?= $fid ?>"
                                        data-form-title="<?= View::escape((string) $form['title']) ?>"
                                        data-form-desc="<?= View::escape((string) ($form['description'] ?? '')) ?>"
                                        data-bs-toggle="modal" data-bs-target="#saveTemplateModal">
                                    <i class="fa-solid fa-bookmark me-2 text-muted"></i>Guardar como plantilla
                                </button>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <?php $needsReview = \App\Services\ReviewPolicy::requiredFor($form); ?>
                            <?php if (in_array($form['status'], ['draft', 'closed', 'approved'], true)): ?>
                                <?php if ($form['status'] === 'draft' && $needsReview): ?>
                                    <li>
                                        <form method="post" action="/forms/<?= $fid ?>/review/send" class="m-0">
                                            <?= \App\Core\Csrf::field() ?>
                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-paper-plane me-2 text-info"></i>Enviar a revisión</button>
                                        </form>
                                    </li>
                                <?php else: ?>
                                    <?php $accion = $form['status'] === 'closed' ? 'Reabrir' : 'Publicar'; ?>
                                    <li>
                                        <form method="post" action="/forms/<?= $fid ?>/publish" class="m-0"
                                              data-confirm="¿<?= $form['status'] === 'closed' ? 'Reabrir este formulario? Volverá a aceptar respuestas con el mismo enlace.' : 'Publicar este formulario? Quedará disponible para cualquiera que tenga el enlace.' ?>"
                                              data-confirm-ok="<?= $accion ?>" data-confirm-tone="primary">
                                            <?= \App\Core\Csrf::field() ?>
                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-globe me-2 text-success"></i><?= $accion ?></button>
                                        </form>
                                    </li>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($form['status'] === 'in_review' && ($canReview ?? false)): ?>
                                <li>
                                    <form method="post" action="/forms/<?= $fid ?>/review/approve" class="m-0"
                                          data-confirm="¿Aprobar este formulario? Quedará listo para publicar; su propietario decidirá cuándo sale al público."
                                          data-confirm-ok="Aprobar" data-confirm-tone="primary">
                                        <?= \App\Core\Csrf::field() ?>
                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-check me-2 text-success"></i>Aprobar</button>
                                    </form>
                                </li>
                                <li>
                                    <form method="post" action="/forms/<?= $fid ?>/review/return" class="m-0" data-confirm="¿Devolver este formulario al dueño como borrador? No se publicará."
                                    data-confirm-ok="Devolver" data-confirm-tone="primary" data-confirm-reason>
                                        <?= \App\Core\Csrf::field() ?>
                                        <input type="hidden" name="reason" value="">
                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-rotate-left me-2 text-warning"></i>Devolver a borrador</button>
                                    </form>
                                </li>
                            <?php endif; ?>
                            <?php if ($form['status'] === 'published'): ?>
                                <li>
                                    <form method="post" action="/forms/<?= $fid ?>/close" class="m-0">
                                        <?= \App\Core\Csrf::field() ?>
                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-lock me-2 text-warning"></i>Cerrar</button>
                                    </form>
                                </li>
                            <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($cardCanDelete): ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="/forms/<?= $fid ?>/delete" class="m-0"
                                      data-vf-dash-live="trash"
                                      data-vf-form-id="<?= $fid ?>"
                                      data-confirm="¿Mover este formulario a la papelera? Dejará de estar disponible al público, pero podrás restaurarlo junto con sus respuestas."
                                      data-confirm-ok="Mover a papelera">
                                    <?= \App\Core\Csrf::field() ?>
                                    <input type="hidden" name="context" value="dashboard">
                                    <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-trash me-2"></i>Eliminar</button>
                                </form>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
            <h4 class="h6 fw-bold card-title mb-1"><?= View::escape($form['title']) ?></h4>
            <p class="text-muted small mb-2 flex-grow-1 app-truncate-2"><?= View::escape($form['description'] ?: 'Sin descripción') ?></p>
            <?php if ($cardFolder !== '' || $cardTags !== []): ?>
            <div class="gf-card-org-pills d-flex flex-wrap align-items-center gap-1 mb-2">
                <?php if ($cardFolder !== ''): ?>
                    <span class="gf-folder-pill gf-folder-color-<?= View::escape($cardFolderColor) ?>">
                        <i class="fa-regular fa-folder me-1" aria-hidden="true"></i><?= View::escape($cardFolder) ?>
                    </span>
                <?php endif; ?>
                <?php foreach ($cardTags as $cTag): ?>
                    <span class="gf-tag-pill">#<?= View::escape((string) $cTag['name']) ?></span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="app-dash-meta small text-muted mb-3">
                <span><i class="fa-regular fa-clock me-1"></i>Últ. respuesta: <?= View::escape($lastText) ?></span>
            </div>
            <?php
            $sparkCounts = ($activity['forms'] ?? [])[$fid] ?? null;
            if (is_array($sparkCounts) && count($sparkCounts) > 0):
                $sparkMax = max(1, (int) ($activity['max'] ?? 0));
                $sparkW = 150;
                $sparkH = 24;
                $sparkN = count($sparkCounts);
                $barW = $sparkW / $sparkN;
            ?>
            <div class="app-spark mb-3" title="Actividad: respuestas en los últimos <?= $sparkN ?> días" aria-label="Actividad: respuestas en los últimos <?= $sparkN ?> días">
                <svg class="app-spark-svg" viewBox="0 0 <?= $sparkW ?> <?= $sparkH ?>" preserveAspectRatio="none" role="img">
                    <?php foreach ($sparkCounts as $sparkI => $sparkV): ?>
                        <?php
                            $sparkV = (int) $sparkV;
                            $h = $sparkV > 0 ? max(2, (int) round(($sparkV / $sparkMax) * ($sparkH - 3))) : 1;
                            $x = round($sparkI * $barW);
                            $barWd = max(2, (int) round($barW) - 1);
                        ?>
                        <rect class="<?= $sparkI === $sparkN - 1 ? 'app-spark-last' : 'app-spark-bar' ?>" x="<?= $x ?>" y="<?= $sparkH - $h ?>" width="<?= $barWd ?>" height="<?= $h ?>" rx="1"></rect>
                    <?php endforeach; ?>
                </svg>
            </div>
            <?php endif; ?>
            <div class="d-flex gap-2">
                <a href="/forms/<?= $fid ?>" class="btn btn-sm btn-outline-secondary app-btn-icon" title="Ver detalles"><i class="fa-solid fa-eye"></i></a>
                <?php if ($cardCanEdit): ?>
                <a href="/forms/<?= $fid ?>/builder" class="btn btn-sm btn-outline-primary app-btn-icon" title="Editar campos"><i class="fa-solid fa-pen"></i></a>
                <?php endif; ?>
                <a href="/forms/<?= $fid ?>/analytics" class="btn btn-sm btn-outline-success app-btn-icon" title="Analítica"><i class="fa-solid fa-chart-column"></i></a>
                <button type="button" class="btn btn-sm btn-outline-info app-btn-icon btn-copy-link" data-url="<?= View::escape($publicUrl) ?>" title="Copiar enlace"><i class="fa-solid fa-copy"></i></button>
                <?php if ($form['status'] !== 'published'): ?>
                <a href="<?= $publicUrl ?>" target="_blank" class="btn btn-sm btn-outline-secondary app-btn-icon" title="Abrir público"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
