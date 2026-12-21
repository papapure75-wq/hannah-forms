<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;

$returnTo = (string) ($returnTo ?? '/dashboard');
$canGlobal = Auth::can('admin.access');
?>
<div class="modal fade" id="saveTemplateModal" tabindex="-1" aria-labelledby="saveTemplateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="/forms/0/save-template" class="modal-content border-0 gf-settings-modal" id="saveTemplateForm" data-vf-live-save-template>
            <?= Csrf::field() ?>
            <input type="hidden" name="return_to" value="<?= View::escape($returnTo) ?>">
            <div class="modal-header app-navbar text-white border-0 py-3 px-4">
                <div class="d-flex align-items-center gap-2 text-white min-w-0">
                    <span class="app-logo-sm"><i class="fa-solid fa-bookmark"></i></span>
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate" id="saveTemplateModalLabel">Guardar como plantilla</div>
                        <div class="gf-modal-subtitle">Se guarda solo la estructura (sin respuestas ni participantes).</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label for="saveTplName" class="form-label small fw-semibold">Nombre de la plantilla</label>
                    <input type="text" class="form-control" id="saveTplName" name="name" maxlength="190" required placeholder="Ej.: Encuesta de clima laboral">
                </div>
                <div class="mb-3">
                    <label for="saveTplDesc" class="form-label small fw-semibold">Descripción breve</label>
                    <textarea class="form-control" id="saveTplDesc" name="description" rows="2" maxlength="500" placeholder="Para qué sirve esta plantilla (opcional)"></textarea>
                </div>
                <?php if ($canGlobal): ?>
                <div class="gf-tpl-scope-box">
                    <div class="small fw-semibold mb-2">Disponibilidad</div>
                    <div class="d-flex flex-column gap-2">
                        <label class="gf-tpl-scope-option" for="saveTplScopePersonal">
                            <input class="form-check-input mt-0" type="radio" name="scope" id="saveTplScopePersonal" value="personal" checked>
                            <span>
                                <span class="d-block small fw-semibold">Solo para mí (personal)</span>
                                <span class="d-block text-muted gf-tpl-scope-help">Solo aparece en tu pestaña «Mis plantillas».</span>
                            </span>
                        </label>
                        <label class="gf-tpl-scope-option" for="saveTplScopeGlobal">
                            <input class="form-check-input mt-0" type="radio" name="scope" id="saveTplScopeGlobal" value="global">
                            <span>
                                <span class="d-block small fw-semibold">Disponible para toda la instancia (global)</span>
                                <span class="d-block text-muted gf-tpl-scope-help">Cualquier usuario autenticado podrá crear formularios a partir de ella.</span>
                            </span>
                        </label>
                    </div>
                </div>
                <?php else: ?>
                <input type="hidden" name="scope" value="personal">
                <?php endif; ?>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary app-btn-primary">
                    <i class="fa-solid fa-bookmark me-1"></i>Guardar plantilla
                </button>
            </div>
        </form>
    </div>
</div>
