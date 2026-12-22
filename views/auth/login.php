<?php
use App\Core\View;
?>
<form method="post" action="/login" class="needs-validation" novalidate>
    <?= \App\Core\Csrf::field() ?>
    <div class="mb-3">
        <label for="email" class="form-label fw-medium">Correo electrónico</label>
        <div class="input-group">
            <span class="input-group-text app-input-icon"><i class="fa-solid fa-envelope"></i></span>
            <input type="email" class="form-control" id="email" name="email" placeholder="tucorreo@ejemplo.com" required autofocus>
        </div>
    </div>
    <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center">
            <label for="password" class="form-label fw-medium">Contraseña</label>
            <a href="/forgot-password" class="small text-decoration-none">¿Olvidaste tu contraseña?</a>
        </div>
        <div class="input-group">
            <span class="input-group-text app-input-icon"><i class="fa-solid fa-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" required>
            <button type="button" class="btn btn-outline-secondary app-pwd-toggle" data-vf-toggle-password="#password" aria-label="Mostrar contraseña" aria-pressed="false" title="Mostrar contraseña">
                <i class="fa-regular fa-eye" aria-hidden="true"></i>
            </button>
        </div>
    </div>
    <div class="d-grid gap-2 mt-4">
        <button type="submit" class="btn btn-primary btn-lg auth-btn-pill">
            <i class="fa-solid fa-right-to-bracket me-1"></i> Iniciar sesión
        </button>
    </div>
</form>
