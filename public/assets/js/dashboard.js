/* VanillaForms — dashboard.js
 * Búsqueda, ordenación y copia de enlace.
 * Sin dependencias (usa Bootstrap solo para el dropdown del menú).
 *
 * M2 — La búsqueda y el orden ya NO filtran el listado entero en el
 * navegador: van en la URL (`?q=…&orden=…`) y el servidor pinta una página.
 * Aquí solo queda lo que hace que se sienta igual de rápido: el buscador
 * envía el formulario del GET con un retardo (como se escribe, no en cada
 * tecla) y el desplegable de orden envía al cambiar. Sin JS los dos son un
 * formulario GET normal y funcionan igual, y por eso no hay que replicar aquí
 * ningún filtro: lo que no se puede filtrar es lo que no se pinta.
 */
(function () {
    'use strict';

    /* Copiar enlace: delegado a nivel documento para que funcione también en el
     * detalle del formulario (views/dashboard/forms/show.php), que no tiene
     * #dashGrid. Común a index y forms/show. */
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-role="copy"], .btn-copy-link, .js-copy-url');
        if (btn) {
            e.preventDefault();
            copyLink(btn.dataset.url || '');
        }
    });

    const searchForm = document.querySelector('[data-vf-dash-search]');
    const search = document.getElementById('dashSearch');
    const sort = document.getElementById('dashSort');
    const resultsHost = document.getElementById('dashResults');

    /* ---------- envío del GET (interceptado por fetch en vivo) ----------
     * `requestSubmit()` relanza el evento `submit` que interceptamos abajo con
     * `e.preventDefault()` para actualizar `#dashResults` por AJAX sin recargar
     * la página ni quitar el foco del buscador. Sin JS cae al GET nativo. */
    function send(form) {
        if (form.requestSubmit) {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function readHidden(name) {
        if (!searchForm) return '';
        const inp = searchForm.querySelector('input[type="hidden"][name="' + name + '"]');
        return inp ? inp.value : '';
    }

    function setHidden(name, value) {
        if (!searchForm) return;
        let inp = searchForm.querySelector('input[type="hidden"][name="' + name + '"]');
        if (!inp) {
            inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = name;
            searchForm.appendChild(inp);
        }
        inp.value = value || '';
    }

    function buildDashboardUrl(state) {
        const params = new URLSearchParams();
        if (state.q && state.q.trim() !== '') params.set('q', state.q.trim());
        if (state.estado) params.set('estado', state.estado);
        if (state.orden && state.orden !== 'updated' && state.estado !== 'trash') params.set('orden', state.orden);
        if (state.propiedad && state.estado !== 'trash') params.set('propiedad', state.propiedad);
        if (state.carpeta && state.estado !== 'trash') params.set('carpeta', state.carpeta);
        if (state.etiqueta && state.estado !== 'trash') params.set('etiqueta', state.etiqueta);
        if (state.page && Number(state.page) > 1) params.set('page', String(state.page));
        const qs = params.toString();
        return qs === '' ? '/dashboard' : '/dashboard?' + qs;
    }

    function syncFilterControls(state) {
        const inTrash = state.estado === 'trash';
        setHidden('estado', state.estado);
        setHidden('orden', state.orden || 'updated');
        setHidden('propiedad', inTrash ? '' : state.propiedad);
        setHidden('carpeta', inTrash ? '' : state.carpeta);
        setHidden('etiqueta', inTrash ? '' : state.etiqueta);

        if (sort) {
            sort.value = state.orden || 'updated';
            sort.classList.toggle('d-none', inTrash);
        }

        const orgBar = document.getElementById('dashOrgToolbar');
        if (orgBar) {
            orgBar.classList.toggle('d-none', inTrash);
        }

        const folderSel = document.getElementById('dashFolder');
        if (folderSel) {
            folderSel.value = inTrash ? '' : (state.carpeta || '');
        }
        const tagSel = document.getElementById('dashTag');
        if (tagSel) {
            tagSel.value = inTrash ? '' : (state.etiqueta || '');
        }

        if (search) {
            search.placeholder = inTrash ? 'Buscar en la papelera…' : 'Buscar por título o descripción…';
        }

        const sectionTitle = document.getElementById('dashSectionTitle');
        if (sectionTitle) {
            sectionTitle.textContent = inTrash ? 'Papelera de formularios' : 'Formularios recientes';
        }

        document.querySelectorAll('#dashFilters a[data-vf-dash-status]').forEach((link) => {
            const st = link.getAttribute('data-vf-dash-status') || '';
            const active = st === (state.estado || '');
            link.classList.toggle('active', active);
            if (active) {
                link.setAttribute('aria-current', 'true');
            } else {
                link.removeAttribute('aria-current');
            }
            const linkUrl = buildDashboardUrl({
                q: state.q,
                estado: st,
                orden: state.orden,
                propiedad: st === 'trash' ? '' : state.propiedad,
                carpeta: st === 'trash' ? '' : state.carpeta,
                etiqueta: st === 'trash' ? '' : state.etiqueta,
                page: 1,
            });
            link.setAttribute('href', linkUrl);
        });

        document.querySelectorAll('.gf-prop-tabs a[data-vf-dash-prop]').forEach((link) => {
            const prop = link.getAttribute('data-vf-dash-prop') || '';
            const active = !inTrash && prop === (state.propiedad || '');
            link.classList.toggle('active', active);
            if (active) {
                link.setAttribute('aria-current', 'true');
            } else {
                link.removeAttribute('aria-current');
            }
            const linkUrl = buildDashboardUrl({
                q: state.q,
                estado: state.estado,
                orden: state.orden,
                propiedad: prop,
                carpeta: state.carpeta,
                etiqueta: state.etiqueta,
                page: 1,
            });
            link.setAttribute('href', linkUrl);
        });
    }

    function updateStatsFromPayload(stats) {
        if (!stats || typeof stats !== 'object') return;
        ['total', 'published', 'draft', 'submissions'].forEach((key) => {
            if (stats[key] === undefined) return;
            let text = String(stats[key]);
            try {
                text = Number(stats[key] || 0).toLocaleString('en-US');
            } catch (e) { /* fallback */ }
            document.querySelectorAll('[data-vf-stat="' + key + '"]').forEach((el) => {
                el.textContent = text;
            });
        });
        if (stats.trashed !== undefined) {
            const badge = document.getElementById('dashTrashBadge');
            if (badge) {
                const count = Number(stats.trashed || 0);
                badge.textContent = String(count);
                badge.classList.toggle('d-none', count <= 0);
            }
        }
    }

    /* ---------- toast ----------
     * Delegado en `window.vfToast` (app.js). El aviso flotante y sus clases son
     * globales, y la página de respuestas —que borra filas por fetch— también
     * los usa sin cargar este script: mantener dos copias del markup era tener
     * dos avisos que no se parecían. Aquí queda solo el nombre corto que usan
     * las tres llamadas de más abajo. */
    function toast(msg, type) {
        window.vfToast(msg, type);
    }

    function copyLink(url) {
        if (!url) {
            return;
        }
        // Si la URL ya es absoluta (http/https), usarla tal cual; si es relativa,
        // anteponer el origen para copiarla completa.
        if (/^https?:\/\//i.test(url)) {
            copyText(url, 'Enlace copiado');
            return;
        }
        copyText(window.location.origin + url, 'Enlace copiado');
    }

    /**
     * Copia texto tal cual. `copyLink` le antepone el origen, pero el enlace de
     * acceso (F4) llega ABSOLUTO desde el servidor —que es quien sabe cuál es la
     * URL pública real, con `PublicUrl`— y anteponerle el origen lo convertiría
     * en `http://localhost/https://formularios.example/e/...`.
     */
    function copyText(text, okMsg) {
        const done = () => toast(okMsg || 'Copiado');
        const fail = () => toast('No se pudo copiar', 'danger');

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, fail);
            return;
        }
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            done();
        } catch (e) {
            fail();
        }
        document.body.removeChild(ta);
    }

    /* ---------- init (búsqueda y filtros AJAX en vivo, cero recargas) ---------- */
    function attach() {
        let timer = null;
        let lastQuery = search ? search.value : '';
        let activeAbort = null;
        let requestSeq = 0;

        const state = {
            q: search ? search.value : '',
            estado: readHidden('estado'),
            orden: (sort && !sort.classList.contains('d-none') ? sort.value : readHidden('orden')) || 'updated',
            propiedad: readHidden('propiedad'),
            carpeta: readHidden('carpeta'),
            etiqueta: readHidden('etiqueta'),
            page: Number(new URLSearchParams(window.location.search).get('page') || '1') || 1,
        };

        function fetchLive(opts) {
            opts = opts || {};
            if (!resultsHost || typeof window.fetch !== 'function') {
                return false;
            }

            if (activeAbort) {
                activeAbort.abort();
                activeAbort = null;
            }
            if (typeof window.vfCloseOpenDropdowns === 'function') {
                window.vfCloseOpenDropdowns();
            }

            const url = buildDashboardUrl(state);
            syncFilterControls(state);

            if (window.history && typeof window.history.replaceState === 'function' && !opts.skipHistory) {
                window.history.replaceState(null, '', url);
            }

            const seq = ++requestSeq;
            const controller = typeof window.AbortController === 'function' ? new AbortController() : null;
            activeAbort = controller;
            resultsHost.classList.add('is-loading');

            fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                signal: controller ? controller.signal : undefined,
            })
                .then((res) => {
                    const ct = (res.headers && res.headers.get) ? (res.headers.get('content-type') || '') : '';
                    if (!res.ok || ct.indexOf('application/json') === -1) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then((data) => {
                    if (seq !== requestSeq || !data || data.ok !== true) {
                        return;
                    }
                    if (typeof data.html === 'string') {
                        resultsHost.innerHTML = data.html;
                    }
                    const emptySlot = document.getElementById('dashEmptyTrashSlot');
                    if (emptySlot && typeof data.empty_trash_html === 'string') {
                        emptySlot.innerHTML = data.empty_trash_html;
                    }
                    const bannersSlot = document.getElementById('dashBannersSlot');
                    if (bannersSlot && typeof data.banners_html === 'string') {
                        bannersSlot.innerHTML = data.banners_html;
                    }
                    if (data.stats) {
                        updateStatsFromPayload(data.stats);
                    }
                    if (data.csrf_token && typeof window.vfSyncCsrf === 'function') {
                        window.vfSyncCsrf(data.csrf_token);
                    }
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    toast('No se pudieron actualizar los resultados.', 'danger');
                })
                .finally(() => {
                    if (seq === requestSeq) {
                        resultsHost.classList.remove('is-loading');
                        activeAbort = null;
                    }
                });

            return true;
        }

        if (searchForm) {
            searchForm.addEventListener('submit', (e) => {
                if (!resultsHost || typeof window.fetch !== 'function') {
                    return;
                }
                e.preventDefault();
                if (timer) {
                    clearTimeout(timer);
                    timer = null;
                }
                state.q = search ? search.value : '';
                lastQuery = state.q;
                state.estado = readHidden('estado');
                state.orden = (sort ? sort.value : readHidden('orden')) || 'updated';
                state.propiedad = readHidden('propiedad');
                state.carpeta = readHidden('carpeta');
                state.etiqueta = readHidden('etiqueta');
                state.page = 1;
                fetchLive();
            });
        }

        if (search && searchForm) {
            search.addEventListener('input', () => {
                if (timer) {
                    clearTimeout(timer);
                }
                timer = setTimeout(() => {
                    if (search.value.trim() === lastQuery.trim()) {
                        return;
                    }
                    lastQuery = search.value;
                    state.q = search.value;
                    state.page = 1;
                    send(searchForm);
                }, 280);
            });
        }

        if (sort && searchForm) {
            sort.addEventListener('change', () => {
                state.orden = sort.value || 'updated';
                setHidden('orden', state.orden);
                state.page = 1;
                send(searchForm);
            });
        }

        // Tabs de estado (Todos, Publicados, Borradores, En revisión, Aprobados, Cerrados, Papelera)
        document.addEventListener('click', (e) => {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }

            const statusLink = e.target.closest('#dashFilters a[data-vf-dash-status]');
            if (statusLink && resultsHost) {
                e.preventDefault();
                if (timer) { clearTimeout(timer); timer = null; }
                const nextStatus = statusLink.getAttribute('data-vf-dash-status') || '';
                state.q = search ? search.value : state.q;
                lastQuery = state.q;
                state.estado = nextStatus;
                if (nextStatus === 'trash') {
                    state.propiedad = '';
                    state.carpeta = '';
                    state.etiqueta = '';
                }
                state.page = 1;
                fetchLive();
                return;
            }

            const propLink = e.target.closest('.gf-prop-tabs a[data-vf-dash-prop]');
            if (propLink && resultsHost) {
                e.preventDefault();
                if (timer) { clearTimeout(timer); timer = null; }
                state.q = search ? search.value : state.q;
                lastQuery = state.q;
                state.propiedad = propLink.getAttribute('data-vf-dash-prop') || '';
                state.page = 1;
                fetchLive();
                return;
            }

            const pageLink = e.target.closest('#dashResults .app-pager a[data-vf-page]');
            if (pageLink && resultsHost) {
                e.preventDefault();
                const targetPage = Number(pageLink.getAttribute('data-vf-page') || '1') || 1;
                state.page = targetPage;
                fetchLive();
                return;
            }

            const resetLink = e.target.closest('#dashResults a[data-vf-dash-reset]');
            if (resetLink && resultsHost) {
                e.preventDefault();
                if (timer) { clearTimeout(timer); timer = null; }
                state.q = '';
                lastQuery = '';
                state.estado = '';
                state.orden = 'updated';
                state.propiedad = '';
                state.carpeta = '';
                state.etiqueta = '';
                state.page = 1;
                if (search) {
                    search.value = '';
                }
                fetchLive();
            }
        });

        window.addEventListener('popstate', () => {
            if (!resultsHost) return;
            const qs = new URLSearchParams(window.location.search);
            state.q = qs.get('q') || '';
            lastQuery = state.q;
            state.estado = qs.get('estado') || '';
            state.orden = qs.get('orden') || 'updated';
            state.propiedad = qs.get('propiedad') || '';
            state.carpeta = qs.get('carpeta') || '';
            state.etiqueta = qs.get('etiqueta') || '';
            state.page = Number(qs.get('page') || '1') || 1;
            if (search) {
                search.value = state.q;
            }
            fetchLive({ skipHistory: true });
        });

        document.addEventListener('keydown', (e) => {
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName) || e.target.isContentEditable;
            if (e.key === '/' && !typing && search) {
                e.preventDefault();
                search.focus();
            }
        });
    }

    attach();
})();
/* P9/V6 — Modal de nuevo formulario: elegir arranque en blanco o plantilla.
 *
 * La elección es un ÚNICO grupo de radios `template` (value="" = en blanco),
 * como la galería de la portada de Google Forms: pulsar una tarjeta ya decide
 * el modo, así que no hay radios `mode` que sincronizar. El servidor tampoco
 * los lee: `FormController::store()` solo mira `template` (vacío = en blanco).
 *
 * Va fuera del bloque del grid porque el modal existe también en el estado
 * vacío (donde no hay #dashGrid).
 */
