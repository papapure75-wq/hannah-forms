<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Cache;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Config;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Form;
use App\Models\Submission;

class DashboardController
{
    public function index(): void
    {
        $user = Auth::user();

        if ($user === null) {
            Session::flash('error', 'Debes iniciar sesión.');
            Response::redirect('/login');
            return;
        }

        if (!Auth::can('dashboard.view')) {
            Response::forbidden();
            return;
        }

        // RBAC: alcance. Por defecto cada usuario ve SOLO sus formularios;
        // `forms.manage_all` (admin por defecto, otorgable a grupos) abre el
        // alcance a todos.
        $scopeAll = Auth::can('forms.manage_all');

        // M2 — Los tres filtros viajan en la URL (`/dashboard?q=…&estado=…`).
        // Antes eran de cliente sobre el listado entero, y con el `LIMIT` en SQL
        // eso solo habría roto la pantalla: buscando «norte» se pintarían las
        // doce tarjetas de la página y se ocultarían todas. Sin JS el mismo
        // formulario GET con las cuatro cosas dentro.
        $filtros = self::filtrosDeUrl();
        $inTrash = $filtros['estado'] === 'trash';
        $pageNum = max(1, (int) Request::query('page', '1'));
        $listado = $inTrash
            ? Form::trashedPage((int) $user['id'], $scopeAll, $filtros, $pageNum)
            : Form::page((int) $user['id'], $scopeAll, $filtros, $pageNum);

        // Las cuentas de las tarjetas son del alcance entero y no dependen de la
        // página ni de los filtros, así que van cacheadas aparte: son el agregado
        // caro (dos COUNT sobre el alcance) y lo que antes se pintaba contando
        // el array de formularios que ahora son doce. Un fallo de caché se
        // calcula en vivo; nunca rompe el request.
        //
        // F3 (sigue igual): la insignia de cada tarjeta y el aviso de «hay N en
        // revisión» salen de ESTE MISMO array. Si el aviso lo sacara otra
        // consulta, una revisión recién hecha dejaría los dos números
        // discrepando hasta un minuto.
        $cacheKey = 'dash:stats:' . ($scopeAll ? 'all' : (string) $user['id']);
        $stats = Cache::remember($cacheKey, 60, static function () use ($scopeAll, $user): array {
            return Form::counts((int) $user['id'], $scopeAll);
        });

        $ownTrashCount = $inTrash ? count(Form::trashedIdsForUser((int) $user['id'])) : 0;
        $pageFormIds = array_map(static fn (array $f): int => (int) ($f['id'] ?? 0), $listado['items']);
        $folders = \App\Models\FormFolder::forOwner((int) $user['id']);
        $tags = \App\Models\FormTag::forOwner((int) $user['id']);
        $tagsByForm = $inTrash ? [] : \App\Models\FormTag::forForms($pageFormIds);
        $sharesByForm = $inTrash ? [] : \App\Models\FormShare::effectiveLevelsForForms($pageFormIds, (int) $user['id']);

        $canReview = Auth::can('forms.review');
        $viewData = [
            'csrf'  => Csrf::token(),
            'user'  => $user,
            'forms' => $listado['items'],
            'listado' => $listado,
            'filtros' => $filtros,
            'inTrash' => $inTrash,
            'ownTrashCount' => $ownTrashCount,
            'folders' => $folders,
            'tags' => $tags,
            'tagsByForm' => $tagsByForm,
            'sharesByForm' => $sharesByForm,
            'stats' => $stats,
            'canReview' => $canReview,
            // V5 — Serie de actividad para el sparkline de cada tarjeta (días
            // locales, consulta única para todos los forms de la página).
            'activity' => $inTrash ? ['forms' => [], 'max' => 0] : Submission::activityByForms($pageFormIds),
            // P9 — Plantillas de arranque (database/templates) para el modal.
            'templates' => \App\Services\TemplateService::list(),
            // Plantillas propias (personales del usuario + globales de la instancia).
            'userTemplates' => \App\Models\FormTemplate::listForUser((int) $user['id'], Auth::can('admin.access')),
            'canCreate' => Auth::can('forms.create'),
            'canGlobalTemplate' => Auth::can('admin.access'),
            // La tarjeta «en blanco» es una entrada más: la vista la pinta con
            // el mismo nombre/descripción que el servidor usa al crear.
            'blank' => \App\Services\TemplateService::blank(),
        ];

        // Búsqueda y filtros en vivo por fetch (sin recargar la página ni perder
        // el foco del buscador). Peticiones normales siguen sirviendo HTML completo.
        if (Request::wantsJson()) {
            $resultsHtml = View::partial('dashboard/index', $viewData + ['onlyResults' => true]);
            $emptyTrashHtml = '';
            if ($inTrash && $ownTrashCount > 0) {
                $emptyTrashHtml = '<form method="post" action="/forms/trash/empty" class="m-0" id="btnEmptyTrashForm"'
                    . ' data-vf-dash-live="empty-trash"'
                    . ' data-confirm="¿Vaciar tu papelera? Se eliminarán definitivamente tus formularios en papelera junto con todas sus respuestas y archivos adjuntos. Esta acción no se puede deshacer."'
                    . ' data-confirm-ok="Vaciar papelera">'
                    . Csrf::field()
                    . '<button type="submit" class="btn btn-sm gf-btn-danger-ghost">'
                    . '<i class="fa-solid fa-trash-can me-1"></i>Vaciar papelera'
                    . '</button></form>';
            }

            $bannersHtml = '';
            if (!$inTrash && ($stats['in_review'] ?? 0) > 0) {
                $nRev = (int) $stats['in_review'];
                $bannersHtml = '<div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 px-3 small app-share-hint" role="alert">'
                    . '<i class="fa-solid fa-hourglass-half"></i>'
                    . '<span>' . $nRev . ' formulario' . ($nRev === 1 ? '' : 's') . ' en revisión: no se sirve al público hasta que se apruebe.</span>'
                    . ($canReview ? '<a href="/review" class="alert-link ms-auto">Ir a la bandeja de revisión <i class="fa-solid fa-arrow-right ms-1"></i></a>' : '')
                    . '</div>';
            } elseif ($inTrash) {
                $bannersHtml = '<div class="gf-trash-banner d-flex flex-wrap align-items-center gap-2 mb-3 small" role="status">'
                    . '<i class="fa-solid fa-trash-arrow-up"></i>'
                    . '<span>Los formularios en la papelera no son accesibles al público y conservan sus respuestas intactas hasta que los elimines definitivamente.</span>'
                    . '</div>';
            }

            Response::json([
                'ok'               => true,
                'html'             => $resultsHtml,
                'empty_trash_html' => $emptyTrashHtml,
                'banners_html'     => $bannersHtml,
                'in_trash'         => $inTrash,
                'own_trash_count'  => $ownTrashCount,
                'filtros'          => $filtros,
                'stats'            => $stats,
                'total'            => (int) ($listado['total'] ?? 0),
                'page'             => (int) ($listado['page'] ?? 1),
                'pages'            => (int) ($listado['pages'] ?? 1),
                'csrf_token'       => Csrf::token(),
            ]);
            return;
        }

        // F3 — Solo quien puede aprobar ve los botones de acción; el aviso
        // de «hay N esperando» lo ve cualquiera con formularios en alcance,
        // porque también tiene que saber por qué uno no aparece publicado.
        View::render('dashboard/index', $viewData);
    }

