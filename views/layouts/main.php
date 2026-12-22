<?php
use App\Core\Auth;
use App\Core\Brand;
use App\Core\View;

$currentUser = Auth::user();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$appName = Brand::name();

// Aviso de actualización: solo para el rol `admin` del sistema. Se come
// cualquier error (BD a medio migrar, lock ilegible) porque un banner no puede
// tumbar la pantalla que el usuario ha pedido. La comprobación es de solo
// lectura: no aplica nada.
$avisoActualizacion = null;
if (($currentUser['role_name'] ?? '') === 'admin') {
    try {
        $vfUpdater = new \App\Services\Updater(\App\Core\Config::all(), dirname(__DIR__, 2));
        $vfEstado = $vfUpdater->estado();
        if ($vfEstado['puede_actualizar']) {
            $avisoActualizacion = $vfEstado;
        }
    } catch (\Throwable $e) {
        $avisoActualizacion = null;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= View::escape($pageDescription ?? 'VanillaForms — sistema de formularios web simple y rápido.') ?>">
    <meta property="og:title" content="<?= isset($pageTitle) ? View::escape($pageTitle) . ' — ' : '' ?><?= View::escape($appName) ?>">
    <meta property="og:description" content="<?= View::escape($pageDescription ?? 'VanillaForms — sistema de formularios web simple y rápido.') ?>">
    <meta property="og:type" content="website">
    <title><?= isset($pageTitle) ? View::escape($pageTitle) . ' — ' : '' ?><?= View::escape($appName) ?></title>
    <?= View::favicon() ?>
    <link rel="stylesheet" href="<?= View::asset('css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= View::asset('css/all.min.css') ?>">
    <link rel="stylesheet" href="<?= View::asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= View::asset('css/theme-gf.css') ?>">
    <?= View::brandStyle() ?>
</head>
<?php // `data-csrf` es el token global del panel: `app.js` lo lee para mandarlo
      // en `X-CSRF-Token` en los POST que se hacen por fetch SIN formulario
      // (un `FormData` de un formulario ya lleva su `_token`). Vive en `<body>`
      // y no en cada tarjeta porque el token es de la SESIÓN, no de la vista:
      // duplicarlo por pantalla era una forma de que se quedara viejo en un
      // trozo y pareciera un fallo de CSRF que no existe. Las páginas públicas
      // del fill no pasan por este layout (`View::render(..., null)`). ?>
<body data-csrf="<?= View::escape(\App\Core\Csrf::token()) ?>">
<?php
$vfAdminItems = array_filter(
    \App\Core\AdminNavigation::adminItems(),
    static fn (array $item): bool => $currentUser && \App\Core\Auth::can($item['permission'])
);
$vfSettingsItems = array_filter(
    \App\Core\AdminNavigation::settingsItems(),
    static fn (array $item): bool => $currentUser && \App\Core\Auth::can($item['permission'])
);
$vfAdminActive = \App\Core\AdminNavigation::adminActiveKey($currentPath);
$vfSettingsActive = \App\Core\AdminNavigation::settingsActiveKey($currentPath);
$vfHasAdminMenu = $vfAdminItems !== [] || $vfSettingsItems !== [];
$vfIsAdminArea = $vfAdminActive !== null || $vfSettingsActive !== null;
$vfIsFormsArea = $currentPath === '/dashboard' || str_starts_with($currentPath, '/forms');

$headerInitials = '';
if ($currentUser !== null) {
    $hParts = preg_split('/\s+/', trim((string) ($currentUser['name'] ?? ''))) ?: [];
    foreach (array_slice($hParts, 0, 2) as $hp) {
        if ($hp !== '') {
            $headerInitials .= mb_strtoupper(mb_substr($hp, 0, 1));
        }
    }
    if ($headerInitials === '') {
        $headerInitials = 'U';
    }
}
?>
<div class="app-shell gf-shell-topnav">
    <?php // En pantallas < lg este cajón (`offcanvas-lg offcanvas-start`) actúa como
          // drawer móvil accesible sin JS propio; en escritorio (`lg+`) se oculta
          // (`d-lg-none`) y la navegación vive exclusivamente en la barra superior. ?>
    <aside class="app-sidebar offcanvas-lg offcanvas-start d-lg-none" id="appSidebar" tabindex="-1" aria-label="Navegación móvil">
        <div class="app-sidebar-inner d-flex flex-column">
            <div class="offcanvas-header app-sidebar-close d-flex align-items-center justify-content-between">
                <a class="gf-brand text-decoration-none" href="/">
                    <span class="gf-brand-mark"><?= View::brandLogo('gf-brand-logo') ?></span>
                    <span class="gf-brand-name"><?= View::escape($appName) ?></span>
                </a>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="Cerrar la navegación"></button>
            </div>
            <ul class="nav flex-column app-sidebar-nav">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPath === '/' ? 'active' : '' ?>" href="/">
                        <i class="fa-solid fa-house" aria-hidden="true"></i>
                        <span class="app-sidebar-label">Inicio</span>
                    </a>
                </li>
                <?php if ($currentUser && \App\Core\Auth::can('dashboard.view')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $vfIsFormsArea ? 'active' : '' ?>" href="/dashboard">
                        <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
                        <span class="app-sidebar-label">Mis formularios</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($currentUser && \App\Core\Auth::can('forms.review')): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPath === '/review' ? 'active' : '' ?>" href="/review">
                        <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
                        <span class="app-sidebar-label">Revisión</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($vfAdminItems !== []): ?>
                <li class="nav-item app-sidebar-group">
                    <details<?= $vfAdminActive !== null ? ' open' : '' ?>>
                        <summary class="app-sidebar-group-toggle<?= $vfAdminActive !== null ? ' active' : '' ?>">
                            <i class="fa-solid fa-user-gear" aria-hidden="true"></i>
                            <span class="app-sidebar-label">Administración</span>
                            <i class="fa-solid fa-chevron-down app-sidebar-group-caret" aria-hidden="true"></i>
                        </summary>
                        <ul class="list-unstyled app-sidebar-subnav">
                            <?php foreach ($vfAdminItems as $vfKey => $vfItem): ?>
                            <li>
                                <a class="app-sidebar-sublink <?= $vfAdminActive === $vfKey ? 'active' : '' ?>" href="<?= View::escape($vfItem['path']) ?>" title="<?= View::escape($vfItem['label']) ?>"<?= $vfAdminActive === $vfKey ? ' aria-current="page"' : '' ?>>
                                    <i class="fa-solid <?= View::escape($vfItem['icon']) ?>" aria-hidden="true"></i>
                                    <span><?= View::escape($vfItem['label']) ?></span>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                </li>
                <?php endif; ?>
                <?php if ($vfSettingsItems !== []): ?>
                <li class="nav-item app-sidebar-group">
                    <details<?= $vfSettingsActive !== null ? ' open' : '' ?>>
                        <summary class="app-sidebar-group-toggle<?= $vfSettingsActive !== null ? ' active' : '' ?>">
                            <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                            <span class="app-sidebar-label">Ajustes de la instancia</span>
                            <i class="fa-solid fa-chevron-down app-sidebar-group-caret" aria-hidden="true"></i>
                        </summary>
                        <ul class="list-unstyled app-sidebar-subnav">
                            <?php foreach (\App\Core\AdminNavigation::settingsGroups() as $vfGroup): ?>
                                <?php
                                $vfGroupKeys = array_values(array_filter(
                                    $vfGroup['keys'],
                                    static fn (string $key): bool => isset($vfSettingsItems[$key])
                                ));
                                ?>
                                <?php if ($vfGroupKeys === []) { continue; } ?>
                                <?php if ($vfGroup['title'] !== ''): ?>
                                <li class="app-sidebar-subgroup-title"><?= View::escape($vfGroup['title']) ?></li>
                                <?php endif; ?>
                                <?php foreach ($vfGroupKeys as $vfKey): $vfItem = $vfSettingsItems[$vfKey]; ?>
                                <li>
                                    <a class="app-sidebar-sublink <?= $vfSettingsActive === $vfKey ? 'active' : '' ?>" href="<?= View::escape($vfItem['path']) ?>" title="<?= View::escape($vfItem['label']) ?>"<?= $vfSettingsActive === $vfKey ? ' aria-current="page"' : '' ?>>
                                        <i class="fa-solid <?= View::escape($vfItem['icon']) ?>" aria-hidden="true"></i>
                                        <span><?= View::escape($vfItem['label']) ?></span>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                </li>
                <?php endif; ?>
            </ul>
            <?php if ($currentUser !== null): ?>
            <div class="app-sidebar-user mt-auto">
                <div class="collapse app-sidebar-user-menu" id="sidebarUserMenu">
                    <ul class="list-unstyled m-0">
                        <li><span class="app-sidebar-user-email"><?= View::escape($currentUser['email'] ?? '') ?></span></li>
                        <li><a class="app-sidebar-user-link" href="/account/password"><i class="fa-solid fa-user-shield" aria-hidden="true"></i>Seguridad de mi cuenta</a></li>
                        <li>
                            <form method="post" action="/logout" class="m-0">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="app-sidebar-user-link app-sidebar-user-danger"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>Cerrar sesión</button>
                            </form>
                        </li>
                    </ul>
                </div>
                <button type="button" class="app-sidebar-user-btn" data-bs-toggle="collapse" data-bs-target="#sidebarUserMenu" aria-expanded="false" aria-controls="sidebarUserMenu">
                    <span class="app-avatar"><?= View::escape($headerInitials) ?></span>
                    <span class="app-sidebar-label app-sidebar-user-name">
                        <span class="app-sidebar-user-text"><?= View::escape($currentUser['name'] ?? '') ?></span>
                        <span class="badge text-bg-light app-role-badge"><?= View::escape($currentUser['role_name'] ?? '') ?></span>
                    </span>
                    <i class="fa-solid fa-chevron-up app-sidebar-user-caret" aria-hidden="true"></i>
                </button>
            </div>
            <?php endif; ?>
        </div>
    </aside>

    <div class="app-content d-flex flex-column min-vh-100">
        <header class="app-topbar app-navbar gf-app-topbar sticky-top">
            <div class="container-xl gf-app-topbar-inner">
                <div class="gf-app-topbar-left">
                    <button class="app-topbar-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar" aria-label="Abrir la navegación">
                        <i class="fa-solid fa-bars" aria-hidden="true"></i>
                    </button>
                    <a class="gf-brand text-decoration-none" href="/">
                        <span class="gf-brand-mark"><?= View::brandLogo('gf-brand-logo') ?></span>
                        <span class="gf-brand-name"><?= View::escape($appName) ?></span>
                    </a>
                </div>

                <nav class="gf-app-topnav d-none d-lg-flex" aria-label="Navegación principal">
                    <a href="/" class="gf-app-topnav-link<?= $currentPath === '/' ? ' is-active' : '' ?>">Inicio</a>
                    <?php if ($currentUser && \App\Core\Auth::can('dashboard.view')): ?>
                    <a href="/dashboard" class="gf-app-topnav-link<?= $vfIsFormsArea ? ' is-active' : '' ?>"<?= $vfIsFormsArea ? ' aria-current="page"' : '' ?>>Mis formularios</a>
                    <?php endif; ?>
                    <?php if ($currentUser && \App\Core\Auth::can('forms.review')): ?>
                    <a href="/review" class="gf-app-topnav-link<?= $currentPath === '/review' ? ' is-active' : '' ?>"<?= $currentPath === '/review' ? ' aria-current="page"' : '' ?>>Revisión</a>
                    <?php endif; ?>
                    <?php if ($vfHasAdminMenu): ?>
                    <?php
                    $vfAdminDescriptions = [
                        'users'        => 'Cuentas y accesos',
                        'groups'       => 'Equipos y agrupación',
                        'roles'        => 'Matriz de permisos',
                        'security_log' => 'Auditoría de eventos',
                        'forms'        => 'Gestión global',
                    ];
                    $vfSettingsOverview = $vfSettingsItems['overview'] ?? null;
                    $vfGroupsByTitle = [];
                    foreach (\App\Core\AdminNavigation::settingsGroups() as $vfGroup) {
                        if ($vfGroup['title'] === '') {
                            continue;
                        }
                        $vfGroupKeys = array_values(array_filter(
                            $vfGroup['keys'],
                            static fn (string $key): bool => isset($vfSettingsItems[$key])
                        ));
                        if ($vfGroupKeys !== []) {
                            $vfGroupsByTitle[$vfGroup['title']] = [
                                'title' => $vfGroup['title'],
                                'keys'  => $vfGroupKeys,
                            ];
                        }
                    }
                    $vfColATitles = ['General', 'Acceso', 'Operación'];
                    $vfColBTitles = ['Seguridad', 'Comunicaciones', 'Límites'];
                    $vfSettingsColA = [];
                    $vfSettingsColB = [];
                    foreach ($vfColATitles as $vfTitle) {
                        if (isset($vfGroupsByTitle[$vfTitle])) {
                            $vfSettingsColA[] = $vfGroupsByTitle[$vfTitle];
                            unset($vfGroupsByTitle[$vfTitle]);
                        }
                    }
                    foreach ($vfColBTitles as $vfTitle) {
                        if (isset($vfGroupsByTitle[$vfTitle])) {
                            $vfSettingsColB[] = $vfGroupsByTitle[$vfTitle];
                            unset($vfGroupsByTitle[$vfTitle]);
                        }
                    }
                    foreach ($vfGroupsByTitle as $vfExtraGroup) {
                        if (count($vfSettingsColA) <= count($vfSettingsColB)) {
                            $vfSettingsColA[] = $vfExtraGroup;
                        } else {
                            $vfSettingsColB[] = $vfExtraGroup;
                        }
                    }
                    ?>
                    <div class="dropdown gf-admin-dropdown">
                        <button type="button" class="gf-app-topnav-link gf-app-topnav-dd dropdown-toggle<?= $vfIsAdminArea ? ' is-active' : '' ?>" data-bs-toggle="dropdown" aria-expanded="false">
                            <span>Administración</span>
                            <i class="fa-solid fa-chevron-down gf-topnav-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="dropdown-menu gf-admin-mega-menu<?= ($vfAdminItems !== [] && $vfSettingsItems !== []) ? ' gf-admin-mega-cols' : '' ?>">
                            <?php if ($vfAdminItems !== []): ?>
                            <div class="gf-admin-mega-col gf-admin-panel-left">
                                <div class="gf-admin-mega-heading">
                                    <i class="fa-solid fa-user-gear" aria-hidden="true"></i>
                                    <span>Administración</span>
                                </div>
                                <ul class="list-unstyled m-0 gf-admin-rich-list">
                                    <?php foreach ($vfAdminItems as $vfKey => $vfItem): ?>
                                    <li>
                                        <a class="dropdown-item gf-admin-rich-link<?= $vfAdminActive === $vfKey ? ' is-active' : '' ?>" href="<?= View::escape($vfItem['path']) ?>"<?= $vfAdminActive === $vfKey ? ' aria-current="page"' : '' ?>>
                                            <span class="gf-admin-rich-icon" aria-hidden="true">
                                                <i class="fa-solid <?= View::escape($vfItem['icon']) ?>"></i>
                                            </span>
                                            <span class="gf-admin-rich-body">
                                                <span class="gf-admin-rich-title"><?= View::escape($vfItem['label']) ?></span>
                                                <?php if (isset($vfAdminDescriptions[$vfKey])): ?>
                                                <span class="gf-admin-rich-desc"><?= View::escape($vfAdminDescriptions[$vfKey]) ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </a>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <?php endif; ?>
                            <?php if ($vfSettingsItems !== []): ?>
                            <div class="gf-admin-mega-col gf-admin-panel-right">
                                <div class="gf-admin-settings-header">
                                    <div class="gf-admin-mega-heading mb-0 p-0">
                                        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                                        <span>Ajustes de la instancia</span>
                                    </div>
                                    <?php if ($vfSettingsOverview !== null): ?>
                                    <a class="gf-admin-overview-pill<?= $vfSettingsActive === 'overview' ? ' is-active' : '' ?>" href="<?= View::escape($vfSettingsOverview['path']) ?>"<?= $vfSettingsActive === 'overview' ? ' aria-current="page"' : '' ?>>
                                        <span>Ver resumen</span>
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                                <div class="gf-admin-settings-columns">
                                    <?php foreach ([$vfSettingsColA, $vfSettingsColB] as $vfColGroups): ?>
                                        <?php if ($vfColGroups === []) { continue; } ?>
                                        <div class="gf-admin-settings-col">
                                            <?php foreach ($vfColGroups as $vfGroup): ?>
                                            <div class="gf-admin-settings-group">
                                                <div class="gf-admin-mega-subhead"><?= View::escape($vfGroup['title']) ?></div>
                                                <ul class="list-unstyled m-0 gf-admin-mega-list">
                                                    <?php foreach ($vfGroup['keys'] as $vfKey): $vfItem = $vfSettingsItems[$vfKey]; ?>
                                                    <li>
                                                        <a class="dropdown-item gf-admin-setting-link<?= $vfSettingsActive === $vfKey ? ' is-active' : '' ?>" href="<?= View::escape($vfItem['path']) ?>"<?= $vfSettingsActive === $vfKey ? ' aria-current="page"' : '' ?>>
                                                            <i class="fa-solid <?= View::escape($vfItem['icon']) ?>" aria-hidden="true"></i>
                                                            <span><?= View::escape($vfItem['label']) ?></span>
                                                        </a>
                                                    </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </nav>

                <div class="gf-app-topbar-right">
                    <?php if ($currentUser !== null): ?>
                    <div class="dropdown">
                        <button type="button" class="gf-app-profile-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Perfil de <?= View::escape((string) ($currentUser['name'] ?? '')) ?>">
                            <span class="gf-app-profile-avatar" aria-hidden="true"><?= View::escape($headerInitials) ?></span>
                            <span class="gf-app-profile-name d-none d-md-inline"><?= View::escape((string) ($currentUser['name'] ?? '')) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end gf-app-profile-menu">
                            <li class="gf-app-profile-head">
                                <div class="gf-app-profile-fullname"><?= View::escape((string) ($currentUser['name'] ?? '')) ?></div>
                                <div class="gf-app-profile-email"><?= View::escape((string) ($currentUser['email'] ?? '')) ?></div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="/"><i class="fa-solid fa-house me-2"></i>Página de inicio</a></li>
                            <?php if (\App\Core\Auth::can('dashboard.view')): ?>
                            <li><a class="dropdown-item" href="/dashboard"><i class="fa-solid fa-table-cells-large me-2"></i>Mis formularios</a></li>
                            <?php endif; ?>
                            <?php if (\App\Core\Auth::can('forms.review')): ?>
                            <li><a class="dropdown-item" href="/review"><i class="fa-solid fa-clipboard-check me-2"></i>Revisión</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item" href="/account/password"><i class="fa-solid fa-user-shield me-2"></i>Seguridad de mi cuenta</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="/logout" class="m-0">
                                    <?= \App\Core\Csrf::field() ?>
                                    <button type="submit" class="dropdown-item text-danger">
                                        <i class="fa-solid fa-right-from-bracket me-2"></i>Cerrar sesión
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </header>

<main class="container-xl py-4 main-container flex-grow-1">
    <?php if ($avisoActualizacion !== null): ?>
        <div class="alert alert-info app-alert d-flex flex-wrap align-items-center gap-2" role="status">
            <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
            <span>
                Hay una actualización pendiente
                <?php if ($avisoActualizacion['app_pendiente']): ?>
                    (<?= View::escape($avisoActualizacion['app_version_instalada']) ?>
                    → <?= View::escape($avisoActualizacion['app_version_actual']) ?>)
                <?php endif; ?>.
            </span>
            <a href="/update.php" class="btn btn-outline-primary ms-auto app-form-cta">Revisar actualización</a>
        </div>
    <?php endif; ?>
    <?php if (\App\Core\Session::hasFlash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show app-alert" role="alert">
            <i class="fa-solid fa-circle-check me-1"></i><?= View::escape(\App\Core\Session::getFlash('success')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (\App\Core\Session::hasFlash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show app-alert" role="alert">
            <i class="fa-solid fa-circle-xmark me-1"></i><?= View::escape(\App\Core\Session::getFlash('error')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?= $content ?>
</main>

<footer class="text-center text-muted small py-4 app-footer">
    <span class="mx-2">© <?= date('Y') ?> <?= View::escape($appName) ?></span>
</footer>
    </div>
</div>

<?php // F0.4-tres — el diálogo de confirmación del panel. UNO, aquí, y no uno en
      // cada vista: `confirm()` del navegador no se puede estilar ni traducir y
      // además es el prompt feo que hay que sustituir; este es un `role="dialog"`
      // de Bootstrap, con trampa de foco, `Esc`, vuelta del foco al botón y el
      // texto puesto por `textContent` (`app.js`).
      //
      // Va como hijo DIRECTO de `<body>` y no dentro de `<main>`: Bootstrap lleva
      // el `.modal` a `display: none`, así que cualquier contenedor con `display`
      // distinto lo deja invisible para siempre (lo pasó con `#addFieldModal`).
      // Los dos botones de «cerrar» usan `data-bs-dismiss` y los ata Bootstrap:
      // el JS solo decide si se envía, y pone el foco en «Cancelar» al abrir. ?>
<div class="modal fade" id="vfConfirm" tabindex="-1" aria-labelledby="vfConfirmTitle" aria-describedby="vfConfirmText" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content app-confirm">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h6 fw-bold mb-0" id="vfConfirmTitle">
                    <i class="fa-solid fa-circle-exclamation text-warning me-2" aria-hidden="true"></i>Confirmar la acción
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar sin continuar"></button>
            </div>
            <div class="modal-body py-2">
                <p class="mb-0" id="vfConfirmText"></p>
                <div class="d-none mt-3" id="vfConfirmReasonBox">
                    <label for="vfConfirmReason" class="form-label">Motivo <span class="text-muted fw-normal">(opcional)</span></label>
                    <textarea class="form-control" id="vfConfirmReason" rows="3" maxlength="1000" placeholder="Explica qué debe corregir el dueño antes de reenviarlo."></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" id="vfConfirmCancel" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="vfConfirmOk">Sí, continuar</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= View::asset('js/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= View::asset('js/app.js') ?>"></script>
<script src="<?= View::asset('js/theme-gf.js') ?>" defer></script>
</body>
</html>