(function () {
    'use strict';

    const modal = document.getElementById('newFormModal');
    if (!modal) {
        return;
    }
    const cards = Array.prototype.slice.call(modal.querySelectorAll('.app-tpl-card'));
    const inputs = Array.prototype.slice.call(modal.querySelectorAll('input[name="template"]'));
    if (inputs.length === 0) {
        return;
    }

    // El título es opcional (vacío = nombre de la plantilla o «Formulario sin
    // título»), así que aquí solo queda realzar la tarjeta marcada: es el
    // respaldo del `:has(input:checked)` del CSS para navegadores viejos.
    function apply() {
        cards.forEach((card) => {
            const r = card.querySelector('input[name="template"]');
            card.classList.toggle('app-tpl-checked', !!(r && r.checked));
        });
    }

    inputs.forEach((r) => r.addEventListener('change', apply));
    apply();
})();

/* F4 — «Copiar enlace» de la allowlist (views/dashboard/forms/show.php).
 *
 * Va en su propio bloque, y no dentro del de arriba, por una razón concreta: el
 * bloque de la búsqueda hace `if (!grid) return;` porque en la ficha del
 * formulario no hay rejilla. Un handler de la lista de acceso añadido ahí dentro
 * sería código muerto en el dashboard y código vivo solo en la ficha, según la
 * ruta por la que se llegara. Aquí, al final y sin `return`, funciona en las dos.
 *
 * El enlace se pide al servidor y no se «compone» en el cliente porque el token
 * se emite en ese momento: es la única vez que existe en claro fuera del correo
 * (igual que en `FormAccess::issue()`). Volver a pedirlo revoca el anterior, y el
 * botón dice «copiar» y no «ver» por eso: cada clic da un enlace nuevo y válido.
 */