    /**
     * Los filtros del listado, ya validados contra las listas blancas del
     * modelo. Un `estado` o un `orden` que no existe se cambian por el
     * predeterminado en vez de acabar en el SQL: es la URL, y una URL escrita a
     * mano no es una lista de valores posibles.
     */
    private static function filtrosDeUrl(): array
    {
        $estado = (string) Request::query('estado', '');
        $orden = (string) Request::query('orden', '');
        $propiedad = (string) Request::query('propiedad', '');
        $carpeta = (string) Request::query('carpeta', '');
        $etiqueta = (string) Request::query('etiqueta', '');

        $estadoValido = ($estado === 'trash' || in_array($estado, Form::STATUS, true)) ? $estado : '';
        $propValida = in_array($propiedad, ['mine', 'shared'], true) ? $propiedad : '';
        $carpetaValida = ($carpeta === 'none' || (ctype_digit($carpeta) && (int) $carpeta > 0)) ? $carpeta : '';
        $etiquetaValida = (ctype_digit($etiqueta) && (int) $etiqueta > 0) ? $etiqueta : '';

        return [
            'q'         => (string) Request::query('q', ''),
            'estado'    => $estadoValido,
            'orden'     => in_array($orden, Form::ORDENES, true) ? $orden : 'updated',
            'propiedad' => $propValida,
            'carpeta'   => $carpetaValida,
            'etiqueta'  => $etiquetaValida,
        ];
    }
}