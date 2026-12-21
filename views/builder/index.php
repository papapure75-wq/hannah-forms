<?php
use App\Core\View;
use App\Services\FormSettings;
$formFields = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$liveFieldsJson = json_encode($liveFields ?? $fields, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$responsesCount = (int) ($responsesCount ?? 0);
$schemaVersion = (int) ($form['schema_version'] ?? 1);
$isGuardedForm = ($form['status'] ?? '') === 'published' || $responsesCount > 0;
$settingsRaw = json_decode((string) ($form['settings'] ?? ''), true);
$formSettings = FormSettings::normalize(is_array($settingsRaw) ? $settingsRaw : []);
$formSettingsJson = json_encode($formSettings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
// P10 — Límites globales de upload que el builder muestra como techo (el
// servidor los vuelve a aplicar; aquí solo son UX).
$uploadLimits = json_encode([
    'max_size_mb' => \App\Services\Uploader::maxSizeMb(),
    'max_files'   => \App\Services\Uploader::maxFiles(),
    'extensions'  => \App\Services\Uploader::globalExts(),
], JSON_UNESCAPED_UNICODE);
$fieldTypes = [
    // Sección/página primero: son los elementos estructurales.
    'section' => ['label' => 'Sección de preguntas', 'icon' => 'fa-heading', 'desc' => 'Agrupa preguntas en un bloque; puede ocultarse completo por una condición'],
    'page'    => ['label' => 'Página (salto de paso)', 'icon' => 'fa-file-lines', 'desc' => 'Divide la encuesta en pasos'],
    'text'     => ['label' => 'Texto',       'icon' => 'fa-i-cursor',   'desc' => 'Respuesta corta'],
    'textarea' => ['label' => 'Párrafo',     'icon' => 'fa-align-left', 'desc' => 'Respuesta larga'],
    'email'    => ['label' => 'Email',       'icon' => 'fa-envelope',   'desc' => 'Correo electrónico'],
    'number'   => ['label' => 'Número',      'icon' => 'fa-hashtag',    'desc' => 'Valor numérico'],
    'select'   => ['label' => 'Desplegable', 'icon' => 'fa-caret-down', 'desc' => 'Elegir de una lista'],
    'radio'    => ['label' => 'Opción única','icon' => 'fa-circle-dot', 'desc' => 'Seleccionar una opción'],
    'checkbox' => ['label' => 'Casillas',    'icon' => 'fa-square-check','desc' => 'Seleccionar varias'],
    'date'     => ['label' => 'Fecha',       'icon' => 'fa-calendar',   'desc' => 'Fecha'],
    'scale'    => ['label' => 'Escala',      'icon' => 'fa-star',       'desc' => 'Escala de 1 a N'],
    'url'      => ['label' => 'URL',         'icon' => 'fa-link',       'desc' => 'Enlace web'],
    'tel'      => ['label' => 'Teléfono',    'icon' => 'fa-phone',      'desc' => 'Número de teléfono'],
    'time'     => ['label' => 'Hora',        'icon' => 'fa-clock',      'desc' => 'Hora del día'],
    'datetime-local' => ['label' => 'Fecha y hora', 'icon' => 'fa-calendar-check', 'desc' => 'Fecha con hora'],
    'matrix'   => ['label' => 'Matriz',      'icon' => 'fa-table',      'desc' => 'Matriz / escala Likert'],
    'nps'      => ['label' => 'NPS',         'icon' => 'fa-chart-column','desc' => 'Net Promoter Score 0-10'],
    'star'     => ['label' => 'Estrellas',    'icon' => 'fa-star-half-stroke','desc' => 'Calificación 1-5 (o 1-N)'],
    'range'    => ['label' => 'Rango',       'icon' => 'fa-sliders',    'desc' => 'Control deslizante'],
    'ranking'  => ['label' => 'Ranking',     'icon' => 'fa-list-ol',     'desc' => 'Ordenar opciones 1..N'],
    'file'     => ['label' => 'Archivo',     'icon' => 'fa-paperclip',   'desc' => 'Subir uno o varios archivos'],
];
?>
<div class="container px-lg-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-3">
        <div>
            <a href="/forms/<?= (int) $form['id'] ?>" class="text-decoration-none text-muted small"><i class="fa-solid fa-arrow-left me-1"></i>Volver</a>
            <h2 class="h4 fw-bold mb-0 mt-2"><i class="fa-solid fa-pen-nib me-2 text-primary"></i>Editor — <span id="builderTitleText"><?= View::escape($form['title']) ?></span></h2>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center app-head-actions">
            <button class="btn btn-primary app-btn-primary" type="button" id="btnAddQuestion" title="Agregar pregunta al final"><i class="fa-solid fa-plus me-1"></i>Pregunta</button>
            <div class="btn-group d-none d-sm-inline-flex" role="group" aria-label="Deshacer / rehacer">
                <button class="btn btn-outline-secondary" type="button" id="btnUndo" title="Deshacer (Ctrl+Z)"><i class="fa-solid fa-rotate-left"></i></button>
                <button class="btn btn-outline-secondary" type="button" id="btnRedo" title="Rehacer (Ctrl+Shift+Z)"><i class="fa-solid fa-rotate-right"></i></button>
            </div>
            <button class="btn btn-outline-secondary" type="button" id="btnLivePreview" title="Ver el formulario tal como quedará publicado"><i class="fa-solid fa-eye me-1"></i>Vista previa</button>
            <button class="btn btn-outline-secondary" type="button" id="btnFormSettings"><i class="fa-solid fa-gear me-1"></i>Configuración</button>
            <button class="btn btn-outline-secondary d-none d-md-inline-flex" type="button" id="btnPreviewUrl"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Abrir</button>
            <button class="btn btn-success app-btn-primary" type="button" id="btnSaveStructure"><i class="fa-solid fa-floppy-disk me-1"></i>Guardar</button>
        </div>
    </div>

    <?php if ($isGuardedForm): ?>
    <div class="gf-builder-guard-banner d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4" role="status" id="builderIntegrityBanner">
        <div class="d-flex align-items-start gap-2">
            <i class="fa-solid fa-shield-halved mt-1 gf-builder-guard-icon" aria-hidden="true"></i>
            <div class="small">
                <?php if ($responsesCount > 0): ?>
                    <strong>Este formulario ya tiene <?= number_format($responsesCount) ?> respuesta<?= $responsesCount === 1 ? '' : 's' ?> registrada<?= $responsesCount === 1 ? '' : 's' ?>.</strong>
                    Evita borrar preguntas, cambiar su tipo o eliminar opciones para no afectar la analítica histórica.
                <?php else: ?>
                    <strong>Este formulario está publicado (v<?= $schemaVersion ?>).</strong>
                    Los cambios estructurales se registrarán en el historial de versiones.
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <span class="gf-builder-pending-badge d-none" id="builderPendingConfirmBadge">
                <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>Cambios pendientes de confirmar
            </span>
            <span class="gf-version-pill" id="builderVersionBadge">v<?= $schemaVersion ?></span>
        </div>
    </div>
    <?php endif; ?>

    <div class="row g-4 builder-layout">
        <!-- Lienzo -->
        <div class="col-lg-9 mx-auto">
            <?php // El lienzo NO envuelve los campos en una tarjeta blanca: iba en
                  // `card bg-transparent`, que solo añadía padding y restaba ancho a
                  // los campos en pantalla pequeña. El encabezado editable sí es una
                  // tarjeta, como las preguntas, o quedaría suelto sobre el fondo. ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="mb-0">
                        <input type="text" class="form-control form-control-lg fw-bold app-title-input" id="builderTitle" value="<?= View::escape($form['title']) ?>" placeholder="Título del formulario">
                    </div>
                    <div class="mb-0 mt-3">
                        <textarea class="form-control" id="builderDescription" rows="2" placeholder="Descripción (opcional)"><?= View::escape($form['description']) ?></textarea>
                    </div>
                </div>
            </div>

            <div id="canvasFields" class="app-canvas d-flex flex-column gap-4"></div>

            <div id="emptyCanvas" class="text-center py-5 app-empty-canvas">
                <div class="app-empty-icon mb-3"><i class="fa-solid fa-file-circle-plus"></i></div>
                <p class="h6 fw-bold">Aún no hay preguntas</p>
                <p class="text-muted small">Agrega tu primera pregunta para empezar a armar la encuesta.</p>
                <button type="button" class="btn btn-primary app-btn-primary mt-2" id="btnEmptyAdd"><i class="fa-solid fa-plus me-1"></i>Agregar pregunta</button>
            </div>
        </div>

        <!-- Barra lateral flotante estilo Formularios de Google (escritorio) -->
        <div class="col-auto d-none d-lg-block">
            <aside class="gf-builder-rail" aria-label="Acciones rápidas del editor">
                <button type="button" class="gf-rail-action is-primary" data-gf-rail="add-question" title="Agregar pregunta">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                </button>
                <button type="button" class="gf-rail-action" data-gf-rail="add-section" title="Agregar sección">
                    <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                </button>
                <button type="button" class="gf-rail-action" data-gf-rail="add-page" title="Agregar salto de página">
                    <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                </button>
                <div class="gf-rail-divider" aria-hidden="true"></div>
                <button type="button" class="gf-rail-action" data-gf-rail="preview" title="Vista previa">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                </button>
                <button type="button" class="gf-rail-action" data-gf-rail="settings" title="Configuración">
                    <i class="fa-solid fa-gear" aria-hidden="true"></i>
                </button>
                <button type="button" class="gf-rail-action" data-gf-rail="save" title="Guardar formulario">
                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                </button>
            </aside>
        </div>

    </div>
</div>

<!-- F2: el engranaje de cada tarjeta abre este modal centrado, igual que el de
     agregar elemento (mismo dialog de Bootstrap: Esc, backdrop, focus y
     aria-modal). No hay columna de configuración: #settingsForm vive aquí
     desde el inicio, con sus mismos ids y listeners (ver docs/design.md §4.2). -->
<div class="modal fade" id="fieldSettingsModal" tabindex="-1" aria-hidden="true" aria-labelledby="fieldSettingsTitle">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header app-navbar text-white border-0 py-2">
                <div class="d-flex align-items-center gap-2 text-white flex-grow-1 min-w-0">
                    <span class="app-logo-sm"><i class="fa-solid fa-sliders"></i></span>
                    <span class="fw-semibold text-truncate" id="fieldSettingsTitle">Configuración del elemento</span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4" id="fieldSettingsHost">
                <div id="settingsForm">
                    <ul class="nav nav-pills nav-sm mb-3" role="tablist" aria-label="Opciones del campo">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabContent" type="button" role="tab" aria-selected="true">Contenido</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabLogic" type="button" role="tab" aria-selected="false">Mostrar si...</button>
                        </li>
                    </ul>
                    <div class="tab-content">
                    <div class="tab-pane fade show active" id="tabContent" role="tabpanel">
                    <input type="hidden" id="fieldId">
                    <div class="mb-3">
                        <label for="fieldTypeLabel" class="form-label small fw-semibold">Tipo</label>
                        <input type="text" class="form-control form-control-sm bg-light" id="fieldTypeLabel" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="fieldLabel" class="form-label small fw-semibold">Pregunta / Etiqueta</label>
                        <input type="text" class="form-control form-control-sm" id="fieldLabel" placeholder="Pregunta">
                    </div>
                    <div class="mb-3 d-none" id="fieldPlaceholderWrap">
                        <label for="fieldPlaceholder" class="form-label small fw-semibold">Placeholder</label>
                        <input type="text" class="form-control form-control-sm" id="fieldPlaceholder" placeholder="Texto de ejemplo">
                    </div>
                    <div class="mb-3 d-none" id="fieldHelpWrap">
                        <label for="fieldHelp" class="form-label small fw-semibold">Texto de ayuda</label>
                        <input type="text" class="form-control form-control-sm" id="fieldHelp" placeholder="Instrucción adicional">
                    </div>
                    <div class="mb-3 d-none" id="fieldOptionsWrap">
                        <label class="form-label small fw-semibold">Opciones</label>
                        <div id="optionsList" class="d-flex flex-column gap-2"></div>
                        <button type="button" class="btn btn-sm btn-outline-primary w-100 mt-2" id="btnAddOption"><i class="fa-solid fa-plus me-1"></i>Agregar opción</button>
                    </div>
                    <div class="mb-3 d-none" id="fieldMatrixWrap">
                        <label for="fieldMatrixRows" class="form-label small fw-semibold">Filas (una por línea)</label>
                        <textarea class="form-control form-control-sm mb-2" id="fieldMatrixRows" rows="3" placeholder="Enunciado por línea, ej.: Sabor&#10;Presentación"></textarea>
                        <label for="fieldMatrixCols" class="form-label small fw-semibold">Columnas / escala (una por línea)</label>
                        <textarea class="form-control form-control-sm" id="fieldMatrixCols" rows="2" placeholder="Ej.: Muy en desacuerdo&#10;En desacuerdo&#10;De acuerdo&#10;Muy de acuerdo"></textarea>
                    </div>
                    <div class="mb-3 d-none" id="fieldRankingHintWrap">
                        <p class="text-muted small mb-0"><i class="fa-solid fa-list-ol me-1"></i>El participante ordenará las opciones de <strong>1 (más importante)</strong> a <strong>N</strong>. Define las opciones en la lista de arriba.</p>
                    </div>
                    <div class="mb-3 d-none" id="fieldScaleWrap">
                        <label for="fieldScaleMax" class="form-label small fw-semibold">Escala máxima</label>
                        <input type="number" class="form-control form-control-sm" id="fieldScaleMax" min="2" max="10" value="5">
                    </div>
                    <div class="mb-3 d-none" id="fieldFileWrap">
                        <label for="valFileAccept" class="form-label small fw-semibold">Extensiones permitidas</label>
                        <input type="text" class="form-control form-control-sm mb-2" id="valFileAccept" placeholder="Ej.: pdf, docx, png">
                        <p class="form-text">Vacío = todos los formatos permitidos por el servidor. No se pueden agregar ejecutables ni HTML/SVG.</p>
                        <label for="valFileMaxSize" class="form-label small fw-semibold">Tamaño máximo por archivo (MB)</label>
                        <input type="number" class="form-control form-control-sm mb-2" id="valFileMaxSize" min="1" max="100" placeholder="10">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="valFileMultiple">
                            <label class="form-check-label small" for="valFileMultiple">Permitir varios archivos</label>
                        </div>
                        <p class="form-text mb-0" id="valFileLimitsHint"></p>
                    </div>
                    <div class="mb-3 d-none" id="fieldValidationWrap">
                        <label class="form-label small fw-semibold">Validaciones</label>
                        <p class="form-text">Lo que el campo acepte. Lo que quede fuera se rechaza al enviar, con el mensaje que ponga quien responde.</p>
                        <div class="row g-2">
                            <div class="col-6 d-none" id="valMinWrap">
                                <label class="form-label small mb-1" for="valMin">Mínimo</label>
                                <input type="number" class="form-control form-control-sm" id="valMin" placeholder="Ej: 1">
                            </div>
                            <div class="col-6 d-none" id="valMaxWrap">
                                <label class="form-label small mb-1" for="valMax">Máximo</label>
                                <input type="number" class="form-control form-control-sm" id="valMax" placeholder="Ej: 5">
                            </div>
                            <div class="col-6 d-none" id="valMinLenWrap">
                                <label class="form-label small mb-1" for="valMinLen">Caracteres mínimos</label>
                                <input type="number" class="form-control form-control-sm" id="valMinLen" placeholder="Ej: 10">
                            </div>
                            <div class="col-6 d-none" id="valMaxLenWrap">
                                <label class="form-label small mb-1" for="valMaxLen">Caracteres máximos</label>
                                <input type="number" class="form-control form-control-sm" id="valMaxLen" placeholder="Ej: 280">
                            </div>
                        </div>
                        <p class="form-text mb-0 d-none" id="valScaleHint"></p>
                    </div>
                    <!-- P8: quiz (respuesta correcta) y barajado de opciones -->
                    <div class="mb-3 d-none" id="fieldQuizWrap">
                        <label for="quizAnswer" class="form-label small fw-semibold">Respuesta correcta</label>
                        <input type="text" class="form-control form-control-sm" id="quizAnswer" placeholder="Valor exacto esperado">
                        <div class="text-muted mt-1" style="font-size:.72rem">Pregunta de quiz: suma un punto si coincide con la respuesta. En opciones múltiples separa las correctas con comas.</div>
                    </div>
                    <div class="form-check form-switch mb-3 d-none" id="fieldShuffleWrap">
                        <input class="form-check-input" type="checkbox" id="fieldShuffleOps">
                        <label class="form-check-label small" for="fieldShuffleOps">Barajar opciones (cada participante las ve en distinto orden)</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="fieldRequired">
                        <label class="form-check-label small" for="fieldRequired">Campo obligatorio</label>
                    </div>
                    <div class="form-check form-switch mb-3 d-none" id="fieldPageHeaderWrap">
                        <input class="form-check-input" type="checkbox" id="fieldPageHeader">
                        <label class="form-check-label small" for="fieldPageHeader">Mostrar la cabecera de esta p&aacute;gina</label>
                        <div class="text-muted mt-1" style="font-size:.72rem">Es el bloque con icono, t&iacute;tulo y descripci&oacute;n que abre el paso. Si lo desactivas, el paso se sigue existiendo y sigue contando en la barra de progreso y en el pie: lo que no se pinta es esa cabecera.</div>
                        <div class="text-danger mt-1 d-none" id="pageHeaderHint" role="status" style="font-size:.72rem">Este paso todav&iacute;a no tiene t&iacute;tulo ni descripci&oacute;n, as&iacute; que la cabecera no tendr&iacute;a nada que mostrar y saldr&aacute; vac&iacute;a. El interruptor decide <em>si</em> se pinta, no <em>qu&eacute;</em> dice: escribe el t&iacute;tulo de la p&aacute;gina o a&ntilde;ade una descripci&oacute;n arriba para que se vea.</div>
                    </div>
                    <div class="form-check form-switch mb-3" id="fieldPiiWrap">
                        <input class="form-check-input" type="checkbox" id="fieldPii">
                        <label class="form-check-label small" for="fieldPii">Contiene datos personales</label>
                        <div class="text-muted mt-1" style="font-size:.72rem">Las respuestas de este campo saldr&aacute;n enmascaradas (IP, navegador y valor) para quien no tenga el permiso <code>responses.pii</code>. M&aacute;rcalo si pide un nombre, un tel&eacute;fono, un correo, un documento o una direcci&oacute;n.</div>
                        <div class="alert alert-warning py-2 px-2 mt-2 mb-0 d-none" id="piiSuggestWrap" role="status" style="font-size:.72rem">
                            <div id="piiSuggestText"></div>
                            <button type="button" class="btn btn-sm btn-outline-warning mt-1" id="btnPiiSuggest"><i class="fa-solid fa-shield-halved me-1"></i>S&iacute;, es dato personal</button>
                            <button type="button" class="btn btn-sm btn-link text-muted mt-1" id="btnPiiDismiss">No es</button>
                        </div>
                    </div>
                    </div>
                    <div class="tab-pane fade" id="tabLogic" role="tabpanel">
                        <div class="card border-0 shadow-sm mb-3" id="logicWrap">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center gap-1 mb-1">
                                    <i class="fa-solid fa-code-branch text-primary"></i>
                                    <label class="form-label small fw-semibold mb-0">Mostrar si...</label>
                                </div>
                                <p class="text-muted mb-0" id="logicHowThis" style="font-size:.72rem">Este campo aparecerá solo si se cumplen las condiciones de abajo (seg&uacute;n las respuestas de otra pregunta).</p>
                                <div class="alert alert-info py-2 px-3 small mb-0 mt-2 d-none" id="logicInheritedNote" role="status"></div>
                                <div class="text-muted small mb-0 mt-2 d-none" id="logicEmptyHint"></div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="small fw-semibold mb-1">Condiciones</div>
                            <div id="logicRulesList" class="d-flex flex-column gap-1"></div>
                        </div>
                        <div class="mb-3">
                            <div class="small fw-semibold mb-2">Agregar condición</div>
                            <div class="card border-0 bg-light">
                                <div class="card-body p-2">
                                    <div class="d-none mb-2" id="logicCombinerWrap">
                                        <div class="form-check form-check-inline mb-0 me-2">
                                            <input class="form-check-input" type="radio" name="logicOperator" id="logicOpAll" value="all" checked>
                                            <label class="form-check-label small" for="logicOpAll">Todas (Y)</label>
                                        </div>
                                        <div class="form-check form-check-inline mb-0">
                                            <input class="form-check-input" type="radio" name="logicOperator" id="logicOpAny" value="any">
                                            <label class="form-check-label small" for="logicOpAny">Cualquiera (O)</label>
                                        </div>
                                    </div>
                                    <select class="form-select form-select-sm mb-2" id="logicField" aria-label="Campo consultado"></select>
                                    <div class="d-flex gap-2 mb-2">
                                        <select class="form-select form-select-sm flex-grow-1" id="logicOp" aria-label="Operador"></select>
                                        <input type="text" class="form-control form-control-sm flex-grow-1" id="logicValue" list="logicDatalist" placeholder="Valor">
                                        <datalist id="logicDatalist"></datalist>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary w-100" id="btnAddLogic"><i class="fa-solid fa-plus me-1"></i>Agregar condición</button>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-warning py-2 px-3 small mb-0 mt-2 d-none" id="logicForwardWarn" role="alert">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>La condición hace referencia a una pregunta que aparece más abajo. Puede que aún no esté respondida cuando se evalúe.
                        </div>
                    </div>
                    </div>
                    <div class="d-flex flex-column gap-2 mt-3">
                        <p class="text-muted small mb-0"><i class="fa-solid fa-circle-info me-1"></i>Los cambios se aplican y guardan automáticamente mientras escribes.</p>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-danger btn-sm flex-grow-1" id="btnDeleteField"><i class="fa-solid fa-trash me-1"></i>Eliminar campo</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="livePreviewModal" tabindex="-1" aria-hidden="true" aria-labelledby="livePreviewTitle">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 overflow-hidden">
            <div class="modal-header app-navbar text-white border-0 py-2">
                <div class="d-flex align-items-center gap-2 text-white">
                    <span class="app-logo-sm"><i class="fa-solid fa-eye"></i></span>
                    <span class="fw-semibold" id="livePreviewTitle">Vista previa</span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0 vf-preview-scroll fill-body" style="padding:0!important">
                <div class="fill-container py-4 px-2 px-sm-3" id="livePreviewContent"></div>
            </div>
        </div>
    </div>
</div>

<?php
$helpButton = static fn(string $html, string $label = 'Qué hace este ajuste'): string => \App\Core\View::help($html, $label);
$ownerId = isset($form['user_id']) && (int) $form['user_id'] > 0 ? (int) $form['user_id'] : null;
$brandName = View::brandNameFor($ownerId);
$brandColor = \App\Core\Brand::withUser($ownerId, static fn (): string => \App\Core\Brand::color());
?>

<div class="modal fade" id="formSettingsModal" tabindex="-1" aria-hidden="true" aria-labelledby="formSettingsTitle">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 gf-settings-modal">
            <div class="modal-header app-navbar text-white border-0 py-3 px-4">
                <div class="d-flex align-items-center gap-2 text-white flex-grow-1 min-w-0">
                    <span class="app-logo-sm"><i class="fa-solid fa-gear"></i></span>
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate" id="formSettingsTitle">Configuración del formulario</div>
                        <div class="gf-modal-subtitle">Estos ajustes se guardan junto con la estructura. El acceso, fechas y cupo están en la ficha del formulario.</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <section class="gf-modal-section mb-4" aria-label="Apariencia">
                    <div class="gf-modal-section-head">
                        <i class="fa-solid fa-palette" aria-hidden="true"></i>
                        <span>Apariencia</span>
                    </div>

                    <div class="gf-brand-inherit-card mb-3">
                        <div class="gf-brand-inherit-main">
                            <span class="gf-brand-inherit-logo-wrap"><?= View::brandLogoFor($ownerId, 'gf-brand-inherit-logo') ?></span>
                            <div class="min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="gf-brand-inherit-name"><?= View::escape($brandName) ?></span>
                                    <span class="gf-brand-swatch-pill">
                                        <span class="gf-brand-swatch-dot" aria-hidden="true"></span>
                                        <span><?= View::escape($brandColor) ?></span>
                                    </span>
                                    <span class="gf-brand-sample-btn" aria-hidden="true">Enviar</span>
                                </div>
                                <p class="gf-brand-inherit-desc mb-0">
                                    Este formulario hereda automáticamente el color principal, el fondo claro y el logo configurados en tu cuenta.
                                </p>
                            </div>
                        </div>
                        <a href="/account/brand" class="gf-brand-config-link text-decoration-none">
                            <span>Configurar marca</span>
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>

                    <div class="gf-font-picker-row">
                        <div class="gf-font-picker-head">
                            <label for="stFont" class="form-label small fw-semibold mb-0">Fuente del formulario</label>
                            <span class="form-text m-0" id="stFontNote" role="status"></span>
                        </div>
                        <select class="form-select form-select-sm" id="stFont">
                            <option value="">Predeterminada</option>
                            <?php foreach (FormSettings::fonts() as $familia => $archivo): ?>
                            <option value="<?= View::escape($familia) ?>"><?= View::escape($familia) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="gf-font-picker-note mt-1">Se sirve localmente desde esta instalación, sin servicios externos.</div>
                    </div>
                </section>

                <section class="gf-modal-section" aria-label="Comportamiento">
                    <div class="gf-modal-section-head">
                        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                        <span>Comportamiento</span>
                    </div>

                    <div class="gf-modal-subhead">Experiencia y evaluación</div>
                    <div class="gf-setting-tiles-grid mb-3">
                        <label class="gf-setting-tile" for="stQuizEnabled">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Modo quiz</span>
                                <span class="gf-setting-tile-desc">Muestra respuestas correctas y puntuación al finalizar.</span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stQuizEnabled">
                            </span>
                        </label>

                        <label class="gf-setting-tile" for="stRandQuestions">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Aleatorizar preguntas</span>
                                <span class="gf-setting-tile-desc">Cada persona ve las preguntas en un orden distinto.</span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stRandQuestions">
                            </span>
                        </label>

                        <label class="gf-setting-tile" for="stAdvanceAuto">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Avanzar solo al responder</span>
                                <span class="gf-setting-tile-desc">Pasa al siguiente paso al completar las obligatorias.</span>
                                <span class="gf-setting-tile-hint" id="stAdvanceHint" role="status"></span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stAdvanceAuto">
                            </span>
                        </label>
                    </div>

                    <div class="gf-modal-subhead">Distribución y seguridad</div>
                    <div class="gf-setting-tiles-grid">
                        <label class="gf-setting-tile" for="stEmbedEnabled">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Permitir embeber (iframe)</span>
                                <span class="gf-setting-tile-desc">Habilita el código para incrustar el formulario en otra web.</span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stEmbedEnabled">
                            </span>
                        </label>

                        <label class="gf-setting-tile" for="stHoneypotEnabled">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Anti-spam (honeypot)</span>
                                <span class="gf-setting-tile-desc">Trampa invisible que descarta envíos automáticos de bots.</span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stHoneypotEnabled">
                            </span>
                        </label>

                        <label class="gf-setting-tile" for="stAntiBotEnabled">
                            <span class="gf-setting-tile-copy">
                                <span class="gf-setting-tile-title">Verificación bot (Turnstile)<?= $helpButton('<strong>Actívalo solo si ya hay claves de Cloudflare en el servidor.</strong> Sin ellas el formulario deja de mostrarse a todo el mundo, no solo a los bots.') ?></span>
                                <span class="gf-setting-tile-desc">Requiere claves de Cloudflare configuradas en el servidor.</span>
                            </span>
                            <span class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="stAntiBotEnabled">
                            </span>
                        </label>
                    </div>
                </section>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary app-btn-primary" id="btnSaveSettings"><i class="fa-solid fa-check me-1"></i>Guardar configuración</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addFieldModal" tabindex="-1" aria-hidden="true" aria-labelledby="addFieldTitle">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header app-navbar text-white border-0 py-2">
                <div class="d-flex align-items-center gap-2 text-white">
                    <span class="app-logo-sm"><i class="fa-solid fa-plus"></i></span>
                    <span class="fw-semibold" id="addFieldTitle">Agregar elemento</span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4" id="addFieldHint">Elige el tipo de elemento que quieres agregar al formulario.</p>

                <h6 class="app-type-grid-title" data-vf-structural-part><i class="fa-solid fa-layer-group me-1"></i>Estructura</h6>
                <div class="app-type-grid mb-4" data-vf-structural-part>
                    <?php foreach ($fieldTypes as $type => $info): if (!in_array($type, ['section', 'page'], true)) continue; ?>
                    <button type="button" class="app-type-tile app-type-tile-structural" data-type="<?= View::escape($type) ?>" data-structural="1">
                        <span class="app-palette-icon"><i class="fa-solid <?= View::escape($info['icon']) ?>"></i></span>
                        <span class="app-type-tile-label"><?= View::escape($info['label']) ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>

                <h6 class="app-type-grid-title"><i class="fa-solid fa-list-check me-1"></i>Tipos de pregunta</h6>
                <div class="app-type-grid">
                    <?php foreach ($fieldTypes as $type => $info): if (in_array($type, ['section', 'page'], true)) continue; ?>
                    <button type="button" class="app-type-tile" data-type="<?= View::escape($type) ?>">
                        <span class="app-palette-icon"><i class="fa-solid <?= View::escape($info['icon']) ?>"></i></span>
                        <span class="app-type-tile-label"><?= View::escape($info['label']) ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal de confirmación de cambios destructivos (formularios con respuestas) -->
<div class="modal fade" id="breakingChangesModal" tabindex="-1" aria-hidden="true" aria-labelledby="breakingChangesTitle">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <span class="gf-breaking-icon"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span>
                    <h5 class="modal-title h6 fw-bold mb-0" id="breakingChangesTitle">Confirmar cambios destructivos</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-3">
                <p class="small text-muted mb-3">
                    Este formulario ya tiene <strong><?= number_format($responsesCount) ?> respuesta<?= $responsesCount === 1 ? '' : 's' ?></strong>.
                    Los siguientes cambios pueden eliminar datos asociados o alterar la analítica histórica:
                </p>
                <ul class="gf-breaking-list list-unstyled mb-3" id="breakingChangesList"></ul>
                <p class="small text-muted mb-0">
                    Si solo necesitas añadir preguntas nuevas o corregir textos, puedes cancelar y mantener intactas las preguntas existentes.
                </p>
            </div>
            <div class="modal-footer border-0 pt-1">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-danger" id="btnConfirmBreakingSave">
                    <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Confirmar y guardar de todas formas
                </button>
            </div>
        </div>
    </div>
</div>

<div id="builderApp"
     data-form-id="<?= (int) $form['id'] ?>"
     data-slug="<?= View::escape($form['slug']) ?>"
     data-fields="<?= View::escape($formFields) ?>"
     data-live-fields="<?= View::escape($liveFieldsJson) ?>"
     data-responses-count="<?= $responsesCount ?>"
     data-schema-version="<?= $schemaVersion ?>"
     data-settings="<?= View::escape($formSettingsJson) ?>"
     data-upload-limits="<?= View::escape($uploadLimits) ?>"
     data-csrf="<?= View::escape(\App\Core\Csrf::token()) ?>"
     data-vf-has-draft="<?= ($hasDraft ?? false) ? '1' : '0' ?>"
     data-status="<?= View::escape($form['status']) ?>"></div>

<p class="text-muted small text-center mb-0 mt-5 d-none d-md-block">
    <i class="fa-solid fa-keyboard me-1"></i>Atajos: <kbd>Ctrl</kbd>+<kbd>S</kbd> guardar · <kbd>Ctrl</kbd>+<kbd>Z</kbd> deshacer · <kbd>Ctrl</kbd>+<kbd>D</kbd> duplicar · <kbd>Supr</kbd> eliminar · <kbd>Esc</kbd> cerrar selección · los cambios se guardan como borrador hasta que pulsas «Guardar»
</p>

<script src="<?= View::asset('js/sortable.min.js') ?>" defer></script>
<script src="<?= View::asset('js/builder.js') ?>" defer></script>