(function () {
    'use strict';

    /* Recopiar lo ya emitido. Va en el mismo bloque y no en el de `copyLink` de
     * arriba porque este NO prepende el origen: la URL del servidor ya es
     * absoluta y `copyLink('https://…')` produciría `http://host/https://…`. */
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-role="access-recopy"]');
        if (!btn) {
            return;
        }
        e.preventDefault();
        const field = btn.parentElement.querySelector('input');
        if (field && field.value) {
            copyText(field.value, 'Enlace copiado');
        }
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-role="access-link"]');
        if (!btn) {
            return;
        }
        e.preventDefault();

        const card = btn.closest('#access');
        if (!card || btn.disabled) {
            return;
        }
        const endpoint = card.dataset.linkEndpoint;
        const email = btn.dataset.email || '';
        if (!endpoint) {
            return;
        }

        btn.disabled = true;
        fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-Token': card.dataset.csrf || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: 'email=' + encodeURIComponent(email),
        })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok && data.ok, data: data };
                });
            })
            .then(function (res) {
                if (res.ok && res.data.url) {
                    // El enlace va al portapapeles Y se muestra en un campo: si el
                    // navegador no deja copiar (permisos, http sin contexto
                    // seguro) el enlace sigue a la vista para seleccionarlo a
                    // mano. Y como no se puede volver a pedir el MISMO token
                    // (emitir uno nuevo revoca el anterior), perderlo no sería un
                    // contratiempo sin importancia.
                    const out = document.getElementById('accessLinkOut');
                    if (out) {
                        out.classList.remove('d-none');
                        const field = out.querySelector('input');
                        if (field) {
                            field.value = res.data.url;
                            field.select();
                        }
                        const who = out.querySelector('[data-role="access-link-for"]');
                        if (who) {
                            who.textContent = email;
                        }
                    }
                    copyText(res.data.url, 'Enlace de acceso copiado');
                } else {
                    toast((res.data && res.data.error) || 'No se pudo generar el enlace', 'danger');
                }
            })
            .catch(function () {
                toast('No se pudo generar el enlace', 'danger');
            })
            .then(function () {
                btn.disabled = false;
            });
    });
})();

/* Ficha del formulario (`views/dashboard/forms/show.php`): los ajustes
 * operativos se editan aquí, no en el modal del builder, así que sus textos
 * de estado los pinta este archivo.
 *
 * Son ESTADO, no explicación: el texto depende del interruptor y quien acaba
 * de cambiarlo lo necesita ver sin tener que volver a pasar el ratón por
 * encima. Por eso NO son tooltips y por eso el constructor (`builder.js`) ya
 * no los escribe. */
(function () {
    'use strict';

    const accessSel = document.getElementById('access_mode');

    if (!accessSel) {
        return;
    }

    /* F4 — Los modos de acceso no se distinguen solos: 'email' y
     * 'allowlist' los dos piden un correo y mandan un enlace, y lo único que
     * los separa es si el correo tiene que estar en una lista. Sin esta frase
     * alguien elige 'email' pensando que es la lista y se queda con un
     * formulario abierto a cualquiera que escriba un correo.
     *
     * Fase 6 — `roster` se añade como SU frase, no como otra más del `else`: el
     * identificador (`cédula` / `indicador` / `correo`) solo significa algo aquí,
     * así que el cuarto modo necesita un cuarto modo de explicar. Y el `else` se
     * queda siendo el de la allowlist a propósito: es el que no tiene nombre
     * propio y el que más fácil es cambiar sin querer. */
    function updateAccessHint() {
        const hint = document.getElementById('stAccessHint');
        if (!hint || !accessSel) {
            return;
        }
        if (accessSel.value === 'public') {
            hint.textContent = 'Sin identificación: cualquiera con el enlace responde.';
        } else if (accessSel.value === 'email') {
            hint.textContent = 'Pide un correo y envía un enlace. No hay lista: cualquier correo válido entra.';
        } else if (accessSel.value === 'roster') {
            hint.textContent = 'Solo entran las personas del listado, con su código o con el identificador elegido. La lista se gestiona en la tarjeta de Acceso.';
        } else {
            hint.textContent = 'Solo los correos de la lista reciben un enlace. La lista vacía cierra el formulario a todo el mundo.';
        }
    }

    /* Fase 6 — El identificador solo tiene sentido con lista, así que se enseña y
     * se esconde con el modo.
     *
     * Lo pone el SERVIDOR el estado inicial (el `<select>` viene sin `hidden` en
     * `roster` y con él en los otros modos), y esto solo lo mantiene al día al
     * cambiar de modo antes de guardar. Sin JavaScript el camino también existe,
     * con **un guardado de más**: se elige `roster`, se guarda, y al reabrir la
     * ficha el selector ya está a la vista. Lo que depende del JS es que se
     * enseñe al vuelo, no que exista.
     *
     * **`hidden` y `disabled` van juntos, y no es un descuido**: un `<select>`
     * escondido sigue mandando su valor, así que sin `disabled` un formulario en
     * «Público» guardaría «cédula» —la primera opción— en cada guardado de
     * cualquier ajuste, y al volver al listado el identificador elegido en su día
     * habría desaparecido sin que nadie lo tocase. */
    function updateIdentifierBox() {
        const box = document.getElementById('accessIdentifierBox');
        const sel = document.getElementById('access_identifier');
        if (!box || !sel || !accessSel) {
            return;
        }
        const roster = accessSel.value === 'roster';
        if (roster) {
            box.removeAttribute('hidden');
            sel.removeAttribute('disabled');
        } else {
            box.setAttribute('hidden', '');
            sel.setAttribute('disabled', '');
        }
    }

    // Las dos van en el mismo `change` y no en dos `addEventListener`: el modo
    // manda sobre la frase y sobre si el identificador está a la vista, y
    // separarlas es la forma de que una se quede atrás.
    accessSel.addEventListener('change', function () {
        updateAccessHint();
        updateIdentifierBox();
    });
    updateAccessHint();
    updateIdentifierBox();
})();

