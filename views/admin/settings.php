<?php
/**
 * Resumen de los ajustes de la INSTANCIA.
 *
 * Cada tarjeta es una sección con su propia URL. Los ajustes no viven aquí: esta
 * pantalla es el índice que los explica y enlaza, para que no haya dos copias del
 * mismo formulario que se vayan separando.
 */
use App\Core\AdminNavigation;
use App\Core\Auth;
use App\Core\View;

$descripciones = [
    'instance'         => 'URL pública, zona horaria e idioma por defecto.',
    'brand'            => 'Nombre, colores, logo y favicon de la instancia.',
    'review'           => 'Si los formularios pasan por la bandeja antes de publicarse.',
    'session'          => 'Nombre, duración y atributos de la cookie de sesión.',
    'mail'             => 'Servidor SMTP para avisos, invitaciones y recuperación.',
    'webhook'          => 'Permitir webhooks hacia la red local.',
    'network'          => 'Proxy de confianza, redirecciones, frame y CSP.',
    'turnstile'        => 'Claves de Cloudflare Turnstile para el anti-bot.',
    'uploads'          => 'Tamaño y número de archivos por campo.',
    'dashboard_limits' => 'Cuotas por usuario para crear y exportar.',
    'health'           => 'Comprobación de entorno, instalación y servicios.',
];

$estados = [
    'instance' => [
        'label' => ($instancePublicUrl ?? '') !== '' ? 'URL propia' : 'Desde la petición',
        'class' => 'bg-success-subtle text-success-emphasis',
    ],
    'brand' => [
        'label' => $brandColorStored !== '' || $brandGradStartStored !== '' || $brandGradEndStored !== ''
            ? 'Personalizada'
            : 'Por defecto',
        'class' => 'bg-success-subtle text-success-emphasis',
    ],
    'review' => [
        'label' => ($reviewRequired ?? false) ? 'Activa' : 'Sin revisión',
        'class' => ($reviewRequired ?? false) ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'session' => [
        'label' => (int) ($sessionSettings['lifetime'] ?? 0) . ' s',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'mail' => [
        'label' => ($mailConfigured ?? false) ? 'Configurado' : 'Sin configurar',
        'class' => ($mailConfigured ?? false) ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis',
    ],
    'webhook' => [
        'label' => !empty($webhookSettings['allow_private_hosts']) ? 'Red local' : 'Solo público',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'network' => [
        'label' => !empty($networkSettings['trust_proxy']) ? 'Proxy de confianza' : 'Sin proxy',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'turnstile' => [
        'label' => !empty($turnstile['configured']) ? 'Configurado' : 'Sin configurar',
        'class' => !empty($turnstile['configured']) ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis',
    ],
    'uploads' => [
        'label' => (int) ($uploads['max_size_mb'] ?? 0) . ' MB',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'dashboard_limits' => [
        'label' => (int) ($dashboardLimits['create_per_hour'] ?? 0) . '/h',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
    'health' => [
        'label' => 'Diagnóstico',
        'class' => 'bg-secondary-subtle text-secondary-emphasis',
    ],
];

$items = AdminNavigation::settingsItems();
$gruposVisibles = [];
foreach (AdminNavigation::settingsGroups() as $grupo) {
    if ($grupo['title'] === '') {
        continue;
    }
    $visibles = array_values(array_filter(
        $grupo['keys'],
        static fn (string $key): bool => isset($items[$key]) && Auth::can($items[$key]['permission'])
    ));
    if ($visibles !== []) {
        $gruposVisibles[] = [
            'slug'  => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $grupo['title']) ?: 'grupo'),
            'title' => $grupo['title'],
            'keys'  => $visibles,
        ];
    }
}
?>
<div class="container-fluid px-lg-4">
    <?= View::partial('admin/_page_head', [
        'icon'     => 'fa-sliders',
        'title'    => 'Ajustes de la instancia',
        'subtitle' => 'Cómo se presenta esta instalación, con qué manda correo y quién puede'
            . ' <strong>crear cuentas</strong> o <strong>publicar formularios</strong>. Son del panel entero.',
    ]) ?>

    <?php if ($gruposVisibles !== []): ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="gf-matrix-search-wrap">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text app-input-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="search" class="form-control" data-gf-settings-search placeholder="Buscar ajuste..." aria-label="Buscar ajuste">
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="Filtrar categorías de ajustes">
                    <button type="button" class="btn btn-sm gf-filter-chip is-active" data-gf-settings-filter="all">Todos</button>
                    <?php foreach ($gruposVisibles as $g): ?>
                        <button type="button" class="btn btn-sm gf-filter-chip" data-gf-settings-filter="<?= View::escape($g['slug']) ?>">
                            <?= View::escape($g['title']) ?>
                            <span class="gf-chip-count"><?= count($g['keys']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php foreach ($gruposVisibles as $grupo): ?>
        <section class="gf-settings-section mb-4" data-gf-settings-group="<?= View::escape($grupo['slug']) ?>">
            <div class="d-flex align-items-center gap-2 mb-3">
                <h3 class="gf-settings-heading mb-0"><?= View::escape($grupo['title']) ?></h3>
                <span class="badge gf-role-pill"><?= count($grupo['keys']) ?></span>
            </div>
            <div class="row g-3">
                <?php foreach ($grupo['keys'] as $key): $item = $items[$key]; $desc = $descripciones[$key] ?? ''; ?>
                    <div class="col-md-6 col-xl-4" data-gf-settings-card="<?= View::escape(mb_strtolower($item['label'] . ' ' . $desc . ' ' . $grupo['title'])) ?>">
                        <div class="card border-0 shadow-sm h-100 position-relative gf-setting-card">
                            <div class="card-body d-flex flex-column p-3">
                                <div class="d-flex align-items-start gap-3 mb-3 flex-grow-1">
                                    <span class="app-instance-head-icon gf-setting-icon">
                                        <i class="fa-solid <?= View::escape($item['icon']) ?>" aria-hidden="true"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <h4 class="h6 fw-bold mb-1 gf-setting-title"><?= View::escape($item['label']) ?></h4>
                                        <p class="small text-muted mb-0 gf-setting-desc"><?= View::escape($desc) ?></p>
                                    </div>
                                </div>
                                <div class="gf-setting-foot d-flex align-items-center justify-content-between gap-2 pt-2">
                                    <?php if (isset($estados[$key])): ?>
                                        <span class="badge rounded-pill <?= View::escape($estados[$key]['class']) ?> gf-setting-badge">
                                            <?= View::escape($estados[$key]['label']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span></span>
                                    <?php endif; ?>
                                    <a class="stretched-link gf-setting-action" href="<?= View::escape($item['path']) ?>">
                                        <span>Abrir</span>
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
