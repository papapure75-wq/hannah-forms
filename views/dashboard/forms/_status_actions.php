<?php

use App\Core\View;
/**
 * Fila de acciones de la ficha (`/forms/{id}`): guardar, revisión, estado y
 * eliminar.
 *
 * Es UN partial para toda la fila, y no uno por bloque de estado, por una
 * razón de maquetación: los huecos que se actualizan tienen que ser hijos
 * DIRECTOS de la `.row` (Bootstrap solo reparte el ancho a `.row > *`, así que
 * un `<div>` alrededor se comería la línea entera). Meter cada bloque de
 * estado en su `<div id="…">` obligaba o bien a `display: contents` —Bootstrap
 * no trae utility y había que escribirla— o bien a una fila por bloque, que
 * partía los botones en varias líneas. Con la fila entera como hueco, los
 * `<div id>` quedan fuera de la `.row` y el reparto sigue siendo el de siempre.
 *
 * El otro motivo es el que importa: los cuatro bloques de la fila leen
 * `forms.status`, así que un POST de estado tiene que poder repintarlos TODOS.
 * Con un solo hueco, «se repinta todo» es una propiedad de la estructura y no
 * una lista de acordarse.
 *
 * Variables: `$form`, `$reviewRequired`, `$canReview`, `$canDelete`.
 */
$reviewRequired = $reviewRequired ?? false;
$canReview = $canReview ?? false;
$canDelete = $canDelete ?? false;
$inReview = $form['status'] === 'in_review';
$mainSlot = ($form['status'] === 'draft' && !$reviewRequired) || $form['status'] === 'approved' || $form['status'] === 'published' || $form['status'] === 'closed';
?>
<div class="gf-ficha-actions-bar">
    <div class="gf-ficha-actions-left">
        <?php if ($canDelete): ?>
        <form method="post" action="/forms/<?= (int) $form['id'] ?>/delete" id="formDelete" data-vf-async="slots" class="m-0"
              data-confirm="¿Mover este formulario a la papelera? Dejará de estar disponible al público, pero podrás restaurarlo junto con sus respuestas."
              data-confirm-ok="Mover a papelera">
            <?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn gf-btn-danger-ghost app-form-cta"><i class="fa-solid fa-trash me-1"></i>Eliminar</button>
        </form>
        <?php endif; ?>
    </div>

    <div class="gf-ficha-actions-right">
        <?php if ($inReview && !$canReview): ?>
        <div class="alert alert-info mb-0 py-2 px-3 small d-flex align-items-center gf-ficha-review-note">
            <i class="fa-solid fa-hourglass-half me-2"></i>Esperando revisión. Volverá al borrador o quedará aprobado.
        </div>
        <?php endif; ?>

        <button type="submit" form="formUpdate" class="btn btn-primary app-btn-primary app-form-cta gf-ficha-save-btn">
            <i class="fa-solid fa-floppy-disk me-1"></i>Guardar
        </button>

        <?php if ($form['status'] === 'draft' && $reviewRequired): ?>
        <form method="post" action="/forms/<?= (int) $form['id'] ?>/review/send" id="formSendReview" data-vf-async="slots" class="m-0">
            <?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-info app-form-cta gf-ficha-state-btn"><i class="fa-solid fa-paper-plane me-1"></i>Enviar a revisión</button>
        </form>
        <?php endif; ?>

        <?php if ($form['status'] === 'in_review' && $canReview): ?>
        <form method="post" action="/forms/<?= (int) $form['id'] ?>/review/return" id="formReturnReview" data-vf-async="slots" class="m-0"
              data-confirm="¿Devolver este formulario al dueño como borrador? No se publicará."
              data-confirm-ok="Devolver" data-confirm-tone="primary" data-confirm-reason>
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="reason" value="">
            <button type="submit" class="btn btn-outline-warning app-form-cta gf-ficha-state-btn"><i class="fa-solid fa-rotate-left me-1"></i>Devolver</button>
        </form>
        <form method="post" action="/forms/<?= (int) $form['id'] ?>/review/approve" id="formApprove" data-vf-async="slots" class="m-0"
              data-confirm="¿Aprobar este formulario? Quedará listo para publicar; su propietario decidirá cuándo sale al público."
              data-confirm-ok="Aprobar" data-confirm-tone="primary">
            <?= \App\Core\Csrf::field() ?>
            <button type="submit" class="btn btn-success app-form-cta gf-btn-emerald"><i class="fa-solid fa-check me-1"></i>Aprobar</button>
        </form>
        <?php endif; ?>

        <?php if ($mainSlot): ?>
            <?php if ($form['status'] === 'draft' && !$reviewRequired): ?>
            <form method="post" action="/forms/<?= (int) $form['id'] ?>/publish" id="formPublishActions" data-vf-async="slots" class="m-0"
                  data-confirm="¿Publicar este formulario? Quedará visible para quien tenga el enlace."
                  data-confirm-ok="Publicar" data-confirm-tone="primary">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-success app-form-cta gf-btn-emerald"><i class="fa-solid fa-globe me-1"></i>Publicar</button>
            </form>
            <?php endif; ?>
            <?php if ($form['status'] === 'approved'): ?>
            <form method="post" action="/forms/<?= (int) $form['id'] ?>/publish" id="formPublishApproved" data-vf-async="slots" class="m-0"
                  data-confirm="¿Publicar este formulario? Quedará visible para quien tenga el enlace."
                  data-confirm-ok="Publicar" data-confirm-tone="primary">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-success app-form-cta gf-btn-emerald"><i class="fa-solid fa-globe me-1"></i>Publicar</button>
            </form>
            <?php endif; ?>
            <?php if ($form['status'] === 'published'): ?>
            <form method="post" action="/forms/<?= (int) $form['id'] ?>/close" id="formClose" data-vf-async="slots" class="m-0"
                  data-confirm="¿Cerrar este formulario? Ya no se podrán enviar nuevas respuestas."
                  data-confirm-ok="Cerrar" data-confirm-tone="primary">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-outline-secondary app-form-cta gf-ficha-state-btn"><i class="fa-solid fa-lock me-1"></i>Cerrar</button>
            </form>
            <?php endif; ?>
            <?php if ($form['status'] === 'closed'): ?>
            <form method="post" action="/forms/<?= (int) $form['id'] ?>/publish" id="formReopenActions" data-vf-async="slots" class="m-0"
                  data-confirm="¿Reabrir este formulario? Volverá a aceptar respuestas con el mismo enlace."
                  data-confirm-ok="Reabrir" data-confirm-tone="primary">
                <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-success app-form-cta gf-btn-emerald"><i class="fa-solid fa-globe me-1"></i>Reabrir</button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