/* El ALTA de un correo a la allowlist (`#accessAddForm`) ya no tiene un
 * handler propio: la hace el delegado de `app.js` como cualquier otra acción con
 * `data-vf-async="slots"`, y la lista vuelve por `html.accessList`.
 *
 * Aquí hubo uno, y era la razón de que «añadir correo» recargara la página. Leía
 * `card.dataset.addEndpoint` —un atributo que la vista no tiene: la tarjeta
 * declara `data-link-endpoint`, el del botón de copiar el enlace—, así que
 * `endpoint` salía `undefined`, la línea de guarda `if (!endpoint) return;` lo
 * apagaba sin quitar el evento, y el navegador sacaba su POST nativo. La lista
 * se repintaba porque la página entera venía de vuelta: por eso quitar un
 * correo (que sí pasó por fetch) no recargaba y añadirlo sí, y por eso el
 * síntoma parecía del servidor cuando el atributo lo había perdido la vista.
 *
 * El aviso de error y el campo también los pone ahora el delegado
 * (`data-vf-error` y `data-vf-clear`): el `role="alert"` es el mismo. */
/* Interruptor del registro público (`/admin`).
 *
 * Es de la instalación, no de la cuenta de nadie, así que va con su propio
 * permiso y su propio endpoint. El interruptor NO se reposiciona al terminar:
 * si el guardado fallara, moverlo sería mentir sobre el estado real (que es
 * justo lo que haría creerse al que cerrara el registro y lo dejara abierto).
 * El servidor devuelve el `enabled` que ha quedado guardado y se pinta ese. */
(function () {
    'use strict';

    const card = document.getElementById('instance');
    if (!card) {
        return;
    }

    const toggle = document.getElementById('registrationToggle');
    const state = card.querySelector('[data-role="registration-state"]');
    const hint = document.getElementById('registrationHint');
    if (!toggle || typeof window.fetch !== 'function') {
        return;
    }

    toggle.addEventListener('change', function () {
        const body = new URLSearchParams();
        body.set('_token', card.dataset.csrf || '');
        body.set('enabled', toggle.checked ? '1' : '0');

        toggle.disabled = true;
        if (hint) {
            hint.textContent = 'Guardando…';
            hint.className = 'form-text mb-0 text-muted';
        }

        fetch(card.dataset.registrationEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString(),
        })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok && data.ok, data: data };
                });
            })
            .then(function (res) {
                const enabled = !!(res.data && res.data.enabled);
                // Siempre: también en error, porque `enabled` es lo que hay en la
                // BD ahora mismo y la casilla tiene que decir la verdad.
                toggle.checked = enabled;
                if (state) {
                    state.textContent = enabled ? 'Registro público abierto' : 'Registro público cerrado';
                }
                if (hint) {
                    const ok = res.ok;
                    hint.textContent = ok
                        ? (res.data.message || '')
                        : ((res.data && res.data.error) || 'No se pudo guardar el ajuste.');
                    hint.className = 'form-text mb-0 ' + (ok ? 'text-success' : 'text-danger fw-semibold');
                }
            })
            .catch(function () {
                if (hint) {
                    hint.textContent = 'No se pudo contactar con el servidor: el ajuste sigue como estaba.';
                    hint.className = 'form-text mb-0 text-danger fw-semibold';
                }
            })
            .then(function () {
                toggle.disabled = false;
            });
    });
})();

/* Sincronía del selector de color con su campo de texto (`/admin/settings`, AG2).
 *
 * Van juntos porque uno es la forma cómoda (picker) y el otro la precisa (hex):
 * sin esto, elegir un color en el picker no se guardaría (el POST manda el
 * texto) y escribir un hex no movería el picker. El gancho es `data-vf-color-for`
 * y no un `oninput` en línea, que la CSP prohíbe. */
(function () {
    'use strict';

    document.querySelectorAll('[data-vf-color-for]').forEach(function (picker) {
        const target = document.getElementById(picker.dataset.vfColorFor);
        if (!target) {
            return;
        }
        picker.addEventListener('input', function () {
            target.value = picker.value;
        });
        target.addEventListener('input', function () {
            if (/^#[0-9a-fA-F]{6}$/.test(target.value)) {
                picker.value = target.value;
            }
        });
    });
})();

/* ---- Grupos colapsables (views/dashboard/forms/show.php y views/admin/groups.php)
 * En la ficha del formulario son seis grupos porque, con los seis abiertos,
 * «Ajustes del formulario» ocupaba más de tres pantallas y el ajuste que se busca
 * casi nunca está en el primero; en «Grupos» cada tarjeta es un grupo y abre en su
 * estado por defecto.
 *
 * El plegado es de Bootstrap (`data-bs-toggle="collapse"`), así que esto solo
 * recuerda en qué estado quedó cada uno: el estado va en `localStorage` POR
 * PANTALLA (`vf:grp:<clave>`) y no en el del navegador, porque el mismo usuario
 * pasa por varias fichas y cerrarlos todos en cada una era más ruido que el que
 * arreglaba. Cada contenedor trae su clave: la ficha la sigue nombrando
 * `data-vf-form-id` (su clave es el id del formulario y no cambia), y la lista de
 * grupos de `/admin/groups` usa `data-vf-group-key="admin-grupos"`.
 * `data-vf-group-default="closed"` es lo que
 * distingue «cerrado de entrada» de «abierto de entrada», sin tener que mantener
 * dos comportamientos distintos según la pantalla.
 *
 * `bootstrap.bundle` viene en el layout y este script va con `defer`, así que el
 * global existe cuando esto corre; aun así se resuelve en `window.bootstrap` como en
 * builder.js, para que el archivo siga siendo inocuo si se carga antes.
 */
