<?php
use App\Core\View;

// El texto relativo y los data-*epoch se resuelven con los helpers de View:
// antes esta vista hacía `time() - strtotime($timestamp)`, que con PHP fuera de
// UTC iba desviado (y con PHP en Mexico City, dos horas más). Ver
// App\Core\View::relative() y View::timestamp().
$relativeTs = static function (string $timestamp): string {
    if ($timestamp === '') {
        return 'Sin respuestas aún';
    }
    return View::relative($timestamp);
};
$onlyResults = !empty($onlyResults);
$inTrash = (bool) ($inTrash ?? false);
$trashCount = (int) ($stats['trashed'] ?? 0);
$ownTrashCount = (int) ($ownTrashCount ?? 0);
$isEmptyScope = (int) $stats['total'] === 0 && $trashCount === 0 && !$inTrash;
$filtroQs = static function (array $cambios) use ($filtros): string {
    $qs = array_filter([
        'q'         => $filtros['q'] !== '' ? $filtros['q'] : null,
        'estado'    => $filtros['estado'] !== '' ? $filtros['estado'] : null,
        'orden'     => $filtros['orden'] !== 'updated' ? $filtros['orden'] : null,
        'propiedad' => ($filtros['propiedad'] ?? '') !== '' ? $filtros['propiedad'] : null,
        'carpeta'   => ($filtros['carpeta'] ?? '') !== '' ? $filtros['carpeta'] : null,
        'etiqueta'  => ($filtros['etiqueta'] ?? '') !== '' ? $filtros['etiqueta'] : null,
    ], static fn ($v): bool => $v !== null);
    foreach ($cambios as $k => $v) {
        if ($v === '' || $v === null) {
            unset($qs[$k]);
        } else {
            $qs[$k] = $v;
        }
    }
    return $qs === [] ? '' : '?' . http_build_query($qs);
};
$folders = is_array($folders ?? null) ? $folders : [];
$tags = is_array($tags ?? null) ? $tags : [];
$tagsByForm = is_array($tagsByForm ?? null) ? $tagsByForm : [];
$sharesByForm = is_array($sharesByForm ?? null) ? $sharesByForm : [];
$propiedadActual = (string) ($filtros['propiedad'] ?? '');
$carpetaActual = (string) ($filtros['carpeta'] ?? '');
$etiquetaActual = (string) ($filtros['etiqueta'] ?? '');
?>
<?php if (!$onlyResults): ?>
<div class="gf-dash-wrap">
    <!-- Banda superior editorial: Iniciar un formulario nuevo -->
    <section class="gf-dash-gallery mb-4" aria-label="Iniciar un formulario nuevo">
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-3">
            <div>
                <h1 class="h5 fw-bold mb-1 gf-dash-section-title">Iniciar un formulario nuevo</h1>
                <p class="text-muted mb-0 small">Hola, <?= View::escape($user['name']) ?> — empieza desde cero o elige una plantilla lista para personalizar.</p>
            </div>
            <div class="app-head-actions d-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm gf-dash-btn-secondary" data-bs-toggle="modal" data-bs-target="#newFormModal">
                    <i class="fa-solid fa-layer-group me-1"></i>Galería de plantillas
                </button>
                <button type="button" class="btn btn-primary app-btn-create btn-sm" data-bs-toggle="modal" data-bs-target="#newFormModal">
                    <i class="fa-solid fa-plus me-1"></i>Nuevo formulario
                </button>
            </div>
        </div>

        <div class="gf-tpl-strip">
            <form method="post" action="/forms" class="gf-tpl-strip-form">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="template" value="">
                <button type="submit" class="gf-tpl-tile gf-tpl-tile-blank">
                    <span class="gf-tpl-thumb gf-tpl-thumb-blank" aria-hidden="true">
                        <span class="gf-tpl-blank-plus"><i class="fa-solid fa-plus"></i></span>
                    </span>
                    <span class="gf-tpl-tile-name">Formulario en blanco</span>
                    <span class="gf-tpl-tile-meta">Empieza desde cero</span>
                </button>
            </form>
            <?php
            $gfQuickTpls = is_array($templates ?? null) ? array_slice($templates, 0, 4) : [];
            $gfQuickIcons = [
                'text' => 'fa-i-cursor', 'textarea' => 'fa-align-left', 'email' => 'fa-envelope',
                'number' => 'fa-hashtag', 'date' => 'fa-calendar', 'time' => 'fa-clock',
                'datetime-local' => 'fa-calendar-check', 'select' => 'fa-caret-down',
                'radio' => 'fa-circle-dot', 'checkbox' => 'fa-square-check',
                'url' => 'fa-link', 'tel' => 'fa-phone', 'scale' => 'fa-star',
                'range' => 'fa-sliders', 'nps' => 'fa-chart-column',
                'star' => 'fa-star-half-stroke', 'matrix' => 'fa-table',
                'ranking' => 'fa-list-ol', 'file' => 'fa-paperclip',
            ];
            foreach ($gfQuickTpls as $qTpl):
                $qTipos = is_array($qTpl['types'] ?? null) ? $qTpl['types'] : [];
                $qIcon = $gfQuickIcons[(string) ($qTipos[0] ?? '')] ?? 'fa-clipboard-list';
            ?>
            <form method="post" action="/forms" class="gf-tpl-strip-form">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="template" value="<?= View::escape((string) $qTpl['key']) ?>">
                <button type="submit" class="gf-tpl-tile">
                    <span class="gf-tpl-thumb" aria-hidden="true">
                        <span class="gf-tpl-thumb-icon"><i class="fa-solid <?= View::escape($qIcon) ?>"></i></span>
                        <span class="gf-tpl-thumb-lines"><i></i><i></i></span>
                    </span>
                    <span class="gf-tpl-tile-name"><?= View::escape((string) $qTpl['name']) ?></span>
                    <span class="gf-tpl-tile-meta"><?= (int) $qTpl['questions'] ?> pregunta<?= (int) $qTpl['questions'] === 1 ? '' : 's' ?></span>
                </button>
            </form>
            <?php endforeach; ?>
        </div>
    </section>

    <?php
    $cards = [
        ['key' => 'total',       'label' => 'Formularios', 'value' => $stats['total'],          'icon' => 'fa-list-check', 'color' => 'primary'],
        ['key' => 'published',   'label' => 'Publicados',  'value' => $stats['published'] ?? 0, 'icon' => 'fa-globe',      'color' => 'success'],
        ['key' => 'draft',       'label' => 'Borradores',  'value' => $stats['draft'] ?? 0,     'icon' => 'fa-pen',        'color' => 'warning'],
        ['key' => 'submissions', 'label' => 'Respuestas',  'value' => $stats['submissions'],    'icon' => 'fa-file-lines', 'color' => 'info'],
    ];
    ?>
    <div class="row g-3 mb-4">
        <?php foreach ($cards as $card): ?>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm app-stat-card gf-stat-compact">
                <div class="card-body d-flex align-items-center gap-3 py-3">
                    <div class="app-stat-icon bg-<?= $card['color'] ?>-subtle text-<?= $card['color'] ?>">
                        <i class="fa-solid <?= $card['icon'] ?>"></i>
                    </div>
                    <div>
                        <div data-vf-stat="<?= $card['key'] ?>" class="app-stat-value"><?= number_format((int) $card['value']) ?></div>
                        <div class="app-stat-label text-muted small"><?= View::escape($card['label']) ?></div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <h3 class="h6 fw-semibold mb-0 gf-dash-section-title" id="dashSectionTitle">
            <?= $inTrash ? 'Papelera de formularios' : 'Formularios recientes' ?>
        </h3>
        <div id="dashEmptyTrashSlot">
        <?php if ($inTrash && $ownTrashCount > 0): ?>
            <form method="post" action="/forms/trash/empty" class="m-0" id="btnEmptyTrashForm"
                  data-vf-dash-live="empty-trash"
                  data-confirm="¿Vaciar tu papelera? Se eliminarán definitivamente tus formularios en papelera junto con todas sus respuestas y archivos adjuntos. Esta acción no se puede deshacer."
                  data-confirm-ok="Vaciar papelera">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-sm gf-btn-danger-ghost">
                    <i class="fa-solid fa-trash-can me-1"></i>Vaciar papelera
                </button>
            </form>
        <?php endif; ?>
        </div>
    </div>

    <?php // F3 — Aviso permanente de que hay algo en revisión. Va fuera de las
          // tarjetas de conteo a propósito: los 4 tiles llenan la fila y meter un
          // quinto solo cuando aplica deja una rejilla coja según el estado. ?>
    <div id="dashBannersSlot">
    <?php if (!$inTrash && ($stats['in_review'] ?? 0) > 0): ?>
        <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 px-3 small app-share-hint" role="alert">
            <i class="fa-solid fa-hourglass-half"></i>
            <span><?= (int) $stats['in_review'] ?> formulario<?= (int) $stats['in_review'] === 1 ? '' : 's' ?> en revisión: no se sirve al público hasta que se apruebe.</span>
            <?php if ($canReview ?? false): ?>
                <a href="/review" class="alert-link ms-auto">Ir a la bandeja de revisión <i class="fa-solid fa-arrow-right ms-1"></i></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($inTrash): ?>
        <div class="gf-trash-banner d-flex flex-wrap align-items-center gap-2 mb-3 small" role="status">
            <i class="fa-solid fa-trash-arrow-up"></i>
            <span>Los formularios en la papelera no son accesibles al público y conservan sus respuestas intactas hasta que los elimines definitivamente.</span>
        </div>
    <?php endif; ?>
    </div>

    <?php // M2 — Los DOS vacíos se distinguen por las CUENTAS del alcance, no
          // por `empty($forms)`: un filtro que no casa con nada también deja la
          // página sin filas. Si solo hay formularios en papelera, mostramos la
          // barra igualmente para que se pueda abrir la pestaña Papelera. ?>
    <?php if ((int) $stats['total'] === 0 && $trashCount === 0 && !$inTrash): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5">
                <div class="app-empty-icon mb-3"><i class="fa-solid fa-clipboard-list"></i></div>
                <h4 class="h6 fw-bold">Aún no tienes formularios</h4>
                <p class="text-muted small">Crea tu primer formulario y empieza a recopilar respuestas.</p>
                <button type="button" class="btn btn-primary app-btn-primary" data-bs-toggle="modal" data-bs-target="#newFormModal">
                    <i class="fa-solid fa-plus me-1"></i>Crear formulario
                </button>
            </div>
        </div>
    <?php else: ?>
        <?php // M2 — La barra de búsqueda/filtro/orden es un formulario GET de verdad:
          // los tres viajan en la URL (`?q=…&estado=…&orden=…`) y el servidor
          // pinta solo la página que toca. ?>
        <form method="get" action="/dashboard" class="gf-dash-toolbar d-flex flex-wrap align-items-center gap-2 mb-3" data-vf-dash-search>
            <input type="hidden" name="estado" value="<?= View::escape($filtros['estado']) ?>">
            <input type="hidden" name="orden" value="<?= View::escape($filtros['orden']) ?>">
            <input type="hidden" name="propiedad" value="<?= View::escape($propiedadActual) ?>">
            <input type="hidden" name="carpeta" value="<?= View::escape($carpetaActual) ?>">
            <input type="hidden" name="etiqueta" value="<?= View::escape($etiquetaActual) ?>">
            <div class="input-group input-group-sm app-dash-search">
                <span class="input-group-text app-dash-search-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="search" id="dashSearch" name="q" value="<?= View::escape($filtros['q']) ?>" class="form-control form-control-sm" placeholder="<?= $inTrash ? 'Buscar en la papelera…' : 'Buscar por título o descripción…' ?>" aria-label="Buscar formulario">
            </div>
            <div class="btn-group btn-group-sm app-dash-filters" id="dashFilters" role="group" aria-label="Filtrar por estado">
                <?php foreach ([
                    'all'       => 'Todos',
                    'published' => 'Publicados',
                    'draft'     => 'Borradores',
                    'in_review' => 'En revisión',
                    'approved'  => 'Aprobados',
                    'closed'    => 'Cerrados',
                ] as $clave => $texto):
                    $isActive = $clave === 'all' ? ($filtros['estado'] === '') : ($filtros['estado'] === $clave);
                ?>
                    <a class="btn btn-outline-secondary<?= $isActive ? ' active' : '' ?>"
                       href="/dashboard<?= $filtroQs(['estado' => $clave === 'all' ? '' : $clave, 'page' => null]) ?>"
                       data-vf-dash-status="<?= $clave === 'all' ? '' : $clave ?>"
                       <?= $isActive ? 'aria-current="true"' : '' ?>><?= $texto ?></a>
                <?php endforeach; ?>
                <a class="btn btn-outline-secondary gf-dash-trash-tab<?= $inTrash ? ' active' : '' ?>"
                   href="/dashboard<?= $filtroQs(['estado' => 'trash', 'propiedad' => null, 'carpeta' => null, 'etiqueta' => null, 'page' => null]) ?>"
                   data-vf-dash-status="trash"
                   <?= $inTrash ? 'aria-current="true"' : '' ?>>
                    <i class="fa-solid fa-trash-can me-1"></i>Papelera<span class="gf-trash-count-badge<?= $trashCount > 0 ? '' : ' d-none' ?>" id="dashTrashBadge"><?= $trashCount ?></span>
                </a>
            </div>
            <select id="dashSort" name="orden" class="form-select form-select-sm app-dash-sort<?= $inTrash ? ' d-none' : '' ?>" aria-label="Ordenar">
                <?php foreach ([
                    'updated'  => 'Más recientes',
                    'alpha'    => 'Alfabético',
                    'subs'     => 'Más respuestas',
                    'activity' => 'Última actividad',
                ] as $clave => $texto): ?>
                    <option value="<?= $clave ?>"<?= $filtros['orden'] === $clave ? ' selected' : '' ?>><?= $texto ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Aplicar</button></noscript>
        </form>

        <div class="gf-org-toolbar d-flex flex-wrap align-items-center gap-2 mb-4<?= $inTrash ? ' d-none' : '' ?>" id="dashOrgToolbar">
            <div class="btn-group btn-group-sm gf-prop-tabs" role="group" aria-label="Filtrar por propiedad">
                <?php foreach ([
                    ''       => 'Todos',
                    'mine'   => 'Míos',
                    'shared' => 'Compartidos conmigo',
                ] as $pKey => $pLabel):
                    $pActive = $propiedadActual === $pKey;
                ?>
                    <a class="btn btn-outline-secondary<?= $pActive ? ' active' : '' ?>"
                       href="/dashboard<?= $filtroQs(['propiedad' => $pKey === '' ? null : $pKey, 'page' => null]) ?>"
                       data-vf-dash-prop="<?= $pKey ?>"
                       <?= $pActive ? 'aria-current="true"' : '' ?>><?= $pLabel ?></a>
                <?php endforeach; ?>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-md-auto">
                <select id="dashFolder" class="form-select form-select-sm gf-org-select" aria-label="Filtrar por carpeta" data-vf-dash-filter="carpeta">
                    <option value="">Todas las carpetas</option>
                    <option value="none"<?= $carpetaActual === 'none' ? ' selected' : '' ?>>Sin carpeta</option>
                    <?php foreach ($folders as $fld): ?>
                        <option value="<?= (int) $fld['id'] ?>"<?= $carpetaActual === (string) $fld['id'] ? ' selected' : '' ?>>
                            <?= View::escape((string) $fld['name']) ?> (<?= (int) ($fld['forms_count'] ?? 0) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="button" class="btn btn-sm btn-outline-secondary gf-org-manage-btn" data-bs-toggle="modal" data-bs-target="#manageFoldersModal">
                    <i class="fa-regular fa-folder me-1" aria-hidden="true"></i>Gestionar carpetas
                </button>

                <?php if ($tags !== []): ?>
                <select id="dashTag" class="form-select form-select-sm gf-org-select" aria-label="Filtrar por etiqueta" data-vf-dash-filter="etiqueta">
                    <option value="">Todas las etiquetas</option>
                    <?php foreach ($tags as $tg): ?>
                        <option value="<?= (int) $tg['id'] ?>"<?= $etiquetaActual === (string) $tg['id'] ? ' selected' : '' ?>>
                            #<?= View::escape((string) $tg['name']) ?> (<?= (int) ($tg['forms_count'] ?? 0) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isEmptyScope): ?>
    <div id="dashResults" data-vf-dash-results>
    <?php endif; ?>
<?php endif; ?>
<?php if ($onlyResults || !$isEmptyScope): ?>
        <?php if (empty($forms)): ?>
            <div id="dashNoResults">
                <div class="card border-0 shadow-sm">
                    <div class="card-body text-center py-5">
                        <?php if ($inTrash && $filtros['q'] === ''): ?>
                            <div class="app-empty-icon mb-3"><i class="fa-solid fa-trash-can"></i></div>
                            <h4 class="h6 fw-bold">La papelera está vacía</h4>
                            <p class="text-muted small mb-3">Los formularios que elimines aparecerán aquí para que puedas restaurarlos o borrarlos de forma definitiva.</p>
                            <a href="/dashboard" class="btn btn-sm btn-outline-secondary" data-vf-dash-reset><i class="fa-solid fa-arrow-left me-1"></i>Volver a mis formularios</a>
                        <?php else: ?>
                            <div class="app-empty-icon mb-3"><i class="fa-solid fa-magnifying-glass"></i></div>
                            <h4 class="h6 fw-bold">Sin resultados</h4>
                            <p class="text-muted small mb-3">Ningún formulario coincide con tu búsqueda o filtro.</p>
                            <?php if ($filtros['q'] !== '' || $filtros['estado'] !== '' || $filtros['orden'] !== 'updated' || $propiedadActual !== '' || $carpetaActual !== '' || $etiquetaActual !== ''): ?>
                                <a href="/dashboard" class="btn btn-sm btn-outline-secondary" data-vf-dash-reset><i class="fa-solid fa-rotate-left me-1"></i>Quitar el filtro</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php elseif ($inTrash): ?>
        <div class="row g-3" id="dashTrashGrid" data-vf-forms-grid="trash">
            <?php foreach ($forms as $form): ?>
            <?php
            $subCount = (int) ($form['submissions_count'] ?? 0);
            $deletedAt = (string) ($form['deleted_at'] ?? '');
            $deletedText = $deletedAt !== '' ? View::relative($deletedAt) : '—';
            $origSlug = (string) ($form['original_slug'] ?? \App\Models\Form::originalSlug((string) $form['slug']));
            ?>
            <div class="col-md-6 col-xl-4 app-dash-card-col paginate-item" data-vf-trash-card="<?= (int) $form['id'] ?>">
                <div class="card border-0 shadow-sm app-form-card h-100 app-dash-card gf-trash-card">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <span class="gf-trash-pill">
                                <i class="fa-solid fa-trash-can me-1"></i>En papelera
                            </span>
                            <span class="app-sub-count small text-muted">
                                <i class="fa-solid fa-file-lines me-1"></i><?= $subCount ?> respuesta<?= $subCount === 1 ? '' : 's' ?>
                            </span>
                        </div>
                        <h4 class="h6 fw-bold card-title mb-1"><?= View::escape((string) $form['title']) ?></h4>
                        <p class="text-muted small mb-2 flex-grow-1 app-truncate-2"><?= View::escape(((string) ($form['description'] ?? '')) ?: 'Sin descripción') ?></p>
                        <div class="app-dash-meta small text-muted mb-3 d-flex flex-column gap-1">
                            <span><i class="fa-regular fa-clock me-1"></i>Eliminado: <?= View::escape($deletedText) ?></span>
                            <span><i class="fa-solid fa-link me-1"></i>/e/<?= View::escape($origSlug) ?></span>
                        </div>
                        <div class="gf-trash-actions d-flex flex-wrap align-items-center gap-2 pt-2 border-top">
                            <form method="post" action="/forms/<?= (int) $form['id'] ?>/restore" class="m-0 flex-grow-1" data-vf-dash-live="restore">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-primary w-100 gf-trash-restore-btn">
                                    <i class="fa-solid fa-rotate-left me-1"></i>Restaurar
                                </button>
                            </form>
                            <form method="post" action="/forms/<?= (int) $form['id'] ?>/purge" class="m-0"
                                  data-vf-dash-live="purge"
                                  data-confirm="¿Eliminar definitivamente «<?= View::escape((string) $form['title']) ?>» junto con todas sus respuestas y archivos adjuntos? Esta acción no se puede deshacer."
                                  data-confirm-ok="Eliminar definitivamente">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-sm gf-btn-danger-ghost" title="Eliminar definitivamente" aria-label="Eliminar definitivamente">
                                    <i class="fa-solid fa-trash-can me-1"></i>Eliminar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?= View::partial('dashboard/_pagination', [
            'listado' => $listado,
            'base'    => '/dashboard',
            'qs'      => $filtroQs([]),
        ]) ?>
        <?php else: ?>
        <div class="row g-3" id="dashGrid" data-vf-forms-grid="active">
            <?php foreach ($forms as $form): ?>
                <?= View::partial('dashboard/_form_card', [
                    'form'         => $form,
                    'user'         => $user,
                    'tagsByForm'   => $tagsByForm,
                    'sharesByForm' => $sharesByForm,
                    'activity'     => $activity ?? ['forms' => [], 'max' => 0],
                    'canCreate'    => $canCreate ?? \App\Core\Auth::can('forms.create'),
                    'canReview'    => $canReview ?? false,
                ]) ?>
            <?php endforeach; ?>
        </div>

        <?= View::partial('dashboard/_pagination', [
            'listado' => $listado,
            'base'    => '/dashboard',
            'qs'      => $filtroQs([]),
        ]) ?>
        <?php endif; ?>
<?php endif; ?>
<?php if (!$onlyResults): ?>
    <?php if (!$isEmptyScope): ?>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Nuevo Formulario -->
<div class="modal fade" id="newFormModal" tabindex="-1" aria-labelledby="newFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <?php // El <form> ES el .modal-content: Bootstrap lo necesita como hijo
              // directo de .modal-dialog para que su flex (header/body/footer)
              // funcione y el .modal-body pueda scrollear. Envolverlo en un
              // <form> rompía la cadena flex: el .modal-content recortaba con
              // overflow:hidden y el cuerpo no bajaba (no había scroll). ?>
        <form method="post" action="/forms" class="modal-content border-0">
            <?= \App\Core\Csrf::field() ?>
                <div class="modal-header app-navbar text-white border-0 py-2">
                    <div class="d-flex align-items-center gap-2 text-white">
                        <span class="app-logo-sm"><i class="fa-solid fa-plus"></i></span>
                        <span class="fw-semibold" id="newFormModalLabel">Nuevo formulario</span>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <?php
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
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h6 class="app-type-grid-title mb-0"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>¿Cómo quieres empezar?</h6>
                        <ul class="nav nav-pills gf-tpl-tabs" id="tplGalleryTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tplTabSystemBtn" data-bs-toggle="pill" data-bs-target="#tplTabSystem" type="button" role="tab" aria-controls="tplTabSystem" aria-selected="true">
                                    Del sistema <span class="gf-tpl-tab-count"><?= count((array) ($templates ?? [])) ?></span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tplTabMineBtn" data-bs-toggle="pill" data-bs-target="#tplTabMine" type="button" role="tab" aria-controls="tplTabMine" aria-selected="false">
                                    Mis plantillas <span class="gf-tpl-tab-count" id="tplMineCountBadge"><?= count($userTemplates) ?></span>
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div class="tab-content" id="tplGalleryTabContent">
                        <div class="tab-pane fade show active" id="tplTabSystem" role="tabpanel" aria-labelledby="tplTabSystemBtn">
                            <div class="app-tpl-grid mb-3">
                                <label class="app-tpl-card app-tpl-checked">
                                    <input class="visually-hidden" type="radio" name="template" value="" checked>
                                    <span class="app-tpl-cover app-tpl-cover-blank"><i class="fa-solid fa-plus"></i></span>
                                    <span class="app-tpl-body">
                                        <span class="app-tpl-name"><?= View::escape((string) ($blank['name'] ?? 'Formulario en blanco')) ?></span>
                                        <span class="app-tpl-desc"><?= View::escape((string) ($blank['description'] ?? '')) ?></span>
                                    </span>
                                </label>
                                <?php if (!empty($templates)): ?>
                                    <?php foreach ($templates as $tpl): ?>
                                        <?php $tipos = is_array($tpl['types'] ?? null) ? $tpl['types'] : []; ?>
                                        <label class="app-tpl-card">
                                            <input class="visually-hidden" type="radio" name="template" value="<?= View::escape((string) $tpl['key']) ?>">
                                            <span class="app-tpl-cover"><i class="fa-solid <?= View::escape($vfTypeIcon[(string) ($tipos[0] ?? '')] ?? 'fa-clipboard-list') ?>"></i></span>
                                            <span class="app-tpl-body">
                                                <span class="app-tpl-name"><?= View::escape((string) $tpl['name']) ?></span>
                                                <?php if (!empty($tpl['description'])): ?>
                                                    <span class="app-tpl-desc"><?= View::escape((string) $tpl['description']) ?></span>
                                                <?php endif; ?>
                                                <span class="app-tpl-q"><?= (int) $tpl['questions'] ?> pregunta<?= (int) $tpl['questions'] === 1 ? '' : 's' ?><?php if ((int) $tpl['sections'] > 0): ?> · <?= (int) $tpl['sections'] ?> <?= (int) $tpl['sections'] === 1 ? 'sección' : 'secciones' ?><?php endif; ?></span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <?php if (empty($templates)): ?>
                                <div class="form-text mb-3">No hay plantillas instaladas en <code>database/templates</code>.</div>
                            <?php endif; ?>
                        </div>

                        <div class="tab-pane fade" id="tplTabMine" role="tabpanel" aria-labelledby="tplTabMineBtn">
                            <?= View::partial('dashboard/_user_templates_pane', ['userTemplates' => $userTemplates]) ?>
                        </div>
                    </div>

                    <div class="form-text">El formulario toma como título y descripción lo que dice la tarjeta elegida; los cambias en el constructor.</div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary app-btn-primary"><i class="fa-solid fa-check me-1"></i>Crear</button>
                </div>
        </form>
    </div>
</div>

<!-- Modal Gestionar carpetas -->
<div class="modal fade" id="manageFoldersModal" tabindex="-1" aria-labelledby="manageFoldersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title h6 fw-bold mb-0" id="manageFoldersModalLabel">Gestionar carpetas</h5>
                    <p class="text-muted small mb-0 mt-1">Crea, renombra o elimina tus carpetas personales para organizar tus formularios.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-3">
                <form method="post" action="/folders" class="gf-folder-create-form d-flex flex-wrap gap-2 mb-4" data-vf-dash-live="folder">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="text" name="name" class="form-control form-control-sm flex-grow-1" placeholder="Nombre de la nueva carpeta" maxlength="80" required aria-label="Nombre de la nueva carpeta">
                    <select name="color" class="form-select form-select-sm gf-folder-color-select" aria-label="Color">
                        <?php foreach ([
                            'slate'   => 'Gris',
                            'blue'    => 'Azul',
                            'emerald' => 'Verde',
                            'amber'   => 'Ámbar',
                            'rose'    => 'Rosa',
                            'violet'  => 'Violeta',
                        ] as $cKey => $cLabel): ?>
                            <option value="<?= $cKey ?>"><?= $cLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary app-btn-primary">
                        <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Crear
                    </button>
                </form>

                <div id="vfFoldersModalList">
                    <?= View::partial('dashboard/_folders_modal_list', ['folders' => $folders]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<form method="post" action="/templates/0/delete" id="deleteTemplateForm" hidden
      data-vf-live-delete-template
      data-confirm="¿Eliminar esta plantilla? Los formularios ya creados a partir de ella no se verán afectados."
      data-confirm-ok="Eliminar plantilla">
    <?= \App\Core\Csrf::field() ?>
</form>

<?= View::partial('dashboard/forms/_save_template_modal', ['returnTo' => '/dashboard']) ?>

<script src="<?= View::asset('js/dashboard.js') ?>" defer></script>
<?php endif; ?>