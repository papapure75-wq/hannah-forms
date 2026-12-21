<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Access;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\DashboardLimit;
use App\Core\Request;
use App\Core\Response;
use App\Core\SecurityLog;
use App\Core\Session;
use App\Core\View;
use App\Models\Field;
use App\Models\Form;
use App\Models\FormAccess;
use App\Models\FormParticipant;
use App\Services\FormPanel;
use App\Services\FormSettings;
use App\Services\ReviewPolicy;
use App\Services\RosterImportPending;
use App\Services\RosterPanel;
use App\Services\TemplateService;

class FormController
{
    /**
     * Alta de formulario. Además del modo «en blanco» acepta P9 una
     * `template` (key de database/templates): la estructura y los settings de
     * la plantilla se aplican tras crearlo; si algo falla, se borra el
     * formulario para no dejar restos a medias.
     */
    public function create(): void
    {
        if (!Csrf::verifyRequest()) {
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/dashboard');
            return;
        }

        // RBAC: sin permiso de creación no hay nada que hacer aquí.
        if (!Auth::can('forms.create')) {
            Response::forbidden();
            return;
        }

        $title = trim(Request::post('title', ''));
        $description = trim(Request::post('description', ''));
        $templateKey = trim(Request::post('template', ''));

        $template = null;
        if ($templateKey !== '') {
            $template = TemplateService::loadForUser($templateKey, (int) Auth::id());
            if ($template === null) {
                Session::flash('error', 'La plantilla seleccionada no existe.');
                Response::redirect('/dashboard');
                return;
            }
            // Título/descripción: los de la plantilla salvo que un POST los traiga.
            if ($title === '') {
                $title = trim((string) ($template['name'] ?? ''));
            }
            if ($description === '') {
                $description = trim((string) ($template['description'] ?? ''));
            }
        } else {
            // La galería ya NO tiene campos de título ni descripción: lo que se
            // lee en la tarjeta «en blanco» es lo que queda guardado, y sale de
            // `TemplateService::blank()` para que la vista y el servidor no
            // puedan divergir. Un POST con `title`/`description` todavía manda
            // (lo usa el smoke), pero la UI ya no los envía.
            $blank = TemplateService::blank();
            if ($title === '') {
                $title = trim((string) $blank['name']);
            }
            if ($description === '') {
                $description = trim((string) $blank['description']);
            }
        }

        // Red de seguridad: un título vacío (p. ej. una plantilla sin `name`)
        // nacería como cadena vacía, y el dueño lo renombra en el builder.
        if ($title === '') {
            $title = 'Formulario sin título';
        }

        if (mb_strlen($title) > 190) {
            Session::flash('error', 'El título no puede superar los 190 caracteres.');
            Response::redirect('/dashboard');
            return;
        }

        // F5.3 — techo de creaciones por usuario por hora (spam de formularios).
        if (!DashboardLimit::createAllowed()) {
            Session::flash('error', 'Llegaste al límite de formularios por hora. Intenta más tarde.');
            Response::redirect('/dashboard');
            return;
        }

        $formId = Form::create(Auth::id(), $title, $description);

        if ($template !== null) {
            $error = $this->applyTemplate($formId, $template);
            if ($error !== null) {
                // Sin restos: si la plantilla no se pudo aplicar, se elimina
                // el formulario recién creado.
                Form::delete($formId);
                Session::flash('error', 'No se pudo crear el formulario desde la plantilla: ' . $error);
                Response::redirect('/dashboard');
                return;
            }
            Session::flash('success', 'Formulario creado desde la plantilla «' . (string) ($template['name'] ?? $templateKey) . '». Revísalo en el builder.');
            Response::redirect('/forms/' . $formId . '/builder');
            return;
        }

        Session::flash('success', 'Formulario creado. Ahora puedes agregar campos.');
        Response::redirect('/forms/' . $formId . '/builder');
        return;
    }

    /**
     * Aplica settings + campos de una plantilla a un formulario recién creado.
     *
     * @param array<string, mixed> $template
     */
    private function applyTemplate(int $formId, array $template): ?string
    {
        if (isset($template['settings']) && is_array($template['settings'])) {
            Form::saveSettings($formId, $template['settings']);
        }
        $normalized = TemplateService::normalizeStructure((array) ($template['fields'] ?? []));
        if ($normalized['error'] !== null) {
            return $normalized['error'];
        }
        return TemplateService::apply($formId, $normalized['items']);
    }

    public function show(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }

        if (!$this->canAccess($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        $canEdit = $this->canEdit($form, (int) $user['id']);
        $canShare = Access::canShare((int) $form['user_id']);
        $shareLevel = ((int) $form['user_id'] === (int) $user['id'])
            ? null
            : Access::shareLevel($id);

        $settings = Form::settings($id);
        $ownerId = (int) $form['user_id'];

        View::render('dashboard/forms/show', [
            'form'            => $form,
            'user'            => $user,
            'csrf'            => Csrf::token(),
            'canEdit'         => $canEdit,
            'canDelete'       => $this->canDelete($form, (int) $user['id']),
            'canShare'        => $canShare,
            'shareLevel'      => $shareLevel,
            'ownerFolders'    => $canEdit ? \App\Models\FormFolder::forOwner($ownerId) : [],
            'formTags'        => \App\Models\FormTag::forForm($id),
            'ownerTags'       => $canEdit ? \App\Models\FormTag::forOwner($ownerId) : [],
            'shares'          => $canShare ? \App\Models\FormShare::forForm($id) : [],
            'shareableUsers'  => $canShare ? \App\Models\FormShare::shareableUsers($ownerId) : [],
            'shareableGroups' => $canShare ? \App\Models\FormShare::shareableGroups() : [],
            'settings'        => $settings,
            'shareUrl'   => \App\Core\PublicUrl::fillUrl((string) $form['slug']),
            'embedUrl'   => \App\Core\PublicUrl::embedUrl((string) $form['slug']),
            // La URL se dedujo (o se resolvió a una dirección local): el enlace
            // y el QR solo abrirán desde esta red. Ver App\Core\PublicUrl.
            'publicUrlIsLocal' => \App\Core\PublicUrl::isLocalBase(),
            // F3 — la vista decide qué botón pintar según esto: con revisión
            // activa, «Publicar» dejaría de existir para un dueño no exento.
            'reviewRequired' => ReviewPolicy::requiredFor($form),
            'canReview'      => Auth::can('forms.review'),
            'reviewTrail'    => Form::reviewTrail($id),
            'changeLog'      => \App\Models\FormChangeLog::recentForForm($id, 15),
            // Las etiquetas de los campos de tipo email alimentan el datalist de
            // la confirmación: `notify.confirmation.to_field` se resuelve por
            // etiqueta EXACTA y `Notifier` se come el fallo en silencio (una
            // línea de log, ningún aviso), así que la lista es lo que quita la
            // adivinanza. El builder lo sacaba de su estado en memoria; aquí se
            // lee de la BD, que es donde están de verdad.
            'emailFieldLabels' => $this->emailFieldLabels($id),
        ]);
    }

    /**
     * Pantalla del acceso y del listado de participantes.
     *
     * Antes era una tarjeta al final de la ficha; se movió aquí para aligerarla y
     * dar sitio al listado del roster (alta, importación, búsqueda). El modo y el
     * identificador se siguen editando en los ajustes de la ficha: esta pantalla
     * los lee, no los cambia.
     *
     * Mismos guards que `show()` —`canEdit` es la única puerta—, y los mismos
     * datos que alimentaban la tarjeta: la lista de la allowlist solo se carga en
     * ese modo (recortada a 200) y el roster solo se consulta en `roster`.
     */
    public function access(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        $settings = Form::settings($id);
        $mode = FormAccess::mode($settings);

        /* La búsqueda del listado se puede hacer sin recargar la pantalla: el
         * formulario es un GET y `dashboard.js` lo envía por `fetch` con
         * `X-Requested-With`, así que la misma ruta responde JSON. El hueco que
         * devuelve es `rosterList`, el mismo markup que pinta el GET normal
         * (viene de `RosterPanel::html()`), y por eso los dos caminos no pueden
         * divergir. Sin la cabecera —navegador sin JS o enlace compartido— la
         * petición sigue el camino de siempre y sirve la pantalla entera. */
        if (Response::wantsJson() && $mode === FormSettings::ACCESS_ROSTER) {
            Response::json([
                'ok'   => true,
                'html' => RosterPanel::html(
                    $id,
                    (string) Request::query('q', ''),
                    (int) Request::query('page', 1),
                    (string) Request::query('sort', 'cedula'),
                    ['list']
                ),
            ]);
            return;
        }

        View::render('dashboard/forms/access', [
            'form'        => $form,
            'user'        => $user,
            // F4 — La lista solo se carga en modo `allowlist`, que es el único
            // caso en que existe: en los otros dos son dos consultas de más en
            // cada visita a la pantalla. Y recortada a 200, porque pintar 5000
            // emails en un `<ul>` no ayuda a nadie a administrarlos.
            'accessMode'  => $mode,
            'accessList'  => $mode === FormSettings::ACCESS_ALLOWLIST
                ? FormAccess::allowlistFor($id, '', 200)
                : [],
            'accessCount' => $mode === FormSettings::ACCESS_ALLOWLIST
                ? FormAccess::allowlistCount($id)
                : 0,
            // Fase 5 — La búsqueda y la página de la lista de participantes son
            // un GET a ESTA misma pantalla (`?q=`, `?page=`, `?sort=`), y no un
            // fetch: así llegan sin JavaScript, se pueden compartir y el botón
            // «atrás» del navegador deshace una búsqueda. El ancla `#participantes`
            // es la que usan el POST nativo del alta y el redirect del
            // ParticipantController, así que también es lo que devuelve la
            // búsqueda.
            //
            // Y el informe de la importación se saca de la sesión AQUÍ, una sola
            // vez: es lo que hace que el camino sin JavaScript enseñe las filas
            // que no entraron y no solo cuántas fueron.
            'roster'      => $mode === FormSettings::ACCESS_ROSTER
                ? RosterPanel::data(
                    $id,
                    (string) Request::query('q', ''),
                    (int) Request::query('page', 1),
                    (string) Request::query('sort', 'cedula')
                )
                : null,
            'informe'     => $mode === FormSettings::ACCESS_ROSTER
                ? Session::takeValue('roster_report')
                : null,
            // El mapeo de una importación se guarda en la sesión y caduca a los
            // 30 minutos: sin pasarlo aquí, recargar la pantalla (el camino sin
            // JavaScript) perdía el formulario de mapeo y la importación no se
            // podía completar.
            'importMapping' => $mode === FormSettings::ACCESS_ROSTER
                ? RosterImportPending::obtener($id, (int) $user['id'])
                : null,
        ]);
    }

    /**
     * Etiquetas de los campos que pueden recoger un correo. Se excluyen
     * secciones y páginas por el mismo motivo que en el builder: no guardan
     * respuestas, así que no sirven de destinatario.
     *
     * @return array<int, string>
     */
    private function emailFieldLabels(int $formId): array
    {
        $campos = Field::byForm($formId);
        $etiquetas = [];
        foreach ($campos as $campo) {
            if (($campo['type'] ?? '') !== 'email') {
                continue;
            }
            $etiqueta = trim((string) ($campo['label'] ?? ''));
            if ($etiqueta !== '') {
                $etiquetas[] = $etiqueta;
            }
        }
        return $etiquetas;
    }

    public function update(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        // Sin recarga (`data-vf-async="slots"`): la misma puerta devuelve los
        // huecos de la ficha ya pintados. Con `!Csrf::verifyRequest()` hay que
        // tener cuidado con el orden: un token caducado en JSON es un aviso, y
        // en HTML es la vuelta de siempre.
        $json = Response::wantsJson();

        if (!Csrf::verifyRequest()) {
            if ($json) {
                Response::json(['ok' => false, 'error' => 'Token inválido.'], 419);
                return;
            }
            Session::flash('error', 'Token inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $fail = static function (string $mensaje) use ($json, $id): void {
            if ($json) {
                Response::json(['ok' => false, 'error' => $mensaje], 422);
                return;
            }
            Session::flash('error', $mensaje);
            Response::redirect('/forms/' . $id);
        };

        $title = trim(Request::post('title', ''));
        $description = trim(Request::post('description', ''));

        if ($title === '') {
            $fail('El título no puede estar vacío.');
            return;
        }

        if (mb_strlen($title) > 190) {
            $fail('El título no puede superar los 190 caracteres.');
            return;
        }

        $slugPost = Request::post('slug', null);
        $slug = null;
        if ($slugPost !== null) {
            if (!is_string($slugPost)) {
                $fail('La URL pública no es válida.');
                return;
            }
            $slug = Form::normalizeSlug($slugPost);
            if ($slug === '') {
                $fail('La URL pública no puede estar vacía.');
                return;
            }
            if (mb_strlen($slug) > 190) {
                $fail('La URL pública no puede superar los 190 caracteres.');
                return;
            }
            if ($slug !== (string) $form['slug'] && Form::slugInUse($slug, $id)) {
                $fail('Ya existe otro formulario con esa URL pública.');
                return;
            }
        }

        $slugCambio = $slug !== null && $slug !== (string) $form['slug'];

        // F3 — Con revisión activa, cualquier edición deja el formulario en
        // `draft` para que el dueño decida explícitamente cuándo enviarlo a
        // revisión.
        $needsReviewEdit = ReviewPolicy::requiredFor($form)
            && in_array($form['status'], ['published', 'approved'], true);

        try {
            Database::getInstance(Config::db())->transaccionar(static function () use ($id, $title, $description, $slug, $form, $needsReviewEdit): void {
                Form::update(
                    $id,
                    $title,
                    $description,
                    $needsReviewEdit ? 'draft' : $form['status'],
                    $slug
                );
                if ($needsReviewEdit) {
                    // La traza de aprobación y la fecha de petición no deben
                    // sobrevivir a un contenido que nadie miró ni a un formulario
                    // que ya no está en la cola: es lo mismo que hacía
                    // `submitForReview()` antes. La edición invalida la aprobación
                    // anterior, y eso queda en el historial dentro de la misma
                    // transacción.
                    Form::returnToDraft($id, Auth::id());
                }
            });
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $fail($e->getMessage());
            return;
        }

        $message = $needsReviewEdit
            ? 'Formulario actualizado. Como exige revisión, quedó en borrador.'
            : 'Formulario actualizado.';
        if ($slugCambio) {
            $message .= ' La URL pública cambió: los enlaces, QR e iframes anteriores dejan de funcionar.';
            SecurityLog::record('form.slug_change', (int) $form['id'] . ': ' . (string) $form['slug'] . ' -> ' . $slug);
        }

        if ($json) {
            FormPanel::json($id, $message);
            return;
        }

        Session::flash('success', $message);
        Response::redirect('/forms/' . $id);
        return;
    }

    /**
     * Ajustes OPERATIVOS del formulario (ficha `/forms/{id}`), en un POST aparte
     * del que ya existe para título y descripción.
     *
     * El motivo de que sean un POST propio y no campos más de `update()` es
     * `FormSettings::merge()`: cada puerta escribe solo los bloques que trae
     * (aquí los operativos, en el builder los de diseño), y `normalize()` —que
     * es el que limpia y sanea— arranca de los defaults. Sin el parche, guardar
     * el cupo volvería a su valor de fábrica el color del tema.
     *
     * La lista de bloques es `FormSettings::DASHBOARD_BLOCKS`: el recorte es la
     * puerta, no una comprobación posterior, así que un campo manipulative de
     * más en el POST se queda sin guardar.
     */
    public function updateSettings(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        $json = Response::wantsJson();

        if (!Csrf::verifyRequest()) {
            if ($json) {
                Response::json(['ok' => false, 'error' => 'Token inválido.'], 419);
                return;
            }
            Session::flash('error', 'Token inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $actuales = Form::settings($id);

        $errores = [];

        // El modo crudo se valida AQUÍ y no solo dentro de
        // `FormSettings::validate()` porque hace falta el valor saneado para
        // fusionar: `validate()` recibe el resultado, así que no puede
        // devolver «el modo no es válido» si antes lo cambiamos por `public`, y
        // quien lo escribió se quedaría creyendo que su formulario sigue
        // cerrado para todo el mundo.
        $modo = trim((string) Request::post('access_mode', (string) $actuales['access']['mode']));
        if (!in_array($modo, FormSettings::ACCESS_MODES, true)) {
            $errores[] = 'El modo de acceso no es válido.';
            $modo = (string) $actuales['access']['mode'];
        }

        $parche = FormSettings::fromDashboardPost(Request::postAll());
        // El identificador viaja en el mismo POST que el modo (su `<select>` está
        // al lado) y `fromDashboardPost()` lo deja puesto si vino. Esta línea le
        // pone encima el modo YA saneado, así que el identificador **sobrevive**:
        // antes era `$parche['access'] = ['mode' => $modo]`, que se lo comía sin
        // decir nada y dejaba un `<select>` que se podía cambiar y no se guardaba
        // —el peor de los fallos de ajustes, porque en pantalla parecía funcionar.
        $parche['access'] = array_merge(is_array($parche['access'] ?? null) ? $parche['access'] : [], ['mode' => $modo]);

        $fusionado = FormSettings::merge($actuales, $parche, FormSettings::DASHBOARD_BLOCKS);

        // Se valida DOS veces y no por redundancia: el parche crudo es lo que
        // conserva los valores que `normalize()` ya saneó (un color que no es
        // hex, un modo inventado) y que por eso hay que mirar antes de
        // fusionar; y el resultado fusionado es lo único que puede detectar las
        // combinaciones con lo que ya había guardado (cerrar antes de abrir,
        // dejar los avisos sin destinatario con los de antes puestos).
        $errores[] = FormSettings::validate($parche);
        $errores[] = FormSettings::validate($fusionado);

        /* Fase 6 — Cambiar el identificador CON GENTE EN LA LISTA no es un cambio de
         * ajustes más, y por eso va aquí y no en `FormSettings::validate()`: el
         * identificador solo significa algo para el listado, así que un error suyo
         * necesita saber si el formulario tiene participantes, y `validate()` no
         * recibe el id del formulario.
         *
         * Y lo que hay que impedir no es un valor raro, es un formulario que deja
         * de dejar entrar a nadie sin decir nada. `identifier_value` está
         * desnormalizada y es la columna por la que la puerta busca: si el dueño
         * pasa de `cedula` a `correo` y las filas siguen con la cédula, la puerta
         * busca el correo de cada quien llega y no encuentra a nadie. Con la lista
         * reescrita (`FormParticipant::reidentificar()`) el problema no aparece,
         * pero solo se puede resolver si nadie se queda sin identidad y si dos
         * personas no pasan a compartir la misma, que es el `UNIQUE` de la puerta.
         *
         * El `code` NO se toca nunca en ese cambio: es la credencial que ya se
         * repartió, y vaciar la lista obligaría a repartirla otra vez. */
        $identificadorAntes = FormParticipant::identifierOf($actuales);
        $identificadorDespues = FormParticipant::identifierOf($fusionado);
        $cambiaIdentificador = $identificadorAntes !== $identificadorDespues;
        $plan = ['a_cambiar' => 0];

        if ($cambiaIdentificador) {
            $plan = FormParticipant::planDeReidentificacion($id, $identificadorDespues);

            if ($plan['sin_identidad'] > 0) {
                $errores[] = sprintf(
                    'No se puede cambiar el identificador a «%s»: %d persona%s de la lista no lo tiene%s. Rellénalo en la lista o quita a quien no lo tenga.',
                    self::rotuloIdentificador($identificadorDespues),
                    $plan['sin_identidad'],
                    $plan['sin_identidad'] === 1 ? '' : 's',
                    $plan['sin_identidad'] === 1 ? '' : 'n'
                );
            } elseif ($plan['repetidos_cuento'] > 0) {
                $errores[] = sprintf(
                    'No se puede cambiar el identificador a «%s»: %d persona%s pasarían a compartir la misma identidad (%s). Corrige la lista antes de cambiarlo.',
                    self::rotuloIdentificador($identificadorDespues),
                    $plan['repetidos_cuento'],
                    $plan['repetidos_cuento'] === 1 ? '' : 's',
                    implode(', ', array_map(static fn(string $v): string => '«' . $v . '»', $plan['repetidos']))
                );
            }
        }

        $errores = array_values(array_unique(array_filter($errores)));

        if ($errores !== []) {
            if ($json) {
                Response::json(['ok' => false, 'error' => implode(' ', $errores)], 422);
                return;
            }
            Session::flash('error', implode(' ', $errores));
            Response::redirect('/forms/' . $id);
            return;
        }

        /* Los ajustes y la reescritura de `identifier_value` van en la MISMA
         * transacción, y no por ordenado: son las dos mitades de una sola decisión.
         * Guardar el ajuste y reescribir después deja, si la segunda falla, un
         * formulario cuyo ajuste dice «correo» y cuya lista dice «cédula» — es decir,
         * cerrado a todo el mundo; y reescribir antes de guardar deja lo mismo al
         * revés. Con `transaccionar()` alrededor de las dos no hay ningún orden en
         * el que quede el formulario a medias, y `Database::transaccionar()` es
         * reentrante: la de `saveSettings()` se apoya en la de aquí.
         *
         * Y `reidentificar()` devuelve cuántas filas cambiaron, así que cuando no
         * hay nada que reescribir (la lista vacía, o el identificador nuevo que ya
         * era el de todas las filas) esto es exactamente el guardado de antes. */
        // F3/T8 — mismo criterio: con revisión activa, cualquier edición deja
        // el formulario en `draft` para que el dueño decida explícitamente
        // cuándo enviarlo a revisión. Se calcula ANTES de guardar porque la
        // degradación y su evento van dentro de la misma transacción.
        $needsReviewEdit = ReviewPolicy::requiredFor($form)
            && in_array($form['status'], ['published', 'approved'], true)
            && self::publishedChangesMatter($actuales, $fusionado);

        Database::getInstance(Config::db())->transaccionar(static function () use ($id, $fusionado, $identificadorDespues, $cambiaIdentificador, $plan, $needsReviewEdit): void {
            Form::saveSettings($id, $fusionado);
            if ($cambiaIdentificador && $plan['a_cambiar'] > 0) {
                FormParticipant::reidentificar($id, $identificadorDespues);
            }
            if ($needsReviewEdit) {
                Form::returnToDraft($id, Auth::id());
            }
        });

        $message = $needsReviewEdit
            ? 'Ajustes guardados. Como exige revisión, el formulario quedó en borrador.'
            : 'Ajustes guardados.';

        if ($json) {
            /* Solo los cuatro huecos del estado. La tarjeta de Acceso ya no se
             * repinta aquí: vive en su propia pantalla (`GET /forms/{id}/access`),
             * que se lee al abrirla, así que guardar el modo no deja ninguna
             * tarjeta desactualizada en la ficha. */
            FormPanel::json($id, $message);
            return;
        }

        Session::flash('success', $message);
        Response::redirect('/forms/' . $id);
        return;
    }

    /**
     * El nombre que el dueño ve del identificador, para los mensajes de error.
     *
     * Vive aquí y no en `FormSettings` porque es texto de interfaz del **panel**.
     * Las etiquetas del desplegable de la ficha son suyas y **están escritas en la
     * vista** (`views/dashboard/forms/show.php`): el error dice «cédula» en minúscula
     * dentro de una frase y el desplegable dice «Cédula» como nombre de columna, y
     * son dos textos distintos. Si un día se renombra a «Documento», hay que
     * cambiar los dos sitios: no comparten fuente, y conviene que no la compartan.
     */
    private static function rotuloIdentificador(string $identificador): string
    {
        return match ($identificador) {
            'correo' => 'correo',
            default  => 'cédula',
        };
    }

    /**
     * F3 — ¿Alguno de los ajustes de esta puerta cambia lo que un visitante se
     * encuentra? Un cambio de color o de idioma no re-puta en cola nada: lo que
     * justifica la revisión es tocar la oferta (acceso, agenda, cupo) o cómo
     * se recoge lo que se manda (avisos, webhook, gracias).
     */
    private static function publishedChangesMatter(array $antes, array $despues): bool
    {
        foreach (['access', 'schedule', 'quota', 'notify', 'webhook', 'thanks'] as $bloque) {
            if (($antes[$bloque] ?? null) !== ($despues[$bloque] ?? null)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Mueve un formulario activo a la papelera (soft delete).
     * Las respuestas y archivos adjuntos se conservan intactos hasta la
     * eliminación definitiva (`purge`).
     */
    public function delete(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canDelete($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            Session::flash('error', 'Token inválido.');
            Response::redirect('/dashboard');
            return;
        }

        Form::softDelete($id, (int) $user['id']);

        \App\Core\SecurityLog::record('form.trash', 'formulario #' . $id . ' (' . (string) $form['slug'] . ')');

        if (Response::wantsJson()) {
            $fromDash = trim((string) Request::post('context', '')) === 'dashboard';
            $payload = [
                'ok'         => true,
                'message'    => 'Formulario movido a la papelera.',
                'data'       => [
                    'form_id' => $id,
                    'stats'   => $this->dashboardStatsFor($user),
                ],
                'csrf_token' => Csrf::token(),
            ];
            if (!$fromDash) {
                $payload['redirect'] = '/dashboard';
            }
            Response::json($payload);
            return;
        }

        Session::flash('success', 'Formulario movido a la papelera.');
        Response::redirect('/dashboard');
        return;
    }

    /**
     * Restaura un formulario desde la papelera. Si otro formulario tomó su
     * slug mientras estaba eliminado, asigna uno único y avisa en el flash.
     */
    public function restore(int $id): void
    {
        $form = Form::findTrashed($id);
        $user = Auth::user();

        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado en la papelera.', 'error' => 'Formulario no encontrado en la papelera.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canDelete($form, (int) $user['id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para restaurar este formulario.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token inválido.');
            Response::redirect('/dashboard?estado=trash');
            return;
        }

        $res = Form::restore($id);
        if ($res === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }

        $detail = 'formulario #' . $id . ' (' . $res['slug'] . ')';
        if ($res['slug_changed']) {
            $detail .= ' [slug renombrado desde ' . $res['original_slug'] . ']';
        }
        \App\Core\SecurityLog::record('form.restore', $detail);

        $msg = $res['slug_changed']
            ? 'Formulario restaurado. Como la URL «' . $res['original_slug'] . '» ya estaba en uso, se asignó «' . $res['slug'] . '».'
            : 'Formulario restaurado correctamente.';

        if (Response::wantsJson()) {
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'form_id'         => $id,
                    'slug'            => $res['slug'],
                    'slug_changed'    => $res['slug_changed'],
                    'stats'           => $this->dashboardStatsFor($user),
                    'own_trash_count' => count(Form::trashedIdsForUser((int) $user['id'])),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', $msg);
        Response::redirect('/dashboard');
        return;
    }

    /**
     * Elimina definitivamente un formulario en la papelera, junto con sus
     * respuestas y archivos adjuntos físicos en `storage/`.
     */
    public function purge(int $id): void
    {
        $form = Form::findTrashed($id);
        $user = Auth::user();

        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado en la papelera.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canDelete($form, (int) $user['id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para eliminar definitivamente este formulario.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token inválido.');
            Response::redirect('/dashboard?estado=trash');
            return;
        }

        // P10/F1.1: purga en dos fases. Primero se recolectan las rutas mientras
        // existen las filas `answers`, luego se borra el formulario en BD y solo
        // después se eliminan los archivos físicos en disco.
        $orphanPaths = \App\Services\Uploader::pendingForForm($id);

        Form::delete($id);

        try {
            \App\Services\Uploader::purgePaths($orphanPaths);
        } catch (\Throwable $e) {
            error_log('[FormController] purgeForm(' . $id . '): ' . $e->getMessage());
        }

        \App\Core\SecurityLog::record(
            'form.purge',
            'formulario #' . $id . ' (' . Form::originalSlug((string) $form['slug']) . ')'
        );

        if (Response::wantsJson()) {
            Response::json([
                'ok'         => true,
                'message'    => 'Formulario eliminado definitivamente.',
                'data'       => [
                    'form_id'         => $id,
                    'stats'           => $this->dashboardStatsFor($user),
                    'own_trash_count' => count(Form::trashedIdsForUser((int) $user['id'])),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', 'Formulario eliminado definitivamente.');
        Response::redirect('/dashboard?estado=trash');
        return;
    }

    /**
     * Vacía la papelera eliminando definitivamente solo los formularios en
     * papelera propiedad del usuario actual.
     */
    public function emptyTrash(): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token inválido.');
            Response::redirect('/dashboard?estado=trash');
            return;
        }

        $userId = (int) $user['id'];
        $ids = Form::trashedIdsForUser($userId);
        $purged = 0;

        foreach ($ids as $fid) {
            $form = Form::findTrashed($fid);
            if ($form === null || !$this->canDelete($form, $userId)) {
                continue;
            }
            $orphanPaths = \App\Services\Uploader::pendingForForm($fid);
            Form::delete($fid);
            try {
                \App\Services\Uploader::purgePaths($orphanPaths);
            } catch (\Throwable $e) {
                error_log('[FormController] emptyTrash(' . $fid . '): ' . $e->getMessage());
            }
            \App\Core\SecurityLog::record(
                'form.purge',
                'formulario #' . $fid . ' (' . Form::originalSlug((string) $form['slug']) . ') [vaciar papelera]'
            );
            $purged++;
        }

        $msg = $purged === 0
            ? 'Tu papelera ya estaba vacía.'
            : ($purged === 1
                ? 'Se eliminó definitivamente 1 formulario de tu papelera.'
                : 'Se eliminaron definitivamente ' . $purged . ' formularios de tu papelera.');

        if (Response::wantsJson()) {
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'purged'          => $purged,
                    'purged_ids'      => $ids,
                    'stats'           => $this->dashboardStatsFor($user),
                    'own_trash_count' => 0,
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', $msg);
        Response::redirect('/dashboard?estado=trash');
        return;
    }

    public function publish(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        // F3 — Si el formulario exige revisión, publicar desde aquí lo saltaría
        // entero: el botón «Publicar» que el dueño tiene delante equivaldría a
        // aprobarse a uno mismo. La única excepción es que ya esté aprobado: ese
        // formulario YA pasó por la revisión y publicarlo es exactamente el paso
        // siguiente que se le dejó al dueño. Se rechaza con un mensaje que dice
        // qué hacer en su lugar, en vez de un 403 mudo (que el dueño no sabría
        // interpretar).
        if (ReviewPolicy::requiredFor($form) && $form['status'] !== 'approved') {
            $error = 'Este formulario exige revisión: envíalo a revisión para que lo apruebe alguien con el permiso.';
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'error' => $error], 422);
                return;
            }
            Session::flash('error', $error);
            Response::redirect('/forms/' . $id);
            return;
        }

        Form::setStatus($id, 'published');
        // El trazo de «quién publicó esto» es este y no la aprobación: con el
        // nuevo flujo las dos son acciones de gente distinta en momentos
        // distintos. Sin esta línea, publicar no dejaría rastro en el log.
        \App\Core\SecurityLog::record('form.publish', 'formulario #' . $id . ' (' . (string) $form['slug'] . ')');
        self::afterStatusChange($id, 'Formulario publicado. Ya puedes compartir el enlace.');
    }

    public function close(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        Form::setStatus($id, 'closed');
        self::afterStatusChange($id, 'Formulario cerrado. Ya no acepta respuestas.');
    }

    /**
     * Lo que hacen las dos acciones de estado (`publish()` y `close()`) una vez
     * que el estado está en la BD.
     *
     * Comparten las dos mitades porque un `redirect` a la misma ficha de la que
     * se viene no arregla nada por sí solo: sin recarga, quien cerró el
     * formulario se queda mirando la insignia de «Publicado», el QR de un
     * formulario que ya no acepta respuestas y un botón de «Cerrar» que sigue
     * ahí. El camino JSON devuelve los cuatro huecos de la ficha; el de
     * siempre, el 302 de siempre.
     */
    private static function afterStatusChange(int $id, string $message): void
    {
        if (Response::wantsJson()) {
            FormPanel::json($id, $message);
            return;
        }

        Session::flash('success', $message);
        Response::redirect('/forms/' . $id);
    }

    public function duplicate(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            Session::flash('error', 'Token inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        // RBAC (duplicar = crear) + F5.3 (techo de formularios por hora).
        if (!Auth::can('forms.create')) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para duplicar formularios.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!DashboardLimit::createAllowed()) {
            $limitMsg = 'Llegaste al límite de formularios por hora. Intenta más tarde.';
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $limitMsg, 'error' => $limitMsg], 429);
                return;
            }
            Session::flash('error', $limitMsg);
            Response::redirect('/forms/' . $id);
            return;
        }

        $newId = \App\Services\FormCloneService::clone($id, (int) $user['id'], 'Copia de ');
        \App\Core\SecurityLog::record('form.duplicate', 'copia de #' . $id . ' creada como #' . $newId);

        if (Response::wantsJson()) {
            $newForm = Form::find($newId, false);
            $cardHtml = '';
            if ($newForm !== null) {
                $newForm['submissions_count'] = 0;
                $newForm['last_submission_at'] = '';
                $cardHtml = View::partial('dashboard/_form_card', [
                    'form'         => $newForm,
                    'user'         => $user,
                    'tagsByForm'   => [],
                    'sharesByForm' => [],
                    'activity'     => ['forms' => [], 'max' => 0],
                    'canCreate'    => Auth::can('forms.create'),
                    'canReview'    => Auth::can('forms.review'),
                ]);
            }
            Response::json([
                'ok'         => true,
                'message'    => 'Formulario duplicado. La copia está en borrador.',
                'data'       => [
                    'form_id'   => $newId,
                    'url'       => '/forms/' . $newId,
                    'card_html' => $cardHtml,
                    'stats'     => $this->dashboardStatsFor($user),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', 'Formulario duplicado. La copia está en borrador.');
        Response::redirect('/forms/' . $newId);
        return;
    }

    /**
     * Guarda la estructura actual de un formulario como plantilla reutilizable
     * (`personal` para cualquier dueño; `global` solo para administradores).
     */
    public function saveAsTemplate(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Sin permiso.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }

        $returnTo = trim(Request::post('return_to', ''));
        $redirect = ($returnTo === '/dashboard') ? '/dashboard' : ('/forms/' . $id);

        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect($redirect);
            return;
        }

        $name = trim(Request::post('name', ''));
        $description = trim(Request::post('description', ''));
        $requestedScope = trim(Request::post('scope', 'personal'));

        if ($name === '') {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Indica un nombre para la plantilla.', 'error' => 'Indica un nombre para la plantilla.'], 422);
                return;
            }
            Session::flash('error', 'Indica un nombre para la plantilla.');
            Response::redirect($redirect);
            return;
        }
        if (mb_strlen($name) > 190) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'El nombre de la plantilla no puede superar los 190 caracteres.', 'error' => 'Nombre demasiado largo.'], 422);
                return;
            }
            Session::flash('error', 'El nombre de la plantilla no puede superar los 190 caracteres.');
            Response::redirect($redirect);
            return;
        }
        if (mb_strlen($description) > 500) {
            $description = mb_substr($description, 0, 500);
        }

        $scope = ($requestedScope === \App\Models\FormTemplate::SCOPE_GLOBAL && Auth::can('admin.access'))
            ? \App\Models\FormTemplate::SCOPE_GLOBAL
            : \App\Models\FormTemplate::SCOPE_PERSONAL;

        $cleanSettings = TemplateService::sanitizeSettingsForTemplate(Form::settingsFrom($form));
        $payload = TemplateService::exportPayload($form, $cleanSettings);
        $payload['name'] = $name;
        $payload['description'] = $description;

        $questionsCount = 0;
        foreach ((array) ($form['fields'] ?? []) as $field) {
            $type = (string) ($field['type'] ?? '');
            if ($type !== '' && $type !== 'page' && $type !== 'section') {
                $questionsCount++;
            }
        }

        $tplId = \App\Models\FormTemplate::create(
            (int) $user['id'],
            $scope,
            $name,
            $description,
            $payload,
            $questionsCount
        );

        \App\Core\SecurityLog::record(
            'template.create',
            'plantilla #' . $tplId . ' (' . $scope . ') desde formulario #' . $id
        );

        $msg = $scope === \App\Models\FormTemplate::SCOPE_GLOBAL
            ? 'Plantilla «' . $name . '» guardada para toda la instancia.'
            : 'Plantilla «' . $name . '» guardada en Mis plantillas.';

        if (Response::wantsJson()) {
            $userTemplates = \App\Models\FormTemplate::listForUser((int) $user['id'], Auth::can('admin.access'));
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'template_id'    => $tplId,
                    'count'          => count($userTemplates),
                    'templates_html' => View::partial('dashboard/_user_templates_pane', ['userTemplates' => $userTemplates]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', $msg);
        Response::redirect($redirect);
        return;
    }

    /** Elimina una plantilla propia (solo su dueño o un administrador). */
    public function deleteTemplate(int $id): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/dashboard');
            return;
        }

        $template = \App\Models\FormTemplate::find($id);
        if ($template === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Plantilla no encontrada.', 'error' => 'Plantilla no encontrada.'], 404);
                return;
            }
            Response::notFound();
            return;
        }

        if (!\App\Models\FormTemplate::canManage($template, (int) $user['id'], Auth::can('admin.access'))) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para eliminar esta plantilla.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }

        \App\Models\FormTemplate::delete($id);
        \App\Core\SecurityLog::record('template.delete', 'plantilla #' . $id . ' (' . (string) ($template['name'] ?? '') . ')');
        $msg = 'Plantilla «' . (string) ($template['name'] ?? '') . '» eliminada.';

        if (Response::wantsJson()) {
            $userTemplates = \App\Models\FormTemplate::listForUser((int) $user['id'], Auth::can('admin.access'));
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'template_id'    => $id,
                    'count'          => count($userTemplates),
                    'templates_html' => View::partial('dashboard/_user_templates_pane', ['userTemplates' => $userTemplates]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', $msg);
        Response::redirect('/dashboard');
        return;
    }

    /**
     * QR (P7) del enlace público del formulario, en SVG (sin GD).
     * La URL se calcula del lado servidor a partir del slug: nunca se acepta
     * una url del cliente (evita abusos/open-referrer).
     */
    public function qrSvg(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canAccess($form, (int) $user['id'])) {
            Response::forbidden();
            return;
        }

        // La URL se calcula aquí, nunca desde el cliente (P7): si el slug
        // viniera de la request, un QR podría apuntar al formulario que el
        // atacante quiera en vez del que se está viendo.
        $url = \App\Core\PublicUrl::fillUrl((string) $form['slug']);

        // Headers solo fuera de CLI (en el runner la salida ya va a un buffer).
        if (PHP_SAPI !== 'cli') {
            header('Content-Type: image/svg+xml; charset=utf-8');
            header('Cache-Control: private, max-age=3600');
        }
        echo \App\Services\QrCode::svg($url);
    }

    /**
     * Vista imprimible (P9): maquetación de las preguntas para imprimir o
     * guardar como PDF desde el navegador. No envía datos de respuestas.
     */
    public function printForm(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }

        // El dueño (o quien tiene alcance global) puede imprimir su estructura.
        // Un revisor puro, que no puede abrir la ficha editable, sí necesita ver
        // las preguntas para decidir: se le deja esta vista READ-ONLY, y solo del
        // formulario que está en su cola. `in_review` es justo el estado que la
        // bandeja le enseña; un borrador ajeno no es asunto suyo.
        $canView = $this->canAccess($form, (int) $user['id']);
        $puedeRevisar = Auth::can('forms.review') && $form['status'] === 'in_review';
        if (!$canView && !$puedeRevisar) {
            Response::forbidden();
            return;
        }

        // Los settings salen de la fila que ya trajo `find()`: `Form::settings($id)`
        // volvería a consultar la misma tabla para leer lo que ya está en memoria.
        View::render('dashboard/forms/print', [
            'form'     => $form,
            'user'     => $user,
            'settings' => Form::settingsFrom($form),
            // El revisor no abre la ficha (es del dueño): su vuelta es la bandeja.
            'volverUrl'   => $canView ? '/forms/' . $id : '/review',
            'volverLabel' => $canView ? 'Volver al formulario' : 'Volver a la bandeja',
        ], null);
    }