(function () {
    'use strict';

    const contenedores = Array.prototype.slice.call(
        document.querySelectorAll('[data-vf-group-key], [data-vf-form-id]')
    );
    if (contenedores.length === 0) { return; }

    /* Un error de guardado sale en el aviso de arriba, no dentro del grupo que lo
     * provocó: si el grupo estaba plegado, el aviso no señala dónde está el problema
     * y quien guarda tiene que abrir los seis a ciegas. Con error, se ignoran los
     * estados guardados y se abren todos. En «Usuarios» el aviso de un alta
     * rechazada hace lo mismo que aquí: abrir el formulario para poder corregirlo. */
    const hayError = !!document.querySelector('.alert-danger.app-alert');

    contenedores.forEach(function (cont) {
        const clave = cont.dataset.vfGroupKey || cont.dataset.vfFormId;
        if (!clave) { return; }

        const KEY = 'vf:grp:' + clave;
        const toggles = Array.prototype.slice.call(cont.querySelectorAll('.app-group-toggle'));
        if (toggles.length === 0) { return; }

        const abiertoPorDefecto = cont.dataset.vfGroupDefault !== 'closed';

        let estado = {};
        if (!hayError) {
            try {
                const crudo = window.localStorage.getItem(KEY);
                const parsed = crudo ? JSON.parse(crudo) : null;
                if (parsed && typeof parsed === 'object') { estado = parsed; }
            } catch (e) {
                estado = {}; // Almacenamiento lleno o bloqueado: los grupos funcionan igual.
            }
        }

        function guardar() {
            try {
                window.localStorage.setItem(KEY, JSON.stringify(estado));
            } catch (e) { /* sin persistencia no se rompe nada más */ }
        }

        const guardado = function (slug) {
            return Object.prototype.hasOwnProperty.call(estado, slug);
        };

        /* Los `hide()` de arranque también disparan `hidden.bs.collapse`, y esa
         * escritura no es de la persona: guardaría el valor por defecto como si
         * fuera una elección suya y, si mañana cambiara el default, seguiría viendo
         * el viejo. Solo se escribe lo que alguien toca de verdad. */
        const decididos = {};

        if (window.bootstrap && bootstrap.Collapse) {
            toggles.forEach(function (btn) {
                const panel = document.getElementById(btn.getAttribute('aria-controls'));
                if (!panel) { return; }
                const slug = panel.id.replace(/^grp-/, '');
                const visible = panel.classList.contains('show');
                const abierto = guardado(slug) ? estado[slug] !== false : abiertoPorDefecto;
                const col = bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false });
                if (abierto && !visible) { decididos[slug] = true; col.show(); }
                if (!abierto && visible) { decididos[slug] = false; col.hide(); }
            });
        }

        toggles.forEach(function (btn) {
            const panel = document.getElementById(btn.getAttribute('aria-controls'));
            if (!panel) { return; }
            const slug = panel.id.replace(/^grp-/, '');
            const persistir = function (abierto) {
                if (Object.prototype.hasOwnProperty.call(decididos, slug)) {
                    if (decididos[slug] === abierto) { delete decididos[slug]; return; }
                }
                estado[slug] = abierto;
                guardar();
            };
            panel.addEventListener('shown.bs.collapse', function () { persistir(true); });
            panel.addEventListener('hidden.bs.collapse', function () { persistir(false); });
        });
    });
})();

/* ---------------------------------------------------------------------------
 * Modales del panel: MOVER, no duplicar.
 *
 * Las altas y las acciones de fila del panel viven en un diálogo, pero su
 * marcado se sirve EN LÍNEA en la vista (que es lo que se ve sin JS) y este
 * bloque lo traslada al modal. La alternativa —duplicar el formulario, una
 * copia en línea y otra dentro del modal— son dos sitios que mantener y un
 * `<noscript>` que solo tapa la copia duplicada, no la ausencia de una.
 *
 *  - `data-vf-modal-move="#modal"` en un contenedor + `data-vf-modal-form` en
 *    un hijo: el hijo se mueve al `[data-vf-modal-body]` y el contenedor se
 *    oculta (el botón de la cabecera abre el diálogo).
 *  - `[data-vf-user]` abre el `#userActionsModal` con el panel de ESA fila
 *    (`#rowactions-<uid>`) movido dentro y devuelto a su fila al cerrar, porque
 *    los formularios, los `id` de los huecos y los avisos son de esa fila.
 *    No hay un modal por usuario: sería clonar el panel una vez por fila.
 *  - `[data-vf-participant]` hace lo mismo en la pantalla de participantes
 *    (`/forms/{id}/access`): abre `#rosterEditModal` con el panel de esa fila
 *    (`#rowactions-<pid>`). Mismo patrón, otro listado.
 * ------------------------------------------------------------------------- */
