<?php
use App\Core\View;

// Botón `?` de ayuda, el mismo helper que usa el builder: aquí lo necesitan
// los ajustes operativos, que se editan en la ficha y no en el modal.
$helpButton = static fn(string $html, string $label = 'Qué hace este ajuste'): string => View::help($html, $label);

$vfFieldTypeLabels = [
    'page'           => 'Salto de página',
    'section'        => 'Sección',
    'text'           => 'Texto corto',
    'textarea'       => 'Párrafo',
    'email'          => 'Correo',
    'number'         => 'Número',
    'date'           => 'Fecha',
    'time'           => 'Hora',
    'datetime-local' => 'Fecha y hora',
    'select'         => 'Desplegable',
    'radio'          => 'Opción múltiple',
    'checkbox'       => 'Casillas',
    'url'            => 'Enlace',
    'tel'            => 'Teléfono',
    'scale'          => 'Escala',
    'range'          => 'Rango',
    'nps'            => 'NPS',
    'star'           => 'Estrellas',
    'matrix'         => 'Matriz',
    'ranking'        => 'Ranking',
    'file'           => 'Archivo',
];
$vfQuestionCount = 0;
if (!empty($form['fields']) && is_array($form['fields'])) {
    foreach ($form['fields'] as $vfF) {
        if (!in_array((string) ($vfF['type'] ?? ''), ['page', 'section'], true)) {
            $vfQuestionCount++;
        }
    }
}
$canEdit = (bool) ($canEdit ?? true);
$canShare = (bool) ($canShare ?? false);
$shareLevel = $shareLevel ?? null;
$ownerFolders = is_array($ownerFolders ?? null) ? $ownerFolders : [];
$formTags = is_array($formTags ?? null) ? $formTags : [];
$ownerTags = is_array($ownerTags ?? null) ? $ownerTags : [];
$shares = is_array($shares ?? null) ? $shares : [];
$shareableUsers = is_array($shareableUsers ?? null) ? $shareableUsers : [];
$shareableGroups = is_array($shareableGroups ?? null) ? $shareableGroups : [];
$formTagNames = array_map(static fn (array $t): string => (string) $t['name'], $formTags);
?>
<div class="container px-lg-4">
<div class="gf-ficha-wrap">
    <div class="d-flex flex-wrap align-items-end justify-content-between mb-4 gap-3 app-page-head gf-ficha-head">
        <div class="gf-ficha-title-col">
            <a href="/dashboard" class="gf-ficha-back text-decoration-none"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><span>Volver al dashboard</span></a>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <h1 class="h4 fw-bold mb-0 gf-ficha-title"><span id="vfFormTitle"><?= View::escape($form['title']) ?></span></h1>
                <?php // Los cuatro bloques que dependen de `forms.status` son partials
                      // (insignia, traza de revisión, fila de acciones y tarjeta de
                      // compartir): un POST de estado devuelve su HTML y los repinta
                      // sin recarga. Ver `_status_badge.php`. ?>
                <div id="vfSlotStatusBadge" tabindex="-1">
                    <?= View::partial('dashboard/forms/_status_badge', ['form' => $form]) ?>
                </div>
                <span class="gf-version-pill" title="Versión de estructura">v<?= (int) ($form['schema_version'] ?? 1) ?></span>
                <?php if ($shareLevel !== null): ?>
                    <span class="gf-shared-badge gf-shared-<?= View::escape((string) $shareLevel) ?>">
                        <i class="fa-solid fa-user-group me-1" aria-hidden="true"></i>Compartido · <?= $shareLevel === 'editor' ? 'Editor' : 'Solo lectura' ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <?php // Una sola acción primaria («Editar campos»); Participantes,
              // Respuestas, Analítica y Compartir con estilo neutro unificado. ?>
        <div class="d-flex flex-wrap align-items-center gap-2 app-head-actions">
            <?php if ($canEdit): ?>
                <a href="/forms/<?= (int) $form['id'] ?>/builder" class="btn btn-primary app-btn-primary"><i class="fa-solid fa-pen me-1"></i>Editar campos</a>
                <a href="/forms/<?= (int) $form['id'] ?>/access" class="btn btn-outline-primary gf-ficha-sec-btn"><i class="fa-solid fa-users me-1"></i>Participantes</a>
            <?php else: ?>
                <a href="/forms/<?= (int) $form['id'] ?>/preview" target="_blank" rel="noopener" class="btn btn-outline-primary gf-ficha-sec-btn"><i class="fa-solid fa-eye me-1"></i>Vista previa</a>
            <?php endif; ?>
            <a href="/forms/<?= (int) $form['id'] ?>/responses" class="btn btn-outline-primary gf-ficha-sec-btn"><i class="fa-solid fa-inbox me-1"></i>Respuestas</a>
            <a href="/forms/<?= (int) $form['id'] ?>/analytics" class="btn btn-outline-success gf-ficha-sec-btn"><i class="fa-solid fa-chart-column me-1"></i>Analítica</a>
            <?php if ($canShare): ?>
                <button type="button" class="btn btn-outline-secondary gf-ficha-sec-btn" data-bs-toggle="modal" data-bs-target="#shareFormModal">
                    <i class="fa-solid fa-user-plus me-1" aria-hidden="true"></i>Compartir<span class="gf-share-count-badge<?= count($shares) > 0 ? '' : ' d-none' ?>" id="vfShareCountBadge"><?= count($shares) ?></span>
                </button>
            <?php endif; ?>
            <div class="dropdown app-dash-dd">
                <button class="btn btn-outline-secondary app-dd-btn gf-ficha-dd-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más acciones">
                    <i class="fa-solid fa-ellipsis-vertical"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 app-dash-menu">
                    <li><a class="dropdown-item" href="/forms/<?= (int) $form['id'] ?>/print" target="_blank" rel="noopener"><i class="fa-solid fa-print me-2 text-muted"></i>Imprimir</a></li>
                    <li><a class="dropdown-item" href="/forms/<?= (int) $form['id'] ?>/export-structure.json"><i class="fa-solid fa-file-export me-2 text-muted"></i>Exportar estructura</a></li>
                    <?php if ($canEdit): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="post" action="/forms/<?= (int) $form['id'] ?>/duplicate" class="m-0">
                            <?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-clone me-2 text-muted"></i>Duplicar</button>
                        </form>
                    </li>
                    <li>
                        <button type="button" class="dropdown-item"
                                data-vf-save-template
                                data-form-id="<?= (int) $form['id'] ?>"
                                data-form-title="<?= View::escape((string) $form['title']) ?>"
                                data-form-desc="<?= View::escape((string) ($form['description'] ?? '')) ?>"
                                data-bs-toggle="modal" data-bs-target="#saveTemplateModal">
                            <i class="fa-solid fa-bookmark me-2 text-muted"></i>Guardar como plantilla
                        </button>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8 gf-ficha-main">
            <div class="card border-0 shadow-sm mb-4 gf-ficha-card">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold mb-0 gf-ficha-card-title">Detalles</h2>
                            <p class="text-muted small mb-0 mt-1">Nombre visible, dirección pública y descripción general del formulario.</p>
                        </div>
                    </div>

                    <?php // F3 — Traza de la revisión. Es lo que distingue «revisado» de
                          // «nadie miró esto»: quién lo pidió y quién lo aprobó. Solo se
                          // pinta si hay algo que contar. ?>
                    <div id="vfSlotReviewTrail">
                        <?= View::partial('dashboard/forms/_review_trail', ['reviewTrail' => $reviewTrail ?? null]) ?>
                    </div>

                    <form method="post" action="/forms/<?= (int) $form['id'] ?>/update" id="formUpdate" data-vf-async="slots" data-vf-title-target="#vfFormTitle" data-confirm-ok="Cambiar URL">
                        <?= \App\Core\Csrf::field() ?>
                        <div class="mb-3">
                            <label for="title" class="form-label gf-ficha-label">Título</label>
                            <input type="text" class="form-control" id="title" name="title" value="<?= View::escape($form['title']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="slug" class="form-label gf-ficha-label">URL pública</label>
                            <div class="input-group gf-slug-group">
                                <span class="input-group-text">/e/</span>
                                <input type="text" class="form-control gf-slug-input" id="slug" name="slug" value="<?= View::escape($form['slug']) ?>" data-vf-slug-original="<?= View::escape($form['slug']) ?>" pattern="[a-z0-9\-]+" maxlength="190" required aria-describedby="slugHelp">
                            </div>
                            <div id="slugHelp" class="form-text">Minúsculas, números y guiones. Si la cambias, los enlaces, QR e iframes anteriores dejan de funcionar.</div>
                        </div>
                        <div class="mb-0">
                            <label for="description" class="form-label gf-ficha-label">Descripción</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="Explica brevemente el objetivo de este formulario…"><?= View::escape($form['description']) ?></textarea>
                        </div>
                    </form>

                    <?php if ($canEdit): ?>
                    <div id="vfSlotActions">
                        <?= View::partial('dashboard/forms/_status_actions', [
                            'form'           => $form,
                            'reviewRequired' => $reviewRequired ?? false,
                            'canReview'      => $canReview ?? false,
                            'canDelete'      => $canDelete ?? false,
                        ]) ?>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-light border small text-muted mt-3 mb-0">
                        <i class="fa-solid fa-eye me-1" aria-hidden="true"></i>Tienes acceso de <strong>solo lectura</strong> sobre este formulario. Puedes revisar su estructura, respuestas y analítica.
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4 gf-ficha-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                        <div>
                            <h2 class="h6 fw-bold mb-0 gf-ficha-card-title">Organización</h2>
                            <p class="text-muted small mb-0 mt-1">Asigna una carpeta y etiquetas para encontrar este formulario más rápido.</p>
                        </div>
                    </div>
                    <?php if ($canEdit): ?>
                    <form method="post" action="/forms/<?= (int) $form['id'] ?>/organize" class="row g-3 align-items-end" data-vf-live-organize>
                        <?= \App\Core\Csrf::field() ?>
                        <div class="col-md-5">
                            <label for="formFolderSelect" class="form-label gf-ficha-label">Carpeta</label>
                            <select id="formFolderSelect" name="folder_id" class="form-select form-select-sm">
                                <option value="">Sin carpeta</option>
                                <?php foreach ($ownerFolders as $of): ?>
                                    <option value="<?= (int) $of['id'] ?>"<?= (int) ($form['folder_id'] ?? 0) === (int) $of['id'] ? ' selected' : '' ?>>
                                        <?= View::escape((string) $of['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label for="formTagsInput" class="form-label gf-ficha-label">Etiquetas</label>
                            <input type="text" id="formTagsInput" name="tags" class="form-control form-control-sm"
                                   list="ownerTagsDatalist"
                                   value="<?= View::escape(implode(', ', $formTagNames)) ?>"
                                   placeholder="Ej. RRHH, 2026, prioridad">
                            <datalist id="ownerTagsDatalist">
                                <?php foreach ($ownerTags as $ot): ?>
                                    <option value="<?= View::escape((string) $ot['name']) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-md-auto">
                            <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">
                                <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Guardar
                            </button>
                        </div>
                        <?php if ($ownerTags !== []): ?>
                        <div class="col-12 pt-0">
                            <div class="d-flex flex-wrap align-items-center gap-1 small text-muted">
                                <span class="me-1">Etiquetas existentes:</span>
                                <?php foreach (array_slice($ownerTags, 0, 12) as $ot): ?>
                                    <button type="button" class="gf-tag-chip-btn" data-vf-add-tag="<?= View::escape((string) $ot['name']) ?>">+ #<?= View::escape((string) $ot['name']) ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </form>
                    <?php else: ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 small">
                        <?php if ($formTagNames === []): ?>
                            <span class="text-muted">Sin etiquetas asignadas.</span>
                        <?php else: ?>
                            <?php foreach ($formTagNames as $tn): ?>
                                <span class="gf-tag-pill">#<?= View::escape($tn) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4 gf-ficha-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h2 class="h6 fw-bold m-0 gf-ficha-card-title">Campos</h2>
                            <span class="gf-ficha-count-pill"><?= $vfQuestionCount ?> pregunta<?= $vfQuestionCount === 1 ? '' : 's' ?></span>
                        </div>
                        <?php if ($canEdit): ?>
                        <a href="/forms/<?= (int) $form['id'] ?>/builder" class="gf-ficha-edit-link text-decoration-none">
                            <i class="fa-solid fa-pen" aria-hidden="true"></i>
                            <span>Editar</span>
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($form['fields'])): ?>
                        <p class="text-muted small mb-0">Aún no hay campos. Ve al <a href="/forms/<?= (int) $form['id'] ?>/builder" class="gf-ficha-inline-link">constructor</a> para agregar preguntas.</p>
                    <?php else: ?>
                        <?php $vfInsideGroup = false; ?>
                        <ul class="list-group list-group-flush app-field-list gf-field-outline">
                            <?php foreach ($form['fields'] as $field): ?>
                                <?php
                                $vfType = (string) ($field['type'] ?? '');
                                $vfTypeLabel = $vfFieldTypeLabels[$vfType] ?? $vfType;
                                $vfRowClass = 'gf-field-row-question';
                                if ($vfType === 'page') {
                                    $vfRowClass = 'gf-field-row-page';
                                    $vfInsideGroup = true;
                                } elseif ($vfType === 'section') {
                                    $vfRowClass = 'gf-field-row-section';
                                    $vfInsideGroup = true;
                                } elseif ($vfInsideGroup) {
                                    $vfRowClass .= ' is-nested';
                                }
                                ?>
                            <li class="list-group-item d-flex align-items-center justify-content-between gap-2 gf-field-row <?= $vfRowClass ?>">
                                <span class="gf-field-row-label app-truncate-1">
                                    <?php if ($vfType === 'page'): ?>
                                        <i class="fa-solid fa-file-lines gf-field-row-icon" aria-hidden="true"></i>
                                    <?php elseif ($vfType === 'section'): ?>
                                        <i class="fa-solid fa-layer-group gf-field-row-icon" aria-hidden="true"></i>
                                    <?php endif; ?>
                                    <?= View::escape($field['label'] !== '' ? $field['label'] : $vfTypeLabel) ?>
                                </span>
                                <span class="gf-field-type-pill gf-field-type-<?= View::escape($vfType) ?>" title="<?= View::escape($vfType) ?>"><?= View::escape($vfTypeLabel) ?></span>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <?php $changeLog = is_array($changeLog ?? null) ? $changeLog : []; ?>
            <div class="card border-0 shadow-sm mb-4 gf-ficha-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h2 class="h6 fw-bold m-0 gf-ficha-card-title">Historial de cambios</h2>
                            <span class="gf-version-pill">v<?= (int) ($form['schema_version'] ?? 1) ?></span>
                        </div>
                        <button type="button" class="btn btn-sm btn-link text-decoration-none gf-changelog-toggle p-0"
                                data-bs-toggle="collapse" data-bs-target="#collapseChangeLog"
                                aria-expanded="<?= $changeLog !== [] ? 'true' : 'false' ?>" aria-controls="collapseChangeLog">
                            <span><?= $changeLog !== [] ? count($changeLog) . ' registro' . (count($changeLog) === 1 ? '' : 's') : 'Sin registros' ?></span>
                            <i class="fa-solid fa-chevron-down ms-1 small" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="collapse<?= $changeLog !== [] ? ' show' : '' ?> mt-3" id="collapseChangeLog">
                        <?php if ($changeLog === []): ?>
                            <p class="text-muted small mb-0">Aún no se han registrado cambios versionados en este formulario. Los cambios se registran cuando el formulario está publicado o tiene respuestas.</p>
                        <?php else: ?>
                            <ul class="list-unstyled mb-0 gf-changelog-list">
                                <?php foreach ($changeLog as $entry): ?>
                                    <li class="gf-changelog-item">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="gf-version-pill">v<?= (int) $entry['schema_version'] ?></span>
                                                <span class="small fw-semibold"><?= View::escape((string) ($entry['user_name'] ?? 'Sistema')) ?></span>
                                                <?php if ((int) ($entry['had_responses'] ?? 0) === 1): ?>
                                                    <span class="gf-changelog-resp-pill">con respuestas</span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="text-muted small"><?= View::escape(View::relative((string) $entry['created_at'])) ?></span>
                                        </div>
                                        <p class="small text-muted mb-0"><?= View::escape((string) $entry['summary']) ?></p>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php // F4 / Fase 5 — La tarjeta de acceso y el listado de participantes
                  // viven ahora en su propia pantalla (`GET /forms/{id}/access`,
                  // botón «Participantes» en la cabecera): juntos eran una tarjeta
                  // de altura impredecible —la lista puede ser larga— dentro de la
                  // columna de los ajustes. El MODO y el identificador se siguen
                  // editando en «Ajustes del formulario», aquí abajo. ?>
        </div>

        <div class="col-lg-4 gf-ficha-side">
            <div class="card border-0 shadow-sm mb-4 gf-ficha-card">
                <div class="card-body">
                    <h2 class="h6 fw-bold mb-3 gf-ficha-card-title">Enlace para compartir</h2>
                    <div id="vfSlotShare">
                        <?= View::partial('dashboard/forms/_share_card', [
                            'form'             => $form,
                            'settings'         => $settings ?? [],
                            'shareUrl'         => $shareUrl ?? '',
                            'embedUrl'         => $embedUrl ?? '',
                            'publicUrlIsLocal' => $publicUrlIsLocal ?? false,
                        ]) ?>
                    </div>
                </div>
            </div>

            <?php // Ajustes operativos: acceso, agenda, cupo, avisos, webhook,
                  // gracias e idioma. Se editan aquí y NO en el builder.
                  // Cada puerta escribe solo sus bloques con
                  // `FormSettings::merge()`: si el constructor guardara el array
                  // entero, cada pulsación de «Guardar» en el builder dejaría
                  // estos ajustes en sus valores de fábrica. ?>
            <?php $emailFieldLabels = $emailFieldLabels ?? []; ?>
            <div class="card border-0 shadow-sm gf-ficha-card gf-ficha-settings-card" id="settings">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                        <h2 class="h6 fw-bold m-0 gf-ficha-card-title"><i class="fa-solid fa-sliders me-2 text-primary"></i>Ajustes del formulario</h2>
                        <span class="gf-ficha-tag-pill">operativos</span>
                    </div>
                    <p class="text-muted small mb-3">
                        Quién responde, cuándo, cuánto, qué se avisa y qué ve al terminar. El tema, el quiz y el resto
                        de comportamiento siguen en <a href="/forms/<?= (int) $form['id'] ?>/builder" class="gf-ficha-inline-link">Configuración</a>.
                    </p>

                    <?php // `data-vf-async="slots"`: el guardado va por fetch y
                          // devuelve los huecos de la ficha, que también cambian:
                          // guardar la agenda o el acceso de un formulario
                          // publicado con revisión lo deja en borrador. Sin
                          // esto, guardar un ajuste y que la insignia dijera
                          // «Publicado» era una recarga de distancia.
                          // `data-vf-shortcut` habilita Ctrl/Cmd+S con el foco
                          // dentro del formulario (ver `app.js`). ?>
                    <form method="post" action="/forms/<?= (int) $form['id'] ?>/settings" id="formSettings"
                          data-vf-form-id="<?= (int) $form['id'] ?>" data-vf-async="slots" data-vf-shortcut="save">
                        <?= \App\Core\Csrf::field() ?>

                        <div class="gf-ficha-accordions">
                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-acceso"
                                        aria-expanded="true" aria-controls="grp-acceso">
                                    <span><i class="fa-solid fa-lock me-2"></i>Acceso</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-acceso">
                            <div class="mb-2">
                                <label for="access_mode" class="form-label small fw-semibold gf-label-with-help">
                                    <span>Quién puede responder</span><?= $helpButton('Cambia entre «abierto a cualquiera con el enlace», «pide un correo y manda un enlace», «solo los correos de la lista» y «solo las personas de un listado», que también se edita en la tarjeta de Acceso.') ?>
                                </label>
                                <select class="form-select form-select-sm" id="access_mode" name="access_mode">
                                    <option value="public"<?= (($settings['access']['mode'] ?? 'public') === 'public') ? ' selected' : '' ?>>Cualquiera con el enlace</option>
                                    <option value="email"<?= (($settings['access']['mode'] ?? 'public') === 'email') ? ' selected' : '' ?>>Cualquiera que verifique su correo</option>
                                    <option value="allowlist"<?= (($settings['access']['mode'] ?? 'public') === 'allowlist') ? ' selected' : '' ?>>Solo los correos de la lista</option>
                                    <option value="roster"<?= (($settings['access']['mode'] ?? 'public') === 'roster') ? ' selected' : '' ?>>Solo un listado de participantes</option>
                                </select>
                            </div>
                            <div class="mb-2" id="accessIdentifierBox"<?= (($settings['access']['mode'] ?? 'public') === 'roster') ? '' : ' hidden' ?>>
                                <label for="access_identifier" class="form-label small fw-semibold gf-label-with-help">
                                    <span>Con qué se identifica a cada participante</span><?= $helpButton('Decide qué se le pide a la persona en la pantalla de acceso y qué columna del archivo es la identidad de cada fila; el código de la invitación sirve siempre, además de ese dato. Con gente en la lista, cambiarla reescribe la identidad de todos y se rechaza si alguno se queda sin ella o si dos personas acabarían con la misma.') ?>
                                </label>
                                <select class="form-select form-select-sm" id="access_identifier" name="access_identifier"<?= (($settings['access']['mode'] ?? 'public') === 'roster') ? '' : ' disabled' ?>>
                                    <?php $identificadorActual = (string) ($settings['access']['identifier'] ?? 'cedula'); ?>
                                    <option value="cedula"<?= $identificadorActual === 'cedula' ? ' selected' : '' ?>>Cédula</option>
                                    <option value="correo"<?= $identificadorActual === 'correo' ? ' selected' : '' ?>>Correo electrónico</option>
                                    <option value="codigo"<?= $identificadorActual === 'codigo' ? ' selected' : '' ?>>Código</option>
                                </select>
                            </div>
                            <p class="small text-muted mb-0" id="stAccessHint" role="status"></p>
                            </div>
                        </fieldset>

                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-agenda"
                                        aria-expanded="true" aria-controls="grp-agenda">
                                    <span><i class="fa-solid fa-calendar-days me-2"></i>Programación y cupo</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-agenda">
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <label for="open_at" class="form-label small fw-semibold gf-label-with-help">
                                        <span>Abre el</span><?= $helpButton('Antes de esta fecha el formulario no acepta envíos. Vacío = desde ya.') ?>
                                    </label>
                                    <input type="datetime-local" class="form-control form-control-sm" id="open_at" name="open_at"
                                           value="<?= View::escape(View::datetimeLocal($settings['schedule']['open_at'] ?? null)) ?>">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="close_at" class="form-label small fw-semibold gf-label-with-help">
                                        <span>Cierra el</span><?= $helpButton('Después de esta fecha deja de aceptarlos. Vacío = sin fecha de cierre. Lo que ya se envió se conserva.') ?>
                                    </label>
                                    <input type="datetime-local" class="form-control form-control-sm" id="close_at" name="close_at"
                                           value="<?= View::escape(View::datetimeLocal($settings['schedule']['close_at'] ?? null)) ?>">
                                </div>
                            </div>
                            <p class="small text-muted mt-2 mb-3 gf-ficha-hint">
                                <i class="fa-solid fa-globe me-1"></i>Se interpretan en la zona horaria de la instalación
                                (<code class="gf-code-pill">APP_TIMEZONE</code>), no en la de quien responde. Si <em>Abre</em> es posterior a
                                <em>Cierra</em>, el ajuste se rechaza al guardar.
                            </p>
                            <div class="form-check form-switch gf-ficha-switch mb-2">
                                <input type="hidden" name="quota_enabled" value="0">
                                <input class="form-check-input" type="checkbox" id="quota_enabled" name="quota_enabled" value="1"<?= !empty($settings['quota']['enabled']) ? ' checked' : '' ?>>
                                <label class="form-check-label small fw-semibold gf-label-with-help" for="quota_enabled">
                                    <span>Limitar respuestas</span><?= $helpButton('Al llegar al máximo, el formulario deja de aceptar envíos. Lo que ya se envió se conserva.') ?>
                                </label>
                            </div>
                            <div class="mt-2">
                                <label for="quota_max" class="form-label small fw-semibold">Máximo de respuestas</label>
                                <input type="number" class="form-control form-control-sm" id="quota_max" name="quota_max" min="1" placeholder="Ej: 100"
                                       value="<?= (int) ($settings['quota']['max'] ?? 0) > 0 ? (int) $settings['quota']['max'] : '' ?>">
                            </div>
                            </div>
                        </fieldset>

                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-avisos"
                                        aria-expanded="true" aria-controls="grp-avisos">
                                    <span><i class="fa-solid fa-envelope me-2"></i>Notificaciones</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-avisos">
                            <div class="form-check form-switch gf-ficha-switch mb-2">
                                <input type="hidden" name="notify_enabled" value="0">
                                <input class="form-check-input" type="checkbox" id="notify_enabled" name="notify_enabled" value="1"<?= !empty($settings['notify']['enabled']) ? ' checked' : '' ?>>
                                <label class="form-check-label small fw-semibold gf-label-with-help" for="notify_enabled">
                                    <span>Notificar al recibir</span><?= $helpButton('Te avisa a ti de cada envío.') ?>
                                </label>
                            </div>
                            <div class="mb-3 mt-2">
                                <label for="notify_emails" class="form-label small fw-semibold gf-label-with-help">
                                    <span>Correos (separados por coma)</span><?= $helpButton('Hasta 10, separados por coma. Los que no sean un correo válido se descartan solos, sin aviso.') ?>
                                </label>
                                <input type="text" class="form-control form-control-sm" id="notify_emails" name="notify_emails"
                                       value="<?= View::escape(implode(', ', (array) ($settings['notify']['emails'] ?? []))) ?>"
                                       placeholder="Ej: rrhh@empresa.com, datos@empresa.com">
                            </div>
                            <div class="form-check form-switch gf-ficha-switch mb-2">
                                <input type="hidden" name="confirm_enabled" value="0">
                                <input class="form-check-input" type="checkbox" id="confirm_enabled" name="confirm_enabled" value="1"<?= !empty($settings['notify']['confirmation']['enabled']) ? ' checked' : '' ?>>
                                <label class="form-check-label small fw-semibold gf-label-with-help" for="confirm_enabled">
                                    <span>Enviar confirmación a quien responde</span><?= $helpButton('Necesita un campo de tipo email en el formulario (lista de abajo) y que el correo saliente esté configurado en el servidor.') ?>
                                </label>
                            </div>
                            <div class="row g-2 mt-2">
                                <div class="col-12 col-sm-6">
                                    <label for="confirm_to_field" class="form-label small fw-semibold">Campo email</label>
                                    <input type="text" class="form-control form-control-sm" id="confirm_to_field" name="confirm_to_field"
                                           list="confirmFieldList" placeholder="Ej: Correo electrónico">
                                    <datalist id="confirmFieldList">
                                        <?php foreach ($emailFieldLabels as $label): ?>
                                            <option value="<?= View::escape($label) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="confirm_subject" class="form-label small fw-semibold">Asunto</label>
                                    <input type="text" class="form-control form-control-sm" id="confirm_subject" name="confirm_subject"
                                           value="<?= View::escape($settings['notify']['confirmation']['subject'] ?? '') ?>"
                                           placeholder="Ej: Recibimos tu respuesta">
                                </div>
                                <div class="col-12">
                                    <label for="confirm_message" class="form-label small fw-semibold">Mensaje</label>
                                    <textarea class="form-control form-control-sm" id="confirm_message" name="confirm_message" rows="2" placeholder="Vacío = mensaje por defecto"><?= View::escape($settings['notify']['confirmation']['message'] ?? '') ?></textarea>
                                </div>
                            </div>
                            </div>
                        </fieldset>

                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-webhook"
                                        aria-expanded="true" aria-controls="grp-webhook">
                                    <span><i class="fa-solid fa-link me-2"></i>Webhook</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-webhook">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label for="webhook_url" class="form-label small fw-semibold gf-label-with-help">
                                        <span>Webhook (URL)</span><?= $helpButton('Si se llena, cada envío se manda por HTTP a esa URL. Debe ser <code>http</code> o <code>https</code> y alcanzable desde el servidor.') ?>
                                    </label>
                                    <input type="url" class="form-control form-control-sm" id="webhook_url" name="webhook_url"
                                           value="<?= View::escape($settings['webhook']['url'] ?? '') ?>" placeholder="https://ejemplo.com/hook">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="webhook_kind" class="form-label small fw-semibold">Formato</label>
                                    <select class="form-select form-select-sm" id="webhook_kind" name="webhook_kind">
                                        <option value="generic"<?= (($settings['webhook']['kind'] ?? 'generic') === 'generic') ? ' selected' : '' ?>>JSON</option>
                                        <option value="slack"<?= (($settings['webhook']['kind'] ?? 'generic') === 'slack') ? ' selected' : '' ?>>Slack</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="webhook_secret" class="form-label small fw-semibold">Secreto (firma)</label>
                                    <input type="text" class="form-control form-control-sm" id="webhook_secret" name="webhook_secret"
                                           value="<?= View::escape($settings['webhook']['secret'] ?? '') ?>" placeholder="Opcional" autocomplete="off">
                                </div>
                            </div>
                            <div class="form-check form-switch gf-ficha-switch mt-3 mb-2">
                                <input type="hidden" name="webhook_allow_private" value="0">
                                <input class="form-check-input" type="checkbox" id="webhook_allow_private" name="webhook_allow_private" value="1"<?= !empty($settings['webhook']['allow_private_hosts']) ? ' checked' : '' ?>>
                                <label class="form-check-label small fw-semibold gf-label-with-help" for="webhook_allow_private">
                                    <span>Permitir destinos internos</span><?= $helpButton('Hacen falta <strong>los dos</strong> opt-ins: este y <code>WEBHOOK_ALLOW_PRIVATE_HOSTS</code> en el servidor. Con el servidor sin él, esta casilla no habilita nada.') ?>
                                </label>
                            </div>
                            <p class="small text-muted mb-0 gf-ficha-hint">
                                <i class="fa-solid fa-shield-halved me-1"></i>Por seguridad, las direcciones internas
                                (<code class="gf-code-pill">localhost</code>, <code class="gf-code-pill">192.168.x.x</code>, <code class="gf-code-pill">10.x.x.x</code>) están bloqueadas.
                                Quien administra el servidor las habilita con <code class="gf-code-pill">WEBHOOK_ALLOW_PRIVATE_HOSTS</code>.
                            </p>
                            </div>
                        </fieldset>

                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-gracias"
                                        aria-expanded="true" aria-controls="grp-gracias">
                                    <span><i class="fa-solid fa-flag-checkered me-2"></i>Mensaje final</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-gracias">
                            <div class="mb-3">
                                <label for="thanks_message" class="form-label small fw-semibold gf-label-with-help">
                                    <span>Mensaje de gracias</span><?= $helpButton('Lo que ve la persona al terminar. En blanco se usa el mensaje por defecto de la instalación.') ?>
                                </label>
                                <textarea class="form-control form-control-sm" id="thanks_message" name="thanks_message" rows="2" placeholder="En blanco = mensaje por defecto"><?= View::escape($settings['thanks']['message'] ?? '') ?></textarea>
                            </div>
                            <div>
                                <label for="thanks_redirect" class="form-label small fw-semibold gf-label-with-help">
                                    <span>URL de redirección tras enviar</span><?= $helpButton('A dónde se le lleva al terminar, <em>después</em> de ver el mensaje. Solo se sigue si el dominio está permitido por el servidor (<code>APP_REDIRECT_ALLOWLIST</code>).') ?>
                                </label>
                                <input type="url" class="form-control form-control-sm" id="thanks_redirect" name="thanks_redirect"
                                       value="<?= View::escape($settings['thanks']['redirect_url'] ?? '') ?>" placeholder="https://… (opcional)">
                            </div>
                            </div>
                        </fieldset>

                        <fieldset class="app-settings-group gf-ficha-group">
                            <legend class="app-settings-group-title">
                                <button type="button" class="app-group-toggle" data-bs-toggle="collapse" data-bs-target="#grp-idioma"
                                        aria-expanded="true" aria-controls="grp-idioma">
                                    <span><i class="fa-solid fa-language me-2"></i>Idioma público</span>
                                    <i class="fa-solid fa-chevron-down app-group-caret ms-auto"></i>
                                </button>
                            </legend>
                            <div class="collapse show" id="grp-idioma">
                                <div>
                                    <label for="locale" class="form-label small fw-semibold gf-label-with-help">
                                        <span>Idioma del formulario</span><?= $helpButton('Idioma con el que se presenta el formulario. Quien responda puede cambiarlo con <code>?lang=</code> en el enlace.') ?>
                                    </label>
                                    <select class="form-select form-select-sm" id="locale" name="locale">
                                        <option value="es"<?= (($settings['locale']['code'] ?? 'es') === 'es') ? ' selected' : '' ?>>Español</option>
                                        <option value="en"<?= (($settings['locale']['code'] ?? 'es') === 'en') ? ' selected' : '' ?>>English</option>
                                    </select>
                                </div>
                            </div>
                        </fieldset>
                        </div>

                        <?php if ($canEdit): ?>
                        <?php // El `.spinner-border.d-none` dentro del botón es el
                              // contrato con `app.js`: mientras el POST está en
                              // vuelo lo quita del `d-none`. ?>
                        <button type="submit" class="btn btn-primary app-form-cta w-100 mt-3">
                            <i class="fa-solid fa-floppy-disk me-1"></i>Guardar ajustes
                            <span class="spinner-border spinner-border-sm d-none ms-1" role="status" aria-hidden="true"></span>
                        </button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
<?php if ($canShare): ?>
<!-- Modal Compartir formulario -->
<div class="modal fade" id="shareFormModal" tabindex="-1" aria-labelledby="shareFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title h6 fw-bold mb-0" id="shareFormModalLabel">Compartir «<?= View::escape((string) $form['title']) ?>»</h5>
                    <p class="text-muted small mb-0 mt-1">Concede acceso de <strong>Editor</strong> o <strong>Lector</strong> a usuarios o grupos de roles sin ceder la propiedad ni el borrado.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-3">
                <form method="post" action="/forms/<?= (int) $form['id'] ?>/shares" class="gf-share-add-box mb-4" data-vf-live-share>
                    <?= \App\Core\Csrf::field() ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label for="shareTargetType" class="form-label small fw-semibold mb-1">Tipo</label>
                            <select id="shareTargetType" name="target_type" class="form-select form-select-sm">
                                <option value="user">Usuario</option>
                                <option value="group">Grupo de roles</option>
                            </select>
                        </div>
                        <div class="col-md-5" id="shareUserSelectWrap">
                            <label for="shareUserId" class="form-label small fw-semibold mb-1">Usuario</label>
                            <select id="shareUserId" name="target_id" class="form-select form-select-sm">
                                <option value="">Selecciona un usuario…</option>
                                <?php foreach ($shareableUsers as $su): ?>
                                    <option value="<?= (int) $su['id'] ?>"><?= View::escape((string) $su['name']) ?> (<?= View::escape((string) $su['email']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5 d-none" id="shareGroupSelectWrap">
                            <label for="shareGroupId" class="form-label small fw-semibold mb-1">Grupo de roles</label>
                            <select id="shareGroupId" name="target_id" class="form-select form-select-sm" disabled>
                                <option value="">Selecciona un grupo…</option>
                                <?php foreach ($shareableGroups as $sg): ?>
                                    <option value="<?= (int) $sg['id'] ?>"><?= View::escape((string) $sg['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="shareAccessLevel" class="form-label small fw-semibold mb-1">Nivel</label>
                            <select id="shareAccessLevel" name="access_level" class="form-select form-select-sm">
                                <option value="viewer">Lector</option>
                                <option value="editor">Editor</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary app-btn-primary w-100">
                                <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Añadir
                            </button>
                        </div>
                    </div>
                </form>

                <div id="vfShareListSlot">
                    <?= View::partial('dashboard/forms/_share_modal_list', ['form' => $form, 'shares' => $shares]) ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?= View::partial('dashboard/forms/_save_template_modal', ['returnTo' => '/forms/' . (int) $form['id']]) ?>
<script src="<?= View::asset('js/dashboard.js') ?>" defer></script>