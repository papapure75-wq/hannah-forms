(function () {
    'use strict';

    // 1. Barra lateral flotante rápida del constructor (delegación limpia a los
    //    controles existentes de builder.js sin duplicar lógica ni estado).
    document.querySelectorAll('[data-gf-rail]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var action = btn.getAttribute('data-gf-rail');
            var target = null;

            if (action === 'add-question') {
                target = document.getElementById('btnAddQuestion');
            } else if (action === 'add-section') {
                target = document.querySelector('#addFieldModal .app-type-tile[data-type="section"]');
            } else if (action === 'add-page') {
                target = document.querySelector('#addFieldModal .app-type-tile[data-type="page"]');
            } else if (action === 'preview') {
                target = document.getElementById('btnLivePreview');
            } else if (action === 'settings') {
                target = document.getElementById('btnFormSettings');
            } else if (action === 'save') {
                target = document.getElementById('btnSaveStructure');
            }

            if (target && !target.disabled) {
                target.click();
            }
        });
    });

    // 2. Resaltado interactivo de la tarjeta activa en el lienzo del builder
    //    (franja lateral azul estilo Formularios de Google).
    var canvas = document.getElementById('canvasFields');
    if (canvas) {
        canvas.addEventListener('click', function (ev) {
            var card = ev.target && ev.target.closest ? ev.target.closest('.app-field-card') : null;
            if (!card) {
                return;
            }
            canvas.querySelectorAll('.app-field-card.gf-card-active').forEach(function (el) {
                if (el !== card) {
                    el.classList.remove('gf-card-active');
                }
            });
            card.classList.add('gf-card-active');
        });
    }

    // 3. Botón «Mostrar / ocultar contraseña» en login y creación de cuenta
    document.querySelectorAll('[data-vf-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var selector = btn.getAttribute('data-vf-toggle-password');
            var input = selector ? document.querySelector(selector) : null;
            if (!input) {
                return;
            }
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
            var label = showing ? 'Mostrar contraseña' : 'Ocultar contraseña';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
            var icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', showing);
                icon.classList.toggle('fa-eye-slash', !showing);
            }
        });
    });

    // 4. Buscador y filtros por categoría en la matriz de Permisos por rol
    var rbacSearch = document.querySelector('[data-gf-rbac-search]');
    var rbacFilterBtns = document.querySelectorAll('[data-gf-rbac-filter]');
    var rbacGroups = document.querySelectorAll('[data-gf-rbac-group]');

    if (rbacGroups.length > 0 && (rbacSearch || rbacFilterBtns.length > 0)) {
        var activeSection = 'all';

        var applyRbacFilter = function () {
            var q = rbacSearch ? rbacSearch.value.trim().toLowerCase() : '';

            rbacGroups.forEach(function (tbody) {
                var groupName = tbody.getAttribute('data-gf-rbac-group') || '';
                var sectionMatch = activeSection === 'all' || activeSection === groupName;
                var rows = tbody.querySelectorAll('[data-gf-rbac-row]');
                var visibleCount = 0;

                rows.forEach(function (row) {
                    var text = row.getAttribute('data-gf-rbac-row') || '';
                    var show = sectionMatch && (q === '' || text.indexOf(q) !== -1);
                    row.hidden = !show;
                    if (show) {
                        visibleCount++;
                    }
                });

                tbody.hidden = visibleCount === 0;
            });
        };

        if (rbacSearch) {
            rbacSearch.addEventListener('input', applyRbacFilter);
        }

        rbacFilterBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activeSection = btn.getAttribute('data-gf-rbac-filter') || 'all';
                rbacFilterBtns.forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                applyRbacFilter();
            });
        });
    }

    // 5. Scroll infinito en Log de seguridad (/admin/security-log?format=json)
    var logScroll = document.querySelector('[data-gf-log-scroll]');
    var logFeed = document.querySelector('[data-gf-log-feed]');
    var logSentinel = document.querySelector('[data-gf-log-sentinel]');
    var logCounter = document.querySelector('[data-gf-log-counter]');

    if (logFeed && logSentinel) {
        var currentPage = parseInt(logFeed.getAttribute('data-page') || '1', 10);
        var totalPages = parseInt(logFeed.getAttribute('data-pages') || '1', 10);
        var totalItems = parseInt(logFeed.getAttribute('data-total') || '0', 10);
        var filterEvent = logFeed.getAttribute('data-event') || '';
        var filterQ = logFeed.getAttribute('data-q') || '';
        var loading = false;

        var buildLogRow = function (item) {
            var tr = document.createElement('tr');

            var tdDate = document.createElement('td');
            tdDate.className = 'px-3 gf-log-date';
            tdDate.textContent = item.created_at || '';

            var tdEv = document.createElement('td');
            var pill = document.createElement('span');
            var tone = ['success', 'danger', 'warning', 'info'].indexOf(item.tone) !== -1 ? item.tone : 'info';
            pill.className = 'gf-log-pill gf-log-' + tone;
            pill.textContent = item.event || '';
            tdEv.appendChild(pill);

            var tdDetail = document.createElement('td');
            tdDetail.className = 'gf-log-detail';
            tdDetail.textContent = item.detail || '';

            var tdIp = document.createElement('td');
            tdIp.className = 'gf-log-ip';
            var code = document.createElement('code');
            code.textContent = item.ip || '—';
            tdIp.appendChild(code);

            var tdUser = document.createElement('td');
            tdUser.className = 'px-3 text-end gf-log-user';
            tdUser.textContent = item.user_name || '—';

            tr.appendChild(tdDate);
            tr.appendChild(tdEv);
            tr.appendChild(tdDetail);
            tr.appendChild(tdIp);
            tr.appendChild(tdUser);
            return tr;
        };

        var renderSentinelEnd = function () {
            logSentinel.textContent = '';
            var span = document.createElement('span');
            span.className = 'small text-muted';
            span.textContent = 'Has llegado al final del registro (' + totalItems.toLocaleString() + (totalItems === 1 ? ' evento' : ' eventos') + ').';
            logSentinel.appendChild(span);
        };

        var loadNextLogs = function () {
            if (loading || currentPage >= totalPages) {
                return;
            }
            loading = true;
            var nextPage = currentPage + 1;
            var params = new URLSearchParams();
            params.set('page', String(nextPage));
            params.set('format', 'json');
            if (filterEvent !== '') {
                params.set('event', filterEvent);
            }
            if (filterQ !== '') {
                params.set('q', filterQ);
            }

            fetch('/admin/security-log?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then(function (data) {
                    if (!data || !Array.isArray(data.items)) {
                        return;
                    }
                    var frag = document.createDocumentFragment();
                    data.items.forEach(function (item) {
                        frag.appendChild(buildLogRow(item));
                    });
                    logFeed.appendChild(frag);
                    currentPage = data.page || nextPage;
                    totalPages = data.pages || totalPages;
                    totalItems = typeof data.total === 'number' ? data.total : totalItems;

                    if (logCounter) {
                        var shown = logFeed.querySelectorAll('tr').length;
                        logCounter.textContent = 'Mostrando ' + shown + ' de ' + totalItems.toLocaleString();
                    }

                    if (!data.has_more || currentPage >= totalPages) {
                        renderSentinelEnd();
                        if (logObserver) {
                            logObserver.disconnect();
                        }
                    }
                })
                .catch(function () {
                    // En caso de error de red, se reintenta al volver a hacer scroll.
                })
                .finally(function () {
                    loading = false;
                });
        };

        var logObserver = null;
        var hasScrolled = false;
        if (logScroll) {
            logScroll.addEventListener('scroll', function () {
                if (logScroll.scrollTop > 20) {
                    hasScrolled = true;
                }
            }, { passive: true });
        }
        if ('IntersectionObserver' in window && currentPage < totalPages) {
            logObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting && hasScrolled) {
                        loadNextLogs();
                    }
                });
            }, { root: logScroll || null, rootMargin: '60px 0px' });
            logObserver.observe(logSentinel);
        }
    }

    // 6. Buscador y filtros rápidos en Ajustes de la instancia (/admin/settings)
    var settingsSearch = document.querySelector('[data-gf-settings-search]');
    var settingsFilters = document.querySelectorAll('[data-gf-settings-filter]');
    var settingsGroups = document.querySelectorAll('[data-gf-settings-group]');

    if (settingsGroups.length > 0 && (settingsSearch || settingsFilters.length > 0)) {
        var activeSettingsCat = 'all';

        var applySettingsFilter = function () {
            var q = settingsSearch ? settingsSearch.value.trim().toLowerCase() : '';

            settingsGroups.forEach(function (sec) {
                var slug = sec.getAttribute('data-gf-settings-group') || '';
                var catMatch = activeSettingsCat === 'all' || activeSettingsCat === slug;
                var cards = sec.querySelectorAll('[data-gf-settings-card]');
                var visible = 0;

                cards.forEach(function (card) {
                    var text = card.getAttribute('data-gf-settings-card') || '';
                    var show = catMatch && (q === '' || text.indexOf(q) !== -1);
                    card.hidden = !show;
                    if (show) {
                        visible++;
                    }
                });

                sec.hidden = visible === 0;
            });
        };

        if (settingsSearch) {
            settingsSearch.addEventListener('input', applySettingsFilter);
        }

        settingsFilters.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activeSettingsCat = btn.getAttribute('data-gf-settings-filter') || 'all';
                settingsFilters.forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                applySettingsFilter();
            });
        });
    }

    // 7. Filtros rápidos por estado en Salud del sitio (/admin/health)
    var healthFilters = document.querySelectorAll('[data-gf-health-filter]');
    var healthGroups = document.querySelectorAll('[data-gf-health-group]');

    if (healthFilters.length > 0 && healthGroups.length > 0) {
        healthFilters.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-gf-health-filter') || 'all';
                healthFilters.forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });

                healthGroups.forEach(function (group) {
                    var items = group.querySelectorAll('[data-gf-health-item]');
                    var visible = 0;
                    items.forEach(function (item) {
                        var match = target === 'all' || item.getAttribute('data-gf-health-item') === target;
                        item.hidden = !match;
                        if (match) {
                            visible++;
                        }
                    });
                    group.hidden = visible === 0;
                });
            });
        });
    }

    // 8. Sincronización bidireccional selector de color <-> campo hex ([data-vf-color-for])
    document.querySelectorAll('[data-vf-color-for]').forEach(function (picker) {
        if (picker.getAttribute('data-vf-color-bound') === '1') {
            return;
        }
        var targetId = picker.getAttribute('data-vf-color-for');
        var textInput = targetId ? document.getElementById(targetId) : null;
        if (!textInput) {
            return;
        }
        picker.setAttribute('data-vf-color-bound', '1');

        var syncFromPicker = function () {
            textInput.value = picker.value;
        };
        picker.addEventListener('input', syncFromPicker);
        picker.addEventListener('change', syncFromPicker);

        textInput.addEventListener('input', function () {
            var val = textInput.value.trim();
            if (/^#[0-9a-fA-F]{6}$/.test(val)) {
                picker.value = val;
            } else if (/^#[0-9a-fA-F]{3}$/.test(val)) {
                picker.value = '#' + val[1] + val[1] + val[2] + val[2] + val[3] + val[3];
            }
        });
    });

    // 9. Infraestructura AJAX ligera: vfSyncCsrf, vfToast mejorado y vfRequest
    window.vfSyncCsrf = function (token) {
        if (!token || typeof token !== 'string') {
            return;
        }
        if (document.body) {
            document.body.setAttribute('data-csrf', token);
        }
        document.querySelectorAll('input[name="_token"]').forEach(function (inp) {
            inp.value = token;
        });
    };

    window.vfToast = function (msg, type, opts) {
        if (!msg) {
            return;
        }
        opts = opts || {};
        var tone = ['success', 'danger', 'warning', 'info'].indexOf(type) !== -1 ? type : 'success';
        var wrap = document.getElementById('gfToastWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'gfToastWrap';
            wrap.className = 'gf-toast-wrap';
            wrap.setAttribute('role', 'status');
            wrap.setAttribute('aria-live', 'polite');
            document.body.appendChild(wrap);
        }

        var toast = document.createElement('div');
        toast.className = 'gf-toast gf-toast-' + tone;

        var iconWrap = document.createElement('span');
        iconWrap.className = 'gf-toast-icon';
        var icon = document.createElement('i');
        var iconCls = tone === 'danger'
            ? 'fa-circle-xmark'
            : (tone === 'warning' ? 'fa-triangle-exclamation' : (tone === 'info' ? 'fa-circle-info' : 'fa-circle-check'));
        icon.className = 'fa-solid ' + iconCls;
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icon);

        var body = document.createElement('div');
        body.className = 'gf-toast-body';
        var textSpan = document.createElement('span');
        textSpan.className = 'gf-toast-msg';
        textSpan.textContent = String(msg);
        body.appendChild(textSpan);

        if (opts.actionLabel && opts.actionHref) {
            var link = document.createElement('a');
            link.className = 'gf-toast-link';
            link.href = String(opts.actionHref);
            link.textContent = String(opts.actionLabel);
            body.appendChild(link);
        }

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'gf-toast-close';
        closeBtn.setAttribute('aria-label', 'Cerrar aviso');
        var closeIcon = document.createElement('i');
        closeIcon.className = 'fa-solid fa-xmark';
        closeIcon.setAttribute('aria-hidden', 'true');
        closeBtn.appendChild(closeIcon);

        toast.appendChild(iconWrap);
        toast.appendChild(body);
        toast.appendChild(closeBtn);
        wrap.appendChild(toast);

        var removed = false;
        var dismiss = function () {
            if (removed) {
                return;
            }
            removed = true;
            toast.classList.remove('is-visible');
            toast.classList.add('is-leaving');
            setTimeout(function () {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 180);
        };

        closeBtn.addEventListener('click', dismiss);
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                toast.classList.add('is-visible');
            });
        });
        setTimeout(dismiss, opts.duration || (opts.actionHref ? 5200 : 3400));
    };

    window.vfRequest = function (url, options) {
        options = options || {};
        var btn = options.button || null;
        var method = (options.method || 'POST').toUpperCase();
        var headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        };
        var csrf = document.body ? (document.body.getAttribute('data-csrf') || '') : '';
        if (csrf) {
            headers['X-CSRF-Token'] = csrf;
        }
        var body = options.body || null;
        if (options.form && typeof FormData !== 'undefined') {
            body = new FormData(options.form);
        } else if (body && !(body instanceof FormData) && typeof body === 'object') {
            headers['Content-Type'] = 'application/json; charset=utf-8';
            body = JSON.stringify(body);
        }

        var prevDisabled = false;
        if (btn) {
            prevDisabled = btn.disabled;
            btn.disabled = true;
            btn.classList.add('gf-btn-busy');
        }

        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: headers,
            body: body
        }).then(function (res) {
            var ct = (res.headers && res.headers.get) ? (res.headers.get('content-type') || '') : '';
            if (ct.indexOf('application/json') === -1) {
                throw new Error('Respuesta inesperada del servidor.');
            }
            return res.json().then(function (json) {
                if (json && json.csrf_token) {
                    window.vfSyncCsrf(json.csrf_token);
                }
                return {
                    ok: res.ok && json && json.ok !== false,
                    status: res.status,
                    json: json || {}
                };
            });
        }).finally(function () {
            if (btn) {
                btn.disabled = prevDisabled;
                btn.classList.remove('gf-btn-busy');
            }
        });
    };

    // 10. Portal de menús contextuales ⋮ en tarjetas/tablas + salida fluida
    //     unificada para todos los .dropdown-menu de Bootstrap 5.
    //     Al abrir un menú dentro de una tarjeta/tabla, se mueve temporalmente
    //     a document.body con position:fixed calculado desde getBoundingClientRect()
    //     para escapar de cualquier transform/overflow/z-index de la tarjeta y
    //     nunca quedar oculto detrás de la cabecera fija.
    (function initDropdownPortalAndMotion() {
        var ddTimers = new WeakMap();
        var ddSnapshots = new WeakMap();
        var ddEndHandlers = new WeakMap();
        var triggerToMenu = new WeakMap();
        var portalStates = new WeakMap();
        var activePortal = null;

        var PORTAL_SELECTOR = '.app-form-card [data-bs-toggle="dropdown"], .table-responsive [data-bs-toggle="dropdown"], .app-card [data-bs-toggle="dropdown"]';

        var prefersReduced = function () {
            return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        };

        var resolveTrigger = function (ev) {
            var el = ev && ev.target;
            if (!el || !el.classList) {
                return null;
            }
            if (el.getAttribute && el.getAttribute('data-bs-toggle') === 'dropdown') {
                return el;
            }
            if (el.querySelector) {
                var inner = el.querySelector(':scope > [data-bs-toggle="dropdown"]');
                if (inner) {
                    return inner;
                }
            }
            var host = el.closest ? el.closest('.dropdown, .dropup, .dropend, .dropstart, .btn-group') : null;
            return host ? host.querySelector(':scope > [data-bs-toggle="dropdown"]') : null;
        };

        var resolveMenu = function (ev) {
            var trigger = resolveTrigger(ev);
            if (trigger && triggerToMenu.has(trigger)) {
                return triggerToMenu.get(trigger);
            }
            var el = ev && ev.target;
            if (!el || !el.classList) {
                return null;
            }
            if (el.classList.contains('dropdown-menu')) {
                return el;
            }
            if (el.nextElementSibling && el.nextElementSibling.classList.contains('dropdown-menu')) {
                return el.nextElementSibling;
            }
            var host = el.closest ? el.closest('.dropdown, .dropup, .dropend, .dropstart, .btn-group') : null;
            return host ? host.querySelector(':scope > .dropdown-menu') : null;
        };

        var resolveHostCard = function (el) {
            return el && el.closest ? el.closest('.app-form-card, .app-card, .card, tr') : null;
        };

        var isPortalTrigger = function (trigger) {
            return !!(trigger && trigger.matches && trigger.matches(PORTAL_SELECTOR));
        };

        // Forzar `display: 'static'` en triggers de tarjetas/tablas antes de que
        // Bootstrap cree su instancia, evitando cualquier conflicto con Popper.
        var ensureStaticDropdown = function (ev) {
            var trigger = ev.target && ev.target.closest ? ev.target.closest(PORTAL_SELECTOR) : null;
            if (!trigger || trigger.getAttribute('data-vf-portal-init') === '1') {
                return;
            }
            if (typeof window.bootstrap === 'undefined' || !window.bootstrap.Dropdown) {
                return;
            }
            trigger.setAttribute('data-bs-display', 'static');
            trigger.setAttribute('data-vf-portal-init', '1');
            window.bootstrap.Dropdown.getOrCreateInstance(trigger, { display: 'static' });
        };
        document.addEventListener('pointerdown', ensureStaticDropdown, true);
        document.addEventListener('keydown', ensureStaticDropdown, true);

        var getHeaderBottom = function () {
            var header = document.querySelector('.gf-app-topbar, .app-navbar.sticky-top');
            if (!header) {
                return 0;
            }
            var hRect = header.getBoundingClientRect();
            return hRect.bottom > 0 ? Math.ceil(hRect.bottom) : 0;
        };

        var positionPortalMenu = function (trigger, menu) {
            var rect = trigger.getBoundingClientRect();
            var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
            var vh = window.innerHeight || document.documentElement.clientHeight || 768;
            var pad = 12;
            var gap = 6;
            var headerBottom = getHeaderBottom();

            // Medir dimensiones reales sin flash visual antes de pintar .show
            var wasShown = menu.classList.contains('show');
            if (!wasShown) {
                menu.classList.add('vf-dd-measuring');
            }
            menu.style.maxHeight = '';
            menu.style.overflowY = '';
            var menuRect = menu.getBoundingClientRect();
            var menuW = Math.ceil(menuRect.width || menu.offsetWidth || 210);
            var menuH = Math.ceil(menuRect.height || menu.offsetHeight || 200);
            if (!wasShown) {
                menu.classList.remove('vf-dd-measuring');
            }

            // Horizontal: borde derecho alineado con el botón ⋮, con margen de 12px
            var left = rect.right - menuW;
            if (left + menuW > vw - pad) {
                left = vw - menuW - pad;
            }
            if (left < pad) {
                left = pad;
            }

            // Vertical: debajo por defecto; solo arriba si no cabe debajo Y
            // al subirlo queda completamente por debajo de la cabecera fija.
            var topBelow = rect.bottom + gap;
            var fitsBelow = (topBelow + menuH) <= (vh - pad);
            var topAbove = rect.top - menuH - gap;
            var minTop = headerBottom + 8;
            var fitsAbove = topAbove >= minTop;

            var top = topBelow;
            var placement = 'bottom-end';

            if (!fitsBelow && fitsAbove) {
                top = topAbove;
                placement = 'top-end';
            } else if (!fitsBelow && !fitsAbove) {
                var spaceBelow = vh - pad - topBelow;
                var spaceAbove = rect.top - gap - minTop;
                if (spaceAbove > spaceBelow && spaceAbove >= 120) {
                    var availAbove = Math.max(120, Math.floor(spaceAbove));
                    menu.style.maxHeight = availAbove + 'px';
                    menu.style.overflowY = 'auto';
                    top = Math.max(minTop, rect.top - gap - Math.min(menuH, availAbove));
                    placement = 'top-end';
                } else {
                    var availBelow = Math.max(120, Math.floor(vh - pad - Math.max(minTop, topBelow)));
                    top = Math.max(minTop, topBelow);
                    menu.style.maxHeight = availBelow + 'px';
                    menu.style.overflowY = 'auto';
                    placement = 'bottom-end';
                }
            }

            menu.style.left = Math.round(left) + 'px';
            menu.style.top = Math.round(top) + 'px';
            menu.setAttribute('data-popper-placement', placement);
        };

        var restorePortalMenu = function (menu) {
            var state = portalStates.get(menu);
            if (!state) {
                return;
            }
            menu.classList.remove('vf-dd-portal', 'vf-dd-measuring');
            menu.style.left = '';
            menu.style.top = '';
            menu.style.maxHeight = '';
            menu.style.overflowY = '';
            menu.removeAttribute('data-popper-placement');

            if (state.hostCard) {
                state.hostCard.classList.remove('is-menu-open');
            }
            if (state.parent && state.parent.isConnected) {
                if (state.nextSibling && state.nextSibling.parentNode === state.parent) {
                    state.parent.insertBefore(menu, state.nextSibling);
                } else {
                    state.parent.appendChild(menu);
                }
            } else if (menu.parentNode === document.body) {
                document.body.removeChild(menu);
            }
            portalStates.delete(menu);
            if (activePortal && activePortal.menu === menu) {
                activePortal = null;
            }
        };

        var closeActivePortal = function (immediate) {
            if (!activePortal) {
                return;
            }
            var current = activePortal;
            activePortal = null;
            if (typeof window.bootstrap !== 'undefined' && window.bootstrap.Dropdown && current.trigger) {
                var inst = window.bootstrap.Dropdown.getInstance(current.trigger);
                if (inst && current.menu && current.menu.classList.contains('show')) {
                    inst.hide();
                }
            }
            if (immediate && current.menu) {
                cleanupClosing(current.menu, true);
            }
        };

        // Exponer cierre seguro para recargas AJAX de la cuadrícula
        window.vfCloseOpenDropdowns = function () {
            closeActivePortal(true);
        };

        var onViewportChange = function (ev) {
            if (!activePortal) {
                return;
            }
            // Ignorar el scroll interno del propio menú si tuviera max-height
            if (ev && ev.type === 'scroll' && ev.target && activePortal.menu && activePortal.menu.contains(ev.target)) {
                return;
            }
            closeActivePortal(false);
        };
        window.addEventListener('scroll', onViewportChange, { passive: true, capture: true });
        window.addEventListener('resize', onViewportChange, { passive: true });

        var cleanupClosing = function (menu, clearSnapshotStyle) {
            var timer = ddTimers.get(menu);
            if (timer) {
                clearTimeout(timer);
                ddTimers.delete(menu);
            }
            var handler = ddEndHandlers.get(menu);
            if (handler) {
                menu.removeEventListener('transitionend', handler);
                ddEndHandlers.delete(menu);
            }
            menu.classList.remove('vf-dd-closing');
            if (!menu.classList.contains('show')) {
                if (portalStates.has(menu)) {
                    restorePortalMenu(menu);
                } else {
                    var hostCard = resolveHostCard(menu);
                    if (hostCard) {
                        hostCard.classList.remove('is-menu-open');
                    }
                }
            }
            if (clearSnapshotStyle && !menu.classList.contains('show') && !portalStates.has(menu)) {
                var snap = ddSnapshots.get(menu);
                if (snap && snap.applied) {
                    if (snap.hadStyleAfterHide) {
                        menu.setAttribute('style', snap.styleAfterHide);
                    } else {
                        menu.removeAttribute('style');
                    }
                    if (!snap.hadPlacementAfterHide) {
                        menu.removeAttribute('data-popper-placement');
                    }
                }
            }
            ddSnapshots.delete(menu);
        };

        document.addEventListener('show.bs.dropdown', function (ev) {
            var trigger = resolveTrigger(ev);
            var menu = resolveMenu(ev);
            if (!menu) {
                return;
            }
            cleanupClosing(menu, false);

            if (trigger && isPortalTrigger(trigger)) {
                if (activePortal && activePortal.menu !== menu) {
                    closeActivePortal(true);
                }
                triggerToMenu.set(trigger, menu);
                if (!portalStates.has(menu)) {
                    portalStates.set(menu, {
                        trigger: trigger,
                        parent: menu.parentNode,
                        nextSibling: menu.nextSibling,
                        hostCard: resolveHostCard(trigger)
                    });
                }
                var state = portalStates.get(menu);
                if (state.hostCard) {
                    state.hostCard.classList.add('is-menu-open');
                }
                if (menu.parentNode !== document.body) {
                    document.body.appendChild(menu);
                }
                menu.classList.add('vf-dd-portal');
                positionPortalMenu(trigger, menu);
                activePortal = { trigger: trigger, menu: menu };
                return;
            }

            // Si se abre otro dropdown (ej. perfil o mega-menú), cerrar portal activo
            if (activePortal) {
                closeActivePortal(false);
            }
            var hostCard = resolveHostCard(menu);
            if (hostCard) {
                hostCard.classList.add('is-menu-open');
            }
        });

        document.addEventListener('shown.bs.dropdown', function (ev) {
            var trigger = resolveTrigger(ev);
            var menu = resolveMenu(ev);
            if (trigger && menu && portalStates.has(menu)) {
                positionPortalMenu(trigger, menu);
            }
        });

        document.addEventListener('hide.bs.dropdown', function (ev) {
            if (prefersReduced()) {
                return;
            }
            var menu = resolveMenu(ev);
            if (!menu || !menu.classList.contains('show')) {
                return;
            }
            ddSnapshots.set(menu, {
                style: menu.getAttribute('style'),
                placement: menu.getAttribute('data-popper-placement'),
                applied: false,
                hadStyleAfterHide: false,
                styleAfterHide: '',
                hadPlacementAfterHide: false
            });
        });

        document.addEventListener('hidden.bs.dropdown', function (ev) {
            var menu = resolveMenu(ev);
            if (!menu || menu.classList.contains('show')) {
                return;
            }
            if (activePortal && activePortal.menu === menu) {
                activePortal = null;
            }
            if (prefersReduced()) {
                cleanupClosing(menu, true);
                return;
            }
            var snap = ddSnapshots.get(menu);
            if (!snap) {
                cleanupClosing(menu, true);
                return;
            }
            snap.hadStyleAfterHide = menu.hasAttribute('style');
            snap.styleAfterHide = menu.getAttribute('style') || '';
            snap.hadPlacementAfterHide = menu.hasAttribute('data-popper-placement');
            if (snap.style) {
                menu.setAttribute('style', snap.style);
                snap.applied = true;
            }
            if (snap.placement && !snap.hadPlacementAfterHide) {
                menu.setAttribute('data-popper-placement', snap.placement);
                snap.applied = true;
            }

            menu.classList.add('vf-dd-closing');

            var onEnd = function (te) {
                if (te.target !== menu) {
                    return;
                }
                cleanupClosing(menu, true);
            };
            ddEndHandlers.set(menu, onEnd);
            menu.addEventListener('transitionend', onEnd);

            var timer = setTimeout(function () {
                cleanupClosing(menu, true);
            }, 180);
            ddTimers.set(menu, timer);
        });
    })();
})();