(function () {
    'use strict';

    function moverFormulariosInline() {
        const montajes = Array.prototype.slice.call(document.querySelectorAll('[data-vf-modal-move]'));
        montajes.forEach(function (montaje) {
            const destino = document.querySelector(montaje.getAttribute('data-vf-modal-move'));
            if (!destino) { return; }
            const cuerpo = destino.querySelector('[data-vf-modal-body]');
            let formulario = montaje.querySelector('[data-vf-modal-form]');
            if (!formulario && montaje.hasAttribute('data-vf-modal-form')) {
                formulario = montaje;
            }
            if (!cuerpo || !formulario) { return; }
            /* Si el propio montaje es el formulario no se puede ocultar después
             * de moverlo: el `hidden` viajaría con él y el diálogo saldría vacío.
             * El caso normal es un contenedor con el formulario dentro; ahí sí se
             * oculta el hueco que queda en la vista. */
            if (formulario === montaje) {
                if (formulario.parentNode !== cuerpo) { cuerpo.appendChild(formulario); }
                return;
            }
            if (formulario.parentNode === cuerpo) {
                montaje.hidden = true;
                return;
            }
            /* Tras un repintado, el diálogo ya tiene el formulario anterior y el
             * nuevo viene en el contenedor oculto: se retira el viejo antes de
             * mover el nuevo, o quedarían dos formularios y el visible sería el
             * que no tiene los campos del catálogo recién importado. */
            Array.prototype.slice.call(cuerpo.querySelectorAll('[data-vf-modal-form]'))
                .forEach(function (previo) {
                    if (previo !== formulario) { previo.remove(); }
                });
            cuerpo.appendChild(formulario);
            montaje.hidden = true;
        });
    }

    function initAccionesDeFila(modalId, atributo, prefijoCaja) {
        const modalEl = document.getElementById(modalId);
        if (!modalEl || !window.bootstrap) { return; }
        /* Idempotente: `iniciar()` puede reejecutarse tras un repintado, y sin esta
         * guarda cada llamada acumularía un `click` más en el documento. */
        if (modalEl.getAttribute('data-vf-actions-ready') === '1') { return; }
        const cuerpo = modalEl.querySelector('[data-vf-modal-body]');
        if (!cuerpo) { return; }
        const titulo = modalEl.querySelector('[data-vf-modal-title]');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        let origen = null;

        /* Delegación sobre el documento y no un `click` por botón: la lista del
         * roster se repinta entera (borrar a alguien, buscar sin recargar), así
         * que los `⋯` nuevos no tendrían listener y no abrirían nada. Con
         * `closest`, cualquier botón presente o futuro del documento resuelve. */
        document.addEventListener('click', function (e) {
            const boton = e.target.closest('[' + atributo + ']');
            if (!boton) { return; }
            const id = boton.getAttribute(atributo);
            const caja = document.getElementById(prefijoCaja + id);
            const panel = caja ? caja.firstElementChild : null;
            if (!panel) { return; }
            /* El panel es hijo de la caja oculta (el `<span hidden>`): se mueve
             * él, no la caja, o viajaría el `hidden` con nosotros. Al cerrar se
             * devuelve a su caja, que es de donde salió. */
            origen = { panel: panel, caja: caja };
            if (titulo) { titulo.textContent = boton.getAttribute(atributo + '-name') || ''; }
            cuerpo.appendChild(panel);
            modal.show();
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            if (!origen) { return; }
            /* La lista puede haberse repintado con el modal abierto (guardar por
             * fetch repone `rosterList` y recrea el `<span>`): si la caja original
             * ya no está en el documento, el panel se queda en el modal en vez de
             * devolverse a un nodo muerto. */
            if (origen.panel.parentNode === cuerpo) { cuerpo.removeChild(origen.panel); }
            if (origen.caja && origen.caja.parentNode) { origen.caja.appendChild(origen.panel); }
            origen = null;
        });

        modalEl.setAttribute('data-vf-actions-ready', '1');
    }

    /* La búsqueda del roster sin recargar. El formulario es un GET a la MISMA
     * pantalla (`/forms/{id}/access?q=…`) y sin JavaScript se va por su camino
     * nativo, que ya funciona. Aquí se le añade el atajo: `fetch` con
     * `X-Requested-With` para que `FormController::access()` responda JSON con el
     * hueco `rosterList` repintado, y `pushState` para que la URL siga siendo la
     * de la búsqueda (compartible, «atrás» funciona, recargar no la pierde).
     *
     * El modo de fallo que importa: si algo sale mal se cae al `submit()` nativo,
     * nunca a una pantalla a medias. `vfPost`/`vfApplySlots` no sirven aquí porque
     * son de POST; este es un GET y no lleva CSRF ni cuerpo. */
    (function initBuscarRoster() {
        const form = document.querySelector('[data-vf-roster-search]');
        if (!form) { return; }

        /* El envío NATIVO (el que hay sin JS, y el rescate si el `fetch` falla)
         * tiene que aterrizar en el panel y no en lo alto de la pantalla: el
         * `action` lleva el ancla. El `fetch` usa la acción SIN el fragmento
         * (la URL de la petición no es la del navegador), pero el `submit()`
         * nativo sí lo ve. Se lee antes de tocarlo para quedarnos con el destino
         * limpio. Ojo: `form.action` devuelve el absoluto, se lee el atributo. */
        const destino = (form.getAttribute('action') || '').split('#')[0];
        if ((form.getAttribute('action') || '').indexOf('#') === -1) {
            form.setAttribute('action', destino + '#participantes');
        }

        form.addEventListener('submit', function (e) {
            if (typeof window.fetch !== 'function' || !window.history) { return; }

            e.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            const url = destino + '?' + params.toString();
            const lista = document.getElementById('rosterList');

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (res) {
                    if (!res.ok) { throw new Error('HTTP ' + res.status); }
                    return res.json();
                })
                .then(function (data) {
                    if (!data || data.ok !== true || !data.html || !lista) {
                        form.submit();
                        return;
                    }
                    /* `html` es un mapa de id → markup, igual que en el POST sin
                     * recarga: hoy solo trae `rosterList`, pero se recorre entero
                     * para que añadir un hueco al buscador no obligue a tocar esto. */
                    Object.keys(data.html).forEach(function (id) {
                        const slot = document.getElementById(id);
                        if (!slot) { return; }
                        const caja = document.createElement('div');
                        caja.innerHTML = data.html[id];
                        const raiz = caja.firstElementChild;
                        if (raiz && raiz.id === id && caja.children.length === 1 && typeof slot.replaceWith === 'function') {
                            slot.replaceWith(raiz);
                            return;
                        }
                        slot.innerHTML = data.html[id];
                    });
                    window.history.pushState(null, '', url + '#participantes');
                })
                .catch(function () {
                    /* Red caída, JSON inválido o un 500: se termina por donde
                     * empezó todo, el GET nativo. `form.submit()` no dispara
                     * `submit`, así que no vuelve a entrar aquí. */
                    form.submit();
                });
        });

        /* La URL del `pushState` y el `<input value>` del buscador tienen que
         * decir lo mismo: al ir «atrás», el navegador restaura el `value` que
         * había en ese momento, pero el buscador no se reenvía solo. Se copia el
         * `q` de la URL al campo para que el formulario y la pantalla no mientan. */
        window.addEventListener('popstate', function () {
            const q = new URLSearchParams(window.location.search).get('q') || '';
            const campo = form.querySelector('[name="q"]');
            if (campo && campo.value !== q) { campo.value = q; }
        });
    })();

    /* ---------- Guardar como plantilla y eliminar plantilla propia ---------- */
    document.addEventListener('click', (e) => {
        const saveBtn = e.target.closest('[data-vf-save-template]');
        if (saveBtn) {
            const form = document.getElementById('saveTemplateForm');
            const nameInput = document.getElementById('saveTplName');
            const descInput = document.getElementById('saveTplDesc');
            const personalRadio = document.getElementById('saveTplScopePersonal');
            const formId = saveBtn.getAttribute('data-form-id') || '';
            if (form && formId !== '') {
                form.setAttribute('action', '/forms/' + encodeURIComponent(formId) + '/save-template');
            }
            if (nameInput) {
                nameInput.value = saveBtn.getAttribute('data-form-title') || '';
            }
            if (descInput) {
                descInput.value = saveBtn.getAttribute('data-form-desc') || '';
            }
            if (personalRadio) {
                personalRadio.checked = true;
            }
            return;
        }

        const addTagBtn = e.target.closest('[data-vf-add-tag]');
        if (addTagBtn) {
            e.preventDefault();
            const tagName = (addTagBtn.getAttribute('data-vf-add-tag') || '').trim();
            const input = document.getElementById('formTagsInput');
            if (!input || tagName === '') {
                return;
            }
            const existing = input.value.split(',').map((s) => s.trim()).filter(Boolean);
            const exists = existing.some((t) => t.toLowerCase() === tagName.toLowerCase());
            if (!exists) {
                existing.push(tagName);
                input.value = existing.join(', ');
            }
            input.focus();
            return;
        }

        const delBtn = e.target.closest('[data-vf-delete-template]');
        if (delBtn) {
            e.preventDefault();
            e.stopPropagation();
            const delForm = document.getElementById('deleteTemplateForm');
            const action = delBtn.getAttribute('data-vf-delete-template') || '';
            const tplName = delBtn.getAttribute('data-vf-template-name') || 'esta plantilla';
            if (!delForm || action === '') {
                return;
            }
            delForm.setAttribute('action', action);
            delForm.setAttribute(
                'data-confirm',
                '¿Eliminar la plantilla «' + tplName + '»? Los formularios ya creados a partir de ella no se verán afectados.'
            );
            const triggerSubmit = () => {
                if (delForm.requestSubmit) {
                    delForm.requestSubmit();
                } else {
                    delForm.submit();
                }
            };
            const galleryModal = document.getElementById('newFormModal');
            if (galleryModal && window.bootstrap) {
                const inst = bootstrap.Modal.getInstance(galleryModal);
                if (inst) {
                    galleryModal.addEventListener('hidden.bs.modal', triggerSubmit, { once: true });
                    inst.hide();
                    return;
                }
            }
            triggerSubmit();
        }
    });

    function initOrgAndShareControls() {
        const searchForm = document.querySelector('[data-vf-dash-search]');
        document.querySelectorAll('[data-vf-dash-filter]').forEach((sel) => {
            sel.addEventListener('change', () => {
                if (!searchForm) return;
                const key = sel.getAttribute('data-vf-dash-filter');
                if (!key) return;
                let hidden = searchForm.querySelector('input[name="' + key + '"]');
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = key;
                    searchForm.appendChild(hidden);
                }
                hidden.value = sel.value;
                if (searchForm.requestSubmit) {
                    searchForm.requestSubmit();
                } else {
                    searchForm.submit();
                }
            });
        });

        const targetType = document.getElementById('shareTargetType');
        const userWrap = document.getElementById('shareUserSelectWrap');
        const groupWrap = document.getElementById('shareGroupSelectWrap');
        const userSel = document.getElementById('shareUserId');
        const groupSel = document.getElementById('shareGroupId');
        if (targetType && userWrap && groupWrap && userSel && groupSel) {
            const syncTarget = () => {
                const isGroup = targetType.value === 'group';
                userWrap.classList.toggle('d-none', isGroup);
                groupWrap.classList.toggle('d-none', !isGroup);
                userSel.disabled = isGroup;
                groupSel.disabled = !isGroup;
            };
            targetType.addEventListener('change', syncTarget);
            syncTarget();
        }
    }

    function iniciar() {
        const confirmModal = document.getElementById('vfConfirm');
        ['saveTemplateModal', 'manageFoldersModal', 'shareFormModal'].forEach((mid) => {
            const m = document.getElementById(mid);
            if (!m) return;
            if (confirmModal && confirmModal.parentElement === document.body) {
                document.body.insertBefore(m, confirmModal);
            } else if (m.parentElement !== document.body) {
                document.body.appendChild(m);
            }
        });
        initOrgAndShareControls();
        moverFormulariosInline();
        document.addEventListener('vf:slots', moverFormulariosInline);
        initAccionesDeFila('userActionsModal', 'data-vf-user', 'rowactions-');
        initAccionesDeFila('rosterEditModal', 'data-vf-participant', 'rowactions-');
    }

    /* Expuesta porque una repintada puede traer marcado nuevo que mover: la llama
     * el arranque y, después, el evento `vf:slots` que emite `vfApplySlots`. Es
     * idempotente por el `data-vf-modal-*`: un contenedor ya movido tiene
     * `hidden` y no vuelve a aparecer en `moverFormulariosInline`. */
    window.vfInitAdminModals = iniciar;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    } else {
        iniciar();
    }
})();

