<?php
use App\Core\Auth;
use App\Core\Brand;
use App\Core\Csrf;
use App\Core\View;

$appName = Brand::name();
$regOpen = !empty($registrationEnabled);
$currentUser = is_array($user ?? null) ? $user : null;
$userInitials = '';
if ($currentUser !== null) {
    $parts = preg_split('/\s+/', trim((string) ($currentUser['name'] ?? ''))) ?: [];
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $userInitials .= mb_strtoupper(mb_substr($p, 0, 1));
        }
    }
    if ($userInitials === '') {
        $userInitials = 'U';
    }
}
$allTemplates = is_array($templates ?? null) ? $templates : [];
$tplCount = count($allTemplates) > 0 ? count($allTemplates) : 6;
?>
<header class="gf-navbar sticky-top" id="inicio">
    <div class="container-xl gf-navbar-inner">
        <a href="#inicio" class="gf-brand text-decoration-none">
            <span class="gf-brand-mark"><?= View::brandLogo('gf-brand-logo') ?></span>
            <span class="gf-brand-name"><?= View::escape($appName) ?></span>
        </a>

        <nav class="gf-nav-links d-none d-lg-flex" aria-label="Navegación principal">
            <a href="#capacidades" class="gf-nav-link">Capacidades</a>
            <a href="#flujo" class="gf-nav-link">Cómo funciona</a>
            <a href="#plantillas" class="gf-nav-link">Plantillas</a>
            <a href="#seguridad" class="gf-nav-link">Seguridad</a>
            <a href="#faqs" class="gf-nav-link">Preguntas frecuentes</a>
        </nav>

        <div class="gf-nav-actions">
            <?php if ($currentUser !== null): ?>
                <a href="/dashboard" class="btn gf-btn-outline d-none d-sm-inline-flex">Mis formularios</a>
                <div class="dropdown">
                    <button type="button" class="gf-profile-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Perfil de <?= View::escape((string) ($currentUser['name'] ?? '')) ?>">
                        <span class="gf-profile-avatar" aria-hidden="true"><?= View::escape($userInitials) ?></span>
                        <span class="gf-profile-name d-none d-md-inline"><?= View::escape((string) ($currentUser['name'] ?? '')) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end gf-profile-menu">
                        <li class="gf-profile-header">
                            <div class="gf-profile-full-name"><?= View::escape((string) ($currentUser['name'] ?? '')) ?></div>
                            <div class="gf-profile-email"><?= View::escape((string) ($currentUser['email'] ?? '')) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="/dashboard">
                                <i class="fa-solid fa-gauge me-2"></i>Mis formularios
                            </a>
                        </li>
                        <?php if (Auth::can('forms.review')): ?>
                        <li>
                            <a class="dropdown-item" href="/review">
                                <i class="fa-solid fa-clipboard-check me-2"></i>Revisión
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if (Auth::can('admin.access')): ?>
                        <li>
                            <a class="dropdown-item" href="/admin">
                                <i class="fa-solid fa-user-gear me-2"></i>Administración
                            </a>
                        </li>
                        <?php endif; ?>
                        <li>
                            <a class="dropdown-item" href="/account/password">
                                <i class="fa-solid fa-key me-2"></i>Cambiar contraseña
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="/logout" class="m-0">
                                <?= Csrf::field() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="fa-solid fa-right-from-bracket me-2"></i>Cerrar sesión
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            <?php else: ?>
                <a href="#capacidades" class="btn gf-btn-outline d-none d-sm-inline-flex">Explorar</a>
                <a href="/login" class="btn gf-btn-primary">Acceder</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <!-- Hero editorial con retícula sutil y consola interactiva -->
    <section class="vf-hero-editorial">
        <div class="container-xl">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <div class="vf-eyebrow-pill">
                        <span class="vf-live-dot" aria-hidden="true"></span>
                        <span>Plataforma self-hosted · Control total de tus datos</span>
                    </div>

                    <h1 class="vf-hero-h1">
                        Diseña formularios inteligentes y decide con <span class="vf-hero-accent">datos reales</span>
                    </h1>

                    <p class="vf-hero-lead">
                        Crea encuestas, registros y cuestionarios en tu propia infraestructura con lógica condicional, padrones con códigos personales, flujo de aprobación y analítica en tiempo real.
                    </p>

                    <div class="gf-hero-ctas">
                        <?php if ($currentUser !== null): ?>
                            <a href="/dashboard" class="btn gf-btn-primary gf-btn-lg">
                                <i class="fa-solid fa-table-cells-large"></i> Ir a mis formularios
                            </a>
                            <a href="#capacidades" class="btn gf-btn-outline gf-btn-lg">Ver capacidades</a>
                        <?php else: ?>
                            <a href="/login" class="btn gf-btn-primary gf-btn-lg">
                                <i class="fa-solid fa-right-to-bracket"></i> Acceder
                            </a>
                            <a href="#capacidades" class="btn gf-btn-outline gf-btn-lg">Explorar plataforma</a>
                        <?php endif; ?>
                    </div>

                    <div class="vf-hero-trust">
                        <span><i class="fa-solid fa-check"></i> Sin servicios externos obligatorios</span>
                        <span><i class="fa-solid fa-check"></i> Exportación CSV / JSON y QR</span>
                        <span><i class="fa-solid fa-check"></i> Marca institucional unificada</span>
                    </div>
                </div>

                <div class="col-lg-6">
                    <!-- Ventana interactiva del sistema (3 vistas reales conmutables) -->
                    <div class="vf-console-shell" data-vf-hero-demo>
                        <div class="vf-console-chrome">
                            <div class="vf-chrome-dots" aria-hidden="true">
                                <span></span><span></span><span></span>
                            </div>
                            <div class="vf-console-tabs" role="tablist" aria-label="Vista previa interactiva">
                                <button type="button" class="vf-ctab is-active" role="tab" aria-selected="true" data-vf-demo-tab="builder">
                                    <i class="fa-solid fa-pen-nib"></i> Constructor
                                </button>
                                <button type="button" class="vf-ctab" role="tab" aria-selected="false" data-vf-demo-tab="roster">
                                    <i class="fa-solid fa-id-card"></i> Padrón
                                </button>
                                <button type="button" class="vf-ctab" role="tab" aria-selected="false" data-vf-demo-tab="analytics">
                                    <i class="fa-solid fa-chart-pie"></i> Analítica
                                </button>
                            </div>
                        </div>

                        <div class="vf-console-body">
                            <!-- Vista 1: Constructor -->
                            <div class="vf-demo-pane is-active" data-vf-demo-pane="builder">
                                <div class="vf-demo-form-head">
                                    <div>
                                        <div class="vf-demo-title">Encuesta de satisfacción</div>
                                        <div class="vf-demo-sub">Autoguardado en borrador · Vista previa sin persistencia</div>
                                    </div>
                                    <span class="vf-demo-status-pill"><i class="fa-solid fa-cloud-check"></i> Borrador listo</span>
                                </div>

                                <div class="vf-demo-q-card is-focused">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <span class="vf-demo-q-label">¿Cómo evalúas la atención recibida?</span>
                                        <span class="vf-demo-type-tag">Estrellas</span>
                                    </div>
                                    <div class="vf-demo-stars" data-vf-demo-stars role="group" aria-label="Calificación interactiva">
                                        <button type="button" class="vf-star-pick is-on" data-star="1" aria-label="1 estrella"><i class="fa-solid fa-star"></i></button>
                                        <button type="button" class="vf-star-pick is-on" data-star="2" aria-label="2 estrellas"><i class="fa-solid fa-star"></i></button>
                                        <button type="button" class="vf-star-pick is-on" data-star="3" aria-label="3 estrellas"><i class="fa-solid fa-star"></i></button>
                                        <button type="button" class="vf-star-pick is-on" data-star="4" aria-label="4 estrellas"><i class="fa-solid fa-star"></i></button>
                                        <button type="button" class="vf-star-pick" data-star="5" aria-label="5 estrellas"><i class="fa-solid fa-star"></i></button>
                                        <span class="vf-star-readout" data-vf-star-readout>4 / 5</span>
                                    </div>
                                </div>

                                <div class="vf-demo-q-card">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <span class="vf-demo-q-label">Sección condicional: Sugerencias</span>
                                        <span class="vf-demo-logic-tag"><i class="fa-solid fa-code-branch"></i> Si calificación ≤ 3</span>
                                    </div>
                                    <div class="vf-demo-input-mock">Cuéntanos qué podemos mejorar…</div>
                                </div>
                            </div>

                            <!-- Vista 2: Padrón / Acceso -->
                            <div class="vf-demo-pane" data-vf-demo-pane="roster" hidden>
                                <div class="vf-demo-form-head">
                                    <div>
                                        <div class="vf-demo-title">Control de acceso y padrón</div>
                                        <div class="vf-demo-sub">4 modos: Público · Email · Allowlist · Roster</div>
                                    </div>
                                    <span class="vf-demo-status-pill"><i class="fa-solid fa-key"></i> Códigos 16 chars</span>
                                </div>

                                <div class="vf-demo-roster-list">
                                    <div class="vf-roster-item">
                                        <span class="vf-roster-av">MP</span>
                                        <div class="flex-grow-1">
                                            <div class="vf-roster-name">María Pérez</div>
                                            <div class="vf-roster-meta">V-20458912 · Código personal asignado</div>
                                        </div>
                                        <span class="gf-mock-pill-green">Respondió</span>
                                    </div>
                                    <div class="vf-roster-item">
                                        <span class="vf-roster-av">JR</span>
                                        <div class="flex-grow-1">
                                            <div class="vf-roster-name">José Rodríguez</div>
                                            <div class="vf-roster-meta">V-18934102 · Invitación enviada</div>
                                        </div>
                                        <span class="gf-mock-pill-blue">Pendiente</span>
                                    </div>
                                    <div class="vf-roster-item">
                                        <span class="vf-roster-av">AL</span>
                                        <div class="flex-grow-1">
                                            <div class="vf-roster-name">Ana López</div>
                                            <div class="vf-roster-meta">V-25104330 · Recordatorio listo</div>
                                        </div>
                                        <span class="gf-mock-pill-blue">Invitada</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Vista 3: Analítica -->
                            <div class="vf-demo-pane" data-vf-demo-pane="analytics" hidden>
                                <div class="vf-demo-form-head">
                                    <div>
                                        <div class="vf-demo-title">Resumen de respuestas</div>
                                        <div class="vf-demo-sub">Gráficos en vivo · Exportación CSV / JSON · Webhooks</div>
                                    </div>
                                    <span class="gf-mock-pill-green"><i class="fa-solid fa-circle-check"></i> Publicado</span>
                                </div>

                                <div class="vf-demo-analytics-grid">
                                    <div class="vf-demo-kpi">
                                        <strong>92%</strong>
                                        <span>Satisfacción</span>
                                    </div>
                                    <div class="vf-demo-kpi">
                                        <strong>+68</strong>
                                        <span>NPS neto</span>
                                    </div>
                                    <div class="vf-demo-kpi">
                                        <strong>CSV · JSON</strong>
                                        <span>Descarga directa</span>
                                    </div>
                                </div>

                                <div class="vf-demo-bars">
                                    <div class="vf-demo-bar-row"><span>Excelente</span><div><i style="width: 82%"></i></div><strong>82%</strong></div>
                                    <div class="vf-demo-bar-row"><span>Bueno</span><div><i style="width: 14%"></i></div><strong>14%</strong></div>
                                    <div class="vf-demo-bar-row"><span>Regular</span><div><i style="width: 4%"></i></div><strong>4%</strong></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Franja de métricas reales del sistema -->
            <div class="vf-metrics-bar">
                <div class="vf-metric-item">
                    <span class="vf-metric-num">19</span>
                    <span class="vf-metric-label">Tipos de pregunta + secciones y saltos de página</span>
                </div>
                <div class="vf-metric-item">
                    <span class="vf-metric-num">4</span>
                    <span class="vf-metric-label">Modos de acceso: público, email, allowlist y padrón</span>
                </div>
                <div class="vf-metric-item">
                    <span class="vf-metric-num"><?= $tplCount ?></span>
                    <span class="vf-metric-label">Plantillas listas para crear encuestas en segundos</span>
                </div>
                <div class="vf-metric-item">
                    <span class="vf-metric-num">5</span>
                    <span class="vf-metric-label">Estados de flujo con revisión previa a la publicación</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Bento Grid de capacidades reales -->
    <section class="vf-section" id="capacidades">
        <div class="container-xl">
            <div class="vf-section-head">
                <span class="vf-section-kicker">Capacidades reales</span>
                <h2 class="vf-section-h2">Todo el ciclo de vida de tus formularios en un solo lugar</h2>
                <p class="vf-section-sub">
                    Cada herramienta está pensada para equipos que necesitan control operativo, privacidad y resultados accionables.
                </p>
            </div>

            <div class="vf-bento-grid">
                <!-- Bento 1 (ancho 2): Constructor -->
                <article class="vf-bento-card vf-bento-span-2">
                    <div class="vf-bento-icon"><i class="fa-solid fa-layer-group"></i></div>
                    <h3 class="vf-bento-title">Constructor visual con borrador automático</h3>
                    <p class="vf-bento-desc">
                        Arrastra y ordena preguntas, agrupa en secciones y divide encuestas largas en pasos. Tus cambios se guardan en borrador sin afectar lo publicado, y puedes probar el formulario completo en vista previa real sin registrar envíos falsos.
                    </p>
                    <div class="vf-bento-tags">
                        <span>Texto y párrafo</span>
                        <span>Opción única y casillas</span>
                        <span>Matriz Likert</span>
                        <span>NPS 0–10</span>
                        <span>Estrellas y escala</span>
                        <span>Ranking</span>
                        <span>Subida de archivos</span>
                    </div>
                </article>

                <!-- Bento 2: Padrón / Roster -->
                <article class="vf-bento-card vf-bento-accent-soft">
                    <div class="vf-bento-icon"><i class="fa-solid fa-users-viewfinder"></i></div>
                    <h3 class="vf-bento-title">Padrón de participantes (Roster)</h3>
                    <p class="vf-bento-desc">
                        Importa listados con vista previa y atributos personalizados, genera códigos únicos de 16 caracteres, envía invitaciones y recordatorios por correo y evita respuestas duplicadas.
                    </p>
                </article>

                <!-- Bento 3: Flujo de revisión -->
                <article class="vf-bento-card">
                    <div class="vf-bento-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                    <h3 class="vf-bento-title">Revisión antes de publicar</h3>
                    <p class="vf-bento-desc">
                        Activa la política de revisión institucional: los formularios pasan por la bandeja de aprobadores con historial completo. Aprobar deja el formulario listo, y el dueño decide cuándo sale al público.
                    </p>
                    <div class="vf-pipeline-chips" aria-label="Estados del formulario">
                        <span>Borrador</span>
                        <i class="fa-solid fa-arrow-right"></i>
                        <span>Revisión</span>
                        <i class="fa-solid fa-arrow-right"></i>
                        <span>Aprobado</span>
                        <i class="fa-solid fa-arrow-right"></i>
                        <span class="is-final">Publicado</span>
                    </div>
                </article>

                <!-- Bento 4: Lógica, Quiz y Cupos -->
                <article class="vf-bento-card">
                    <div class="vf-bento-icon"><i class="fa-solid fa-code-branch"></i></div>
                    <h3 class="vf-bento-title">Lógica condicional, quiz y cupos</h3>
                    <p class="vf-bento-desc">
                        Muestra u oculta preguntas, secciones y páginas según respuestas previas (validado en cliente y servidor). Activa evaluación con puntaje, orden aleatorio, avance automático, calendario de apertura/cierre y límite de respuestas.
                    </p>
                </article>

                <!-- Bento 5: Analítica y Webhooks -->
                <article class="vf-bento-card">
                    <div class="vf-bento-icon"><i class="fa-solid fa-chart-column"></i></div>
                    <h3 class="vf-bento-title">Analítica, exportación y webhooks</h3>
                    <p class="vf-bento-desc">
                        Visualiza gráficos automáticos por pregunta, inspecciona cada envío con adjuntos autenticados, descarga en CSV o JSON, genera códigos QR SVG e integra tus sistemas con webhooks firmados mediante HMAC-SHA256.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <!-- Flujo en 3 pasos -->
    <section class="vf-section vf-section-tint" id="flujo">
        <div class="container-xl">
            <div class="vf-section-head text-center mx-auto">
                <span class="vf-section-kicker">Flujo de trabajo</span>
                <h2 class="vf-section-h2">De la idea a los resultados en tres pasos</h2>
                <p class="vf-section-sub mx-auto">
                    Un proceso claro desde el diseño hasta el análisis, sin depender de herramientas externas.
                </p>
            </div>

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="vf-step-card">
                        <span class="vf-step-num">01</span>
                        <h3 class="vf-step-title">Diseña y valida</h3>
                        <p class="vf-step-desc">
                            Parte de una plantilla o desde cero, define validaciones, lógica condicional y revisa cómo se comporta en vista previa real antes de guardar.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="vf-step-card">
                        <span class="vf-step-num">02</span>
                        <h3 class="vf-step-title">Controla el acceso y comparte</h3>
                        <p class="vf-step-desc">
                            Elige si es público, por correo, lista permitida o padrón con códigos; difúndelo con enlace directo, código QR, iframe embebido o invitaciones por email.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="vf-step-card">
                        <span class="vf-step-num">03</span>
                        <h3 class="vf-step-title">Analiza y actúa</h3>
                        <p class="vf-step-desc">
                            Consulta estadísticas en tiempo real, filtra por atributos del padrón, exporta en CSV/JSON o dispara notificaciones y webhooks al instante.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Catálogo real de plantillas -->
    <section class="vf-section" id="plantillas">
        <div class="container-xl">
            <div class="vf-section-head d-flex flex-wrap align-items-end justify-content-between gap-3">
                <div>
                    <span class="vf-section-kicker">Plantillas incluidas</span>
                    <h2 class="vf-section-h2 mb-2">Arranca en segundos con estructuras listas</h2>
                    <p class="vf-section-sub mb-0">
                        Plantillas instaladas directamente en tu instancia y editables por completo en el constructor.
                    </p>
                </div>
                <a href="<?= $currentUser !== null ? '/dashboard' : '/login' ?>" class="btn gf-btn-outline">
                    <?= $currentUser !== null ? 'Usar una plantilla' : 'Acceder para usarlas' ?> <i class="fa-solid fa-arrow-right ms-1"></i>
                </a>
            </div>

            <div class="row g-3">
                <?php
                $tplIcons = [
                    'encuesta-satisfaccion' => 'fa-face-smile',
                    'control-asistencia'    => 'fa-clipboard-user',
                    'evento-inscripcion'    => 'fa-calendar-check',
                    'feedback-curso'        => 'fa-graduation-cap',
                    'quiz-conocimiento'     => 'fa-circle-question',
                    'sondeo-rapido'         => 'fa-bolt',
                ];
                foreach ($allTemplates as $tpl):
                    $tKey  = (string) ($tpl['key'] ?? '');
                    $tName = (string) ($tpl['name'] ?? 'Plantilla');
                    $tDesc = (string) ($tpl['description'] ?? '');
                    $tQ    = (int) ($tpl['questions'] ?? 0);
                    $tSec  = (int) ($tpl['sections'] ?? 0);
                    $tIcon = $tplIcons[$tKey] ?? 'fa-file-lines';
                ?>
                <div class="col-md-6 col-lg-4">
                    <div class="vf-tpl-showcase-card">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <span class="vf-tpl-showcase-icon"><i class="fa-solid <?= View::escape($tIcon) ?>"></i></span>
                            <span class="vf-tpl-meta-pill">
                                <?= $tQ ?> pregunta<?= $tQ === 1 ? '' : 's' ?><?php if ($tSec > 0): ?> · <?= $tSec ?> secc.<?php endif; ?>
                            </span>
                        </div>
                        <h3 class="vf-tpl-showcase-title"><?= View::escape($tName) ?></h3>
                        <p class="vf-tpl-showcase-desc"><?= View::escape($tDesc !== '' ? $tDesc : 'Estructura lista para adaptar a tu equipo.') ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Bloque de Seguridad y Gobernanza (tarjeta oscura de alto contraste) -->
    <section class="vf-section pt-2" id="seguridad">
        <div class="container-xl">
            <div class="vf-security-panel">
                <div class="row align-items-center g-4 mb-4">
                    <div class="col-lg-7">
                        <span class="vf-sec-kicker">Seguridad y gobernanza</span>
                        <h2 class="vf-sec-h2">Protección integrada desde la base de datos hasta el navegador</h2>
                    </div>
                    <div class="col-lg-5">
                        <p class="vf-sec-lead mb-0">
                            Pensado para entornos institucionales donde cada permiso, archivo adjunto y dato personal cuenta.
                        </p>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6 col-lg-3">
                        <div class="vf-sec-tile">
                            <i class="fa-solid fa-users-gear"></i>
                            <h3>RBAC granular</h3>
                            <p>Roles del sistema y personalizados, grupos de roles y permisos directos sumables.</p>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="vf-sec-tile">
                            <i class="fa-solid fa-eye-slash"></i>
                            <h3>Máscara PII automática</h3>
                            <p>Oculta datos personales, IP y user-agent a quienes no tengan el permiso <code>responses.pii</code>.</p>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="vf-sec-tile">
                            <i class="fa-solid fa-shield-halved"></i>
                            <h3>Defensa anti-abuso</h3>
                            <p>Tokens CSRF, CSP estricta sin scripts inline, honeypot, Cloudflare Turnstile y rate limits.</p>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <div class="vf-sec-tile">
                            <i class="fa-solid fa-file-shield"></i>
                            <h3>Auditoría y privacidad</h3>
                            <p>Log de eventos de seguridad, adjuntos fuera de <code>public/</code> y secretos cifrados con <code>APP_KEY</code>.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Preguntas frecuentes -->
    <section class="vf-section" id="faqs">
        <div class="container-xl gf-faq-container">
            <div class="vf-section-head text-center mx-auto mb-4">
                <span class="vf-section-kicker">Preguntas frecuentes</span>
                <h2 class="vf-section-h2">Resuelve tus dudas sobre <?= View::escape($appName) ?></h2>
            </div>

            <div class="gf-faq-toolbar">
                <button type="button" class="gf-faq-toggle-all" data-gf-faq-toggle-all aria-expanded="false">
                    Expandir todo
                </button>
            </div>

            <div class="gf-faq-list" data-gf-faq-list>
                <div class="gf-faq-item">
                    <button type="button" class="gf-faq-trigger" aria-expanded="false" aria-controls="faq-1" id="faq-btn-1">
                        <span>¿De qué formas puedo compartir y restringir un formulario?</span>
                        <i class="fa-solid fa-chevron-down gf-faq-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="gf-faq-panel" id="faq-1" role="region" aria-labelledby="faq-btn-1" hidden>
                        <p>
                            Cada formulario publicado ofrece enlace directo, código QR en SVG, vista imprimible e iframe embebible. Puedes dejarlo público o restringirlo por verificación de correo, lista permitida (allowlist) o padrón de participantes con códigos personales e invitaciones por email.
                        </p>
                    </div>
                </div>

                <div class="gf-faq-item">
                    <button type="button" class="gf-faq-trigger" aria-expanded="false" aria-controls="faq-2" id="faq-btn-2">
                        <span>¿Puedo editar un formulario sin perder cambios ni publicar a medias?</span>
                        <i class="fa-solid fa-chevron-down gf-faq-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="gf-faq-panel" id="faq-2" role="region" aria-labelledby="faq-btn-2" hidden>
                        <p>
                            Sí. El constructor guarda un borrador automático mientras trabajas y permite abrir una vista previa real que valida el formulario sin guardar respuestas. Solo al pulsar «Guardar» se actualiza la estructura viva; si la revisión está activa, vuelve a borrador para su aprobación.
                        </p>
                    </div>
                </div>

                <div class="gf-faq-item">
                    <button type="button" class="gf-faq-trigger" aria-expanded="false" aria-controls="faq-3" id="faq-btn-3">
                        <span>¿Cómo se analizan, protegen y exportan las respuestas?</span>
                        <i class="fa-solid fa-chevron-down gf-faq-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="gf-faq-panel" id="faq-3" role="region" aria-labelledby="faq-btn-3" hidden>
                        <p>
                            El panel incluye gráficos automáticos por pregunta, inspección individual, descarga autenticada de adjuntos, exportación en CSV y JSON, y envío automático de webhooks firmados con HMAC-SHA256. Los campos marcados como personales se enmascaran para usuarios sin permiso PII.
                        </p>
                    </div>
                </div>

                <div class="gf-faq-item">
                    <button type="button" class="gf-faq-trigger" aria-expanded="false" aria-controls="faq-4" id="faq-btn-4">
                        <span>¿Cada cuenta puede personalizar su propia marca y colores?</span>
                        <i class="fa-solid fa-chevron-down gf-faq-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="gf-faq-panel" id="faq-4" role="region" aria-labelledby="faq-btn-4" hidden>
                        <p>
                            Sí. Desde «Mi marca y colores» cada usuario puede definir su nombre visible, color de acento, logo y favicon de forma independiente para su cuenta, y además cada formulario puede personalizar su propio tema visual.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Tarjeta final de cierre (CTA) -->
    <section class="vf-cta-wrap">
        <div class="container-xl">
            <div class="vf-cta-card">
                <div class="vf-cta-logo-wrap">
                    <?= View::brandLogo('gf-cta-logo') ?>
                </div>
                <h2 class="vf-cta-h2">Empieza a crear y analizar formularios con <?= View::escape($appName) ?></h2>
                <p class="vf-cta-p">
                    Accede a tu espacio de trabajo para diseñar formularios, gestionar participantes y revisar resultados en tiempo real.
                </p>
                <div class="gf-cta-actions">
                    <?php if ($currentUser !== null): ?>
                        <a href="/dashboard" class="btn gf-btn-primary gf-btn-lg">Ir a mis formularios</a>
                    <?php else: ?>
                        <a href="/login" class="btn gf-btn-primary gf-btn-lg">Acceder</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="gf-footer">
    <div class="container-xl gf-footer-inner">
        <div class="gf-footer-brand">
            <span class="gf-footer-name"><?= View::escape($appName) ?></span>
            <span class="gf-footer-sep">·</span>
            <span>Plataforma self-hosted de formularios</span>
        </div>
        <div class="gf-footer-links">
            <a href="#capacidades">Capacidades</a>
            <a href="#flujo">Cómo funciona</a>
            <a href="#plantillas">Plantillas</a>
            <a href="#seguridad">Seguridad</a>
            <a href="#faqs">Preguntas frecuentes</a>
            <a href="<?= $currentUser !== null ? '/dashboard' : '/login' ?>"><?= $currentUser !== null ? 'Mis formularios' : 'Acceder' ?></a>
        </div>
    </div>
</footer>