    /**
     * Export de la estructura (P9) en el mismo formato declarativo de las
     * plantillas de database/templates: lo que se descarga se puede volver a
     * subir (copiar como .json nuevo) sin perder secciones ni condiciones.
     */
    public function exportStructure(int $id): void
    {
        $form = Form::find($id);
        $user = Auth::user();

        if ($form === null) {
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Access::canExport((int) $form['user_id'], (int) $form['id'])) {
            Response::forbidden();
            return;
        }

        // F5.3 — exportaciones por usuario por hora (barrer el almacén).
        if (!DashboardLimit::exportAllowed()) {
            Response::abort(429, 'Demasiadas exportaciones. Intenta más tarde.');
            return;
        }

        // Igual que en printForm: sin consulta de más.
        $payload = TemplateService::exportPayload($form, Form::settingsFrom($form));
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = $json === false ? '{}' : $json;
        $file = ((string) ($form['slug'] ?? 'formulario')) . '.template.json';

        // Headers solo fuera de CLI (en el runner ya se emitió salida); en web
        // la respuesta termina aquí, igual que Response::json.
        if (PHP_SAPI !== 'cli') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file) . '"');
            header('Cache-Control: private, no-store');
        }
        echo $json;

        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    // ---- Carpetas, etiquetas y propiedad compartida (migración 0026) ----

    public function createFolder(): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/dashboard');
            return;
        }

        $name = trim((string) Request::post('name', ''));
        $color = trim((string) Request::post('color', 'slate'));

        try {
            $fid = \App\Models\FormFolder::create((int) $user['id'], $name, $color);
            if (Response::wantsJson()) {
                $folders = \App\Models\FormFolder::forOwner((int) $user['id']);
                Response::json([
                    'ok'         => true,
                    'message'    => 'Carpeta creada.',
                    'data'       => [
                        'folder_id'       => $fid,
                        'folders'         => $folders,
                        'modal_list_html' => View::partial('dashboard/_folders_modal_list', ['folders' => $folders]),
                    ],
                    'csrf_token' => Csrf::token(),
                ]);
                return;
            }
            Session::flash('success', 'Carpeta creada.');
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $e->getMessage(), 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/dashboard');
    }

    public function updateFolder(int $id): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/dashboard');
            return;
        }

        $name = trim((string) Request::post('name', ''));
        $color = trim((string) Request::post('color', 'slate'));

        try {
            $ok = \App\Models\FormFolder::update($id, (int) $user['id'], $name, $color);
            if (!$ok) {
                if (Response::wantsJson()) {
                    Response::json(['ok' => false, 'message' => 'No tienes permiso para editar esta carpeta.', 'error' => 'Acceso denegado.'], 403);
                    return;
                }
                Response::forbidden();
                return;
            }
            if (Response::wantsJson()) {
                $folders = \App\Models\FormFolder::forOwner((int) $user['id']);
                Response::json([
                    'ok'         => true,
                    'message'    => 'Carpeta actualizada.',
                    'data'       => [
                        'folder_id'       => $id,
                        'folders'         => $folders,
                        'modal_list_html' => View::partial('dashboard/_folders_modal_list', ['folders' => $folders]),
                    ],
                    'csrf_token' => Csrf::token(),
                ]);
                return;
            }
            Session::flash('success', 'Carpeta actualizada.');
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $e->getMessage(), 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/dashboard');
    }

    public function deleteFolder(int $id): void
    {
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/dashboard');
            return;
        }

        $ok = \App\Models\FormFolder::delete($id, (int) $user['id']);
        if (!$ok) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para eliminar esta carpeta.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        $msg = 'Carpeta eliminada. Sus formularios quedaron sin carpeta.';
        if (Response::wantsJson()) {
            $folders = \App\Models\FormFolder::forOwner((int) $user['id']);
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'folder_id'       => $id,
                    'folders'         => $folders,
                    'modal_list_html' => View::partial('dashboard/_folders_modal_list', ['folders' => $folders]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }
        Session::flash('success', $msg);
        Response::redirect('/dashboard');
    }

    /**
     * Asigna carpeta y etiquetas a un formulario desde `/forms/{id}`.
     * La carpeta y las etiquetas pertenecen estrictamente al propietario del
     * formulario (`$form['user_id']`): nunca se permite asociar carpetas ajenas.
     */
    public function organize(int $id): void
    {
        $form = Form::find($id, false);
        $user = Auth::user();
        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!$this->canEdit($form, (int) $user['id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para organizar este formulario.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $ownerId = (int) $form['user_id'];
        $rawFolder = trim((string) Request::post('folder_id', ''));
        $folderId = null;
        if ($rawFolder !== '' && ctype_digit($rawFolder) && (int) $rawFolder > 0) {
            $folder = \App\Models\FormFolder::findForOwner((int) $rawFolder, $ownerId);
            if ($folder === null) {
                if (Response::wantsJson()) {
                    Response::json(['ok' => false, 'message' => 'La carpeta seleccionada no pertenece al propietario.', 'error' => 'Acceso denegado.'], 403);
                    return;
                }
                Response::forbidden();
                return;
            }
            $folderId = (int) $folder['id'];
        }

        Form::setFolder($id, $folderId);

        $rawTags = (string) Request::post('tags', '');
        $tagNames = array_values(array_filter(array_map('trim', explode(',', $rawTags)), static fn (string $t): bool => $t !== ''));
        \App\Models\FormTag::syncForForm($id, $ownerId, $tagNames);

        if (Response::wantsJson()) {
            $savedTags = array_map(static fn (array $t): string => (string) $t['name'], \App\Models\FormTag::forForm($id));
            Response::json([
                'ok'         => true,
                'message'    => 'Organización actualizada.',
                'data'       => [
                    'form_id'   => $id,
                    'folder_id' => $folderId,
                    'tags'      => $savedTags,
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', 'Organización actualizada.');
        Response::redirect('/forms/' . $id);
    }

    public function addShare(int $id): void
    {
        $form = Form::find($id, false);
        $user = Auth::user();
        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Access::canShare((int) $form['user_id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para compartir este formulario.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $targetType = trim((string) Request::post('target_type', 'user'));
        $targetId = (int) Request::post('target_id', '0');
        $level = trim((string) Request::post('access_level', 'viewer'));

        if ($targetId <= 0 || !in_array($level, \App\Models\FormShare::LEVELS, true)) {
            $err = 'Selecciona un destinatario y un nivel de acceso válidos.';
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $err, 'error' => $err], 422);
                return;
            }
            Session::flash('error', $err);
            Response::redirect('/forms/' . $id);
            return;
        }

        $db = Database::getInstance(Config::db());
        if ($targetType === 'group') {
            $grp = $db->fetch('SELECT id, name FROM role_groups WHERE id = :id', ['id' => $targetId]);
            if ($grp === null) {
                $err = 'El grupo seleccionado no existe.';
                if (Response::wantsJson()) {
                    Response::json(['ok' => false, 'message' => $err, 'error' => $err], 422);
                    return;
                }
                Session::flash('error', $err);
                Response::redirect('/forms/' . $id);
                return;
            }
            \App\Models\FormShare::grant($id, null, $targetId, $level, (int) $user['id']);
            SecurityLog::record('form.share_add', 'formulario #' . $id . ' compartido con grupo «' . $grp['name'] . '» (' . $level . ')');
            $msg = 'Acceso compartido con el grupo «' . $grp['name'] . '».';
        } else {
            if ($targetId === (int) $form['user_id']) {
                $err = 'El propietario ya tiene control total del formulario.';
                if (Response::wantsJson()) {
                    Response::json(['ok' => false, 'message' => $err, 'error' => $err], 422);
                    return;
                }
                Session::flash('error', $err);
                Response::redirect('/forms/' . $id);
                return;
            }
            $u = $db->fetch('SELECT id, name, email FROM users WHERE id = :id AND is_active = 1', ['id' => $targetId]);
            if ($u === null) {
                $err = 'El usuario seleccionado no existe o está inactivo.';
                if (Response::wantsJson()) {
                    Response::json(['ok' => false, 'message' => $err, 'error' => $err], 422);
                    return;
                }
                Session::flash('error', $err);
                Response::redirect('/forms/' . $id);
                return;
            }
            \App\Models\FormShare::grant($id, $targetId, null, $level, (int) $user['id']);
            SecurityLog::record('form.share_add', 'formulario #' . $id . ' compartido con usuario #' . $targetId . ' (' . $u['email'] . ', ' . $level . ')');
            $msg = 'Acceso compartido con ' . $u['name'] . '.';
        }

        if (Response::wantsJson()) {
            $shares = \App\Models\FormShare::forForm($id);
            Response::json([
                'ok'         => true,
                'message'    => $msg,
                'data'       => [
                    'count'     => count($shares),
                    'list_html' => View::partial('dashboard/forms/_share_modal_list', ['form' => $form, 'shares' => $shares]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', $msg);
        Response::redirect('/forms/' . $id);
    }

    public function updateShare(int $id): void
    {
        $form = Form::find($id, false);
        $user = Auth::user();
        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Access::canShare((int) $form['user_id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para modificar permisos compartidos.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $shareId = (int) Request::post('share_id', '0');
        $level = trim((string) Request::post('access_level', ''));

        if ($shareId <= 0 || !\App\Models\FormShare::updateLevel($shareId, $id, $level)) {
            $err = 'No se pudo actualizar el nivel de acceso.';
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $err, 'error' => $err], 422);
                return;
            }
            Session::flash('error', $err);
            Response::redirect('/forms/' . $id);
            return;
        }

        SecurityLog::record('form.share_update', 'formulario #' . $id . ' share #' . $shareId . ' → ' . $level);
        if (Response::wantsJson()) {
            $shares = \App\Models\FormShare::forForm($id);
            Response::json([
                'ok'         => true,
                'message'    => 'Nivel de acceso actualizado.',
                'data'       => [
                    'count'     => count($shares),
                    'list_html' => View::partial('dashboard/forms/_share_modal_list', ['form' => $form, 'shares' => $shares]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', 'Nivel de acceso actualizado.');
        Response::redirect('/forms/' . $id);
    }

    public function revokeShare(int $id): void
    {
        $form = Form::find($id, false);
        $user = Auth::user();
        if ($form === null) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Formulario no encontrado.', 'error' => 'Formulario no encontrado.'], 404);
                return;
            }
            Response::notFound();
            return;
        }
        if ($user === null) {
            Response::redirect('/login');
            return;
        }
        if (!Access::canShare((int) $form['user_id'])) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'No tienes permiso para revocar accesos.', 'error' => 'Acceso denegado.'], 403);
                return;
            }
            Response::forbidden();
            return;
        }
        if (!Csrf::verifyRequest()) {
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => 'Token de seguridad inválido.', 'error' => 'Token inválido.', 'csrf_token' => Csrf::token()], 419);
                return;
            }
            Session::flash('error', 'Token de seguridad inválido.');
            Response::redirect('/forms/' . $id);
            return;
        }

        $shareId = (int) Request::post('share_id', '0');
        if ($shareId <= 0 || !\App\Models\FormShare::revoke($shareId, $id)) {
            $err = 'No se encontró el acceso compartido.';
            if (Response::wantsJson()) {
                Response::json(['ok' => false, 'message' => $err, 'error' => $err], 404);
                return;
            }
            Session::flash('error', $err);
            Response::redirect('/forms/' . $id);
            return;
        }

        SecurityLog::record('form.share_revoke', 'formulario #' . $id . ' share #' . $shareId . ' revocado');
        if (Response::wantsJson()) {
            $shares = \App\Models\FormShare::forForm($id);
            Response::json([
                'ok'         => true,
                'message'    => 'Acceso revocado.',
                'data'       => [
                    'count'     => count($shares),
                    'list_html' => View::partial('dashboard/forms/_share_modal_list', ['form' => $form, 'shares' => $shares]),
                ],
                'csrf_token' => Csrf::token(),
            ]);
            return;
        }

        Session::flash('success', 'Acceso revocado.');
        Response::redirect('/forms/' . $id);
    }

    /** Contadores actualizados del dashboard para respuestas JSON en vivo. */
    private function dashboardStatsFor(array $user): array
    {
        return Form::counts((int) $user['id'], Auth::can('forms.manage_all'));
    }

    private function canAccess(array $form, int $userId): bool
    {
        return Access::canView((int) $form['user_id'], (int) ($form['id'] ?? 0));
    }

    private function canEdit(array $form, int $userId): bool
    {
        return Access::canEdit((int) $form['user_id'], (int) ($form['id'] ?? 0));
    }

    private function canDelete(array $form, int $userId): bool
    {
        return Access::canDelete((int) $form['user_id'], (int) ($form['id'] ?? 0));
    }
}