/* =====================================================================
 * Acciones en vivo (AJAX con mejora progresiva) en /dashboard y /forms/{id}
 * Usa `window.vfRequest` y `window.vfToast` (theme-gf.js).
 * Corre después de `app.js`, por lo que `data-confirm` ya fue confirmado
 * si `e.defaultPrevented` es falso.
 * ===================================================================== */
(function () {
    'use strict';

    function formatNumber(n) {
        try {
            return Number(n || 0).toLocaleString('en-US');
        } catch (e) {
            return String(n || 0);
        }
    }

    function updateDashboardStats(stats) {
        if (!stats || typeof stats !== 'object') {
            return;
        }
        ['total', 'published', 'draft', 'submissions'].forEach(function (key) {
            if (stats[key] === undefined) return;
            document.querySelectorAll('[data-vf-stat="' + key + '"]').forEach(function (el) {
                el.textContent = formatNumber(stats[key]);
            });
        });
        if (stats.trashed !== undefined) {
            var badge = document.getElementById('dashTrashBadge');
            if (badge) {
                var count = Number(stats.trashed || 0);
                badge.textContent = String(count);
                badge.classList.toggle('d-none', count <= 0);
            }
        }
    }

    function syncFolderDropdown(folders) {
        var sel = document.getElementById('dashFolder');
        if (!sel || !Array.isArray(folders)) return;
        var currentVal = sel.value;
        sel.innerHTML = '';
        var optAll = document.createElement('option');
        optAll.value = '';
        optAll.textContent = 'Todas las carpetas';
        sel.appendChild(optAll);

        var optNone = document.createElement('option');
        optNone.value = 'none';
        optNone.textContent = 'Sin carpeta';
        sel.appendChild(optNone);

        var foundCurrent = currentVal === '' || currentVal === 'none';
        folders.forEach(function (fld) {
            var opt = document.createElement('option');
            opt.value = String(fld.id);
            opt.textContent = String(fld.name || '') + ' (' + Number(fld.forms_count || 0) + ')';
            if (opt.value === currentVal) {
                foundCurrent = true;
            }
            sel.appendChild(opt);
        });
        sel.value = foundCurrent ? currentVal : '';
    }

    function bindGalleryTemplateRadios() {
        var modal = document.getElementById('newFormModal');
        if (!modal) return;
        var cards = Array.prototype.slice.call(modal.querySelectorAll('.app-tpl-card'));
        var inputs = Array.prototype.slice.call(modal.querySelectorAll('input[name="template"]'));
        var apply = function () {
            cards.forEach(function (card) {
                var r = card.querySelector('input[name="template"]');
                card.classList.toggle('app-tpl-checked', !!(r && r.checked));
            });
        };
        inputs.forEach(function (r) {
            if (r.getAttribute('data-vf-tpl-bound') === '1') return;
            r.setAttribute('data-vf-tpl-bound', '1');
            r.addEventListener('change', apply);
        });
        apply();
    }

    function showGridEmptyState(gridEl, isTrash) {
        if (!gridEl) return;
        var remaining = gridEl.querySelectorAll('[data-vf-form-card], [data-vf-trash-card]').length;
        if (remaining > 0) return;

        var wrap = document.createElement('div');
        wrap.id = 'dashNoResults';
        var card = document.createElement('div');
        card.className = 'card border-0 shadow-sm';
        var body = document.createElement('div');
        body.className = 'card-body text-center py-5';

        var iconWrap = document.createElement('div');
        iconWrap.className = 'app-empty-icon mb-3';
        var icon = document.createElement('i');
        icon.className = isTrash ? 'fa-solid fa-trash-can' : 'fa-solid fa-clipboard-list';
        iconWrap.appendChild(icon);

        var h4 = document.createElement('h4');
        h4.className = 'h6 fw-bold';
        h4.textContent = isTrash ? 'La papelera está vacía' : 'No hay formularios en esta vista';

        var p = document.createElement('p');
        p.className = 'text-muted small mb-3';
        p.textContent = isTrash
            ? 'Los formularios que elimines aparecerán aquí para que puedas restaurarlos o borrarlos de forma definitiva.'
            : 'Puedes crear un formulario nuevo o revisar los filtros y la Papelera.';

        var backLink = document.createElement('a');
        backLink.href = '/dashboard';
        backLink.setAttribute('data-vf-dash-reset', '');
        backLink.className = 'btn btn-sm btn-outline-secondary';
        backLink.textContent = isTrash ? 'Volver a mis formularios' : 'Ver todos los formularios';

        body.appendChild(iconWrap);
        body.appendChild(h4);
        body.appendChild(p);
        body.appendChild(backLink);
        card.appendChild(body);
        wrap.appendChild(card);

        gridEl.replaceWith(wrap);
    }

    function removeCardAnimated(cardEl, gridEl, isTrash) {
        if (!cardEl) return;
        cardEl.classList.add('gf-card-leaving');
        setTimeout(function () {
            if (cardEl.parentNode) {
                cardEl.parentNode.removeChild(cardEl);
            }
            showGridEmptyState(gridEl, isTrash);
        }, 220);
    }

    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) {
            return;
        }
        var form = e.target;
        if (!form || form.nodeName !== 'FORM' || typeof window.vfRequest !== 'function') {
            return;
        }

        var dashMode = form.getAttribute('data-vf-dash-live');
        var isShare = form.hasAttribute('data-vf-live-share');
        var isOrganize = form.hasAttribute('data-vf-live-organize');
        var isSaveTpl = form.hasAttribute('data-vf-live-save-template');
        var isDelTpl = form.hasAttribute('data-vf-live-delete-template');

        if (!dashMode && !isShare && !isOrganize && !isSaveTpl && !isDelTpl) {
            return;
        }

        e.preventDefault();
        var btn = e.submitter || form.querySelector('[type="submit"]');

        window.vfRequest(form.getAttribute('action') || window.location.pathname, {
            form: form,
            button: btn
        }).then(function (res) {
            var json = res.json || {};
            var data = json.data || {};
            if (!res.ok) {
                window.vfToast(json.message || json.error || 'No se pudo completar la acción.', 'danger');
                return;
            }

            // 1. Dashboard: mover a papelera (compatible con menú portaleado en body)
            if (dashMode === 'trash') {
                if (typeof window.vfCloseOpenDropdowns === 'function') {
                    window.vfCloseOpenDropdowns();
                }
                var formIdAttr = form.getAttribute('data-vf-form-id') || '';
                var card = form.closest('[data-vf-form-card]')
                    || (formIdAttr ? document.querySelector('[data-vf-form-card="' + formIdAttr + '"]') : null);
                var grid = document.querySelector('[data-vf-forms-grid="active"]');
                removeCardAnimated(card, grid, false);
                updateDashboardStats(data.stats);
                window.vfToast(json.message || 'Formulario movido a la papelera.', 'success');
                return;
            }

            // 2. Dashboard Papelera: restaurar / eliminar definitivo
            if (dashMode === 'restore' || dashMode === 'purge') {
                var trashCard = form.closest('[data-vf-trash-card]');
                var trashGrid = document.querySelector('[data-vf-forms-grid="trash"]');
                removeCardAnimated(trashCard, trashGrid, true);
                updateDashboardStats(data.stats);
                if (Number(data.own_trash_count || 0) <= 0) {
                    var emptyBtnForm = document.getElementById('btnEmptyTrashForm');
                    if (emptyBtnForm) emptyBtnForm.remove();
                }
                window.vfToast(json.message || 'Acción completada.', 'success');
                return;
            }

            // 3. Dashboard Papelera: vaciar papelera
            if (dashMode === 'empty-trash') {
                var tGrid = document.querySelector('[data-vf-forms-grid="trash"]');
                if (tGrid && Array.isArray(data.purged_ids)) {
                    data.purged_ids.forEach(function (fid) {
                        var el = tGrid.querySelector('[data-vf-trash-card="' + String(fid) + '"]');
                        if (el && el.parentNode) el.parentNode.removeChild(el);
                    });
                    showGridEmptyState(tGrid, true);
                }
                var emptyForm = document.getElementById('btnEmptyTrashForm');
                if (emptyForm) emptyForm.remove();
                updateDashboardStats(data.stats);
                window.vfToast(json.message || 'Papelera vaciada.', 'success');
                return;
            }

            // 4. Dashboard: duplicar formulario
            if (dashMode === 'duplicate') {
                if (typeof window.vfCloseOpenDropdowns === 'function') {
                    window.vfCloseOpenDropdowns();
                }
                updateDashboardStats(data.stats);
                var activeGrid = document.querySelector('[data-vf-forms-grid="active"]');
                if (activeGrid && data.card_html) {
                    var tmp = document.createElement('div');
                    tmp.innerHTML = data.card_html;
                    var newCard = tmp.firstElementChild;
                    if (newCard) {
                        newCard.classList.add('gf-card-entering');
                        activeGrid.insertBefore(newCard, activeGrid.firstChild);
                    }
                }
                window.vfToast(json.message || 'Formulario duplicado.', 'success', {
                    actionLabel: data.url ? 'Abrir formulario' : '',
                    actionHref: data.url || ''
                });
                return;
            }

            // 5. Dashboard: CRUD de carpetas en modal
            if (dashMode === 'folder') {
                var listHost = document.getElementById('vfFoldersModalList');
                if (listHost && typeof data.modal_list_html === 'string') {
                    listHost.innerHTML = data.modal_list_html;
                }
                if (Array.isArray(data.folders)) {
                    syncFolderDropdown(data.folders);
                }
                if (form.classList.contains('gf-folder-create-form')) {
                    form.reset();
                }
                window.vfToast(json.message || 'Carpetas actualizadas.', 'success');
                return;
            }

            // 6. Guardar como plantilla propia
            if (isSaveTpl) {
                var saveModalEl = document.getElementById('saveTemplateModal');
                if (saveModalEl && window.bootstrap) {
                    var saveInst = bootstrap.Modal.getInstance(saveModalEl);
                    if (saveInst) saveInst.hide();
                }
                var minePane = document.getElementById('tplTabMine');
                if (minePane && typeof data.templates_html === 'string') {
                    minePane.innerHTML = data.templates_html;
                    bindGalleryTemplateRadios();
                }
                var mineCount = document.getElementById('tplMineCountBadge');
                if (mineCount && data.count !== undefined) {
                    mineCount.textContent = String(data.count);
                }
                window.vfToast(json.message || 'Plantilla guardada.', 'success');
                return;
            }

            // 7. Eliminar plantilla propia
            if (isDelTpl) {
                var pane = document.getElementById('tplTabMine');
                if (pane && typeof data.templates_html === 'string') {
                    pane.innerHTML = data.templates_html;
                    bindGalleryTemplateRadios();
                }
                var countBadge = document.getElementById('tplMineCountBadge');
                if (countBadge && data.count !== undefined) {
                    countBadge.textContent = String(data.count);
                }
                window.vfToast(json.message || 'Plantilla eliminada.', 'success');
                return;
            }

            // 8. Ficha /forms/{id}: Organización (carpeta + etiquetas)
            if (isOrganize) {
                var tagsInput = document.getElementById('formTagsInput');
                if (tagsInput && Array.isArray(data.tags)) {
                    tagsInput.value = data.tags.join(', ');
                }
                window.vfToast(json.message || 'Organización actualizada.', 'success');
                return;
            }

            // 9. Ficha /forms/{id}: Modal Compartir (añadir, cambiar nivel, revocar)
            if (isShare) {
                var shareHost = document.getElementById('vfShareListSlot');
                if (shareHost && typeof data.list_html === 'string') {
                    shareHost.innerHTML = data.list_html;
                }
                var shareBadge = document.getElementById('vfShareCountBadge');
                if (shareBadge && data.count !== undefined) {
                    var cnt = Number(data.count || 0);
                    shareBadge.textContent = String(cnt);
                    shareBadge.classList.toggle('d-none', cnt <= 0);
                }
                if (form.classList.contains('gf-share-add-box')) {
                    var uSel = document.getElementById('shareUserId');
                    var gSel = document.getElementById('shareGroupId');
                    if (uSel) uSel.value = '';
                    if (gSel) gSel.value = '';
                }
                window.vfToast(json.message || 'Accesos actualizados.', 'success');
            }
        }).catch(function () {
            window.vfToast('Error de conexión. Intenta de nuevo.', 'danger');
        });
    });
})();
