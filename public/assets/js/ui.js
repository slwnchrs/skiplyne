/* ==========================================================================
   SkipLyne - shared UI behaviours
   Flash toasts, password reveal, icon search, category scroller, admin edit
   dropdowns and the cashless QR preview at checkout.
   ========================================================================== */
(function () {
    'use strict';

    /* Brief notification banners ----------------------------------------- */
    function initToasts() {
        document.querySelectorAll('[data-flash-toast] .flash-toast').forEach(function (toast) {
            var delay = toast.classList.contains('alert--error') ? 8000 : 5000;

            function dismiss() {
                if (toast.dataset.dismissing === '1') {
                    return;
                }

                toast.dataset.dismissing = '1';
                toast.classList.add('is-leaving');
                window.setTimeout(function () {
                    toast.remove();
                }, 250);
            }

            var close = toast.querySelector('[data-flash-dismiss]');

            if (close) {
                close.addEventListener('click', dismiss);
            }

            window.setTimeout(dismiss, delay);
        });
    }

    /* Password show / hide ------------------------------------------------ */
    function initPasswordToggles() {
        document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var field = button.closest('.password-field');
                var input = field ? field.querySelector('input[type="password"], input[type="text"]') : null;

                if (!input) {
                    return;
                }

                var showing = input.getAttribute('type') === 'text';

                input.setAttribute('type', showing ? 'password' : 'text');
                button.setAttribute('aria-pressed', showing ? 'false' : 'true');
                button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');

                var icon = button.querySelector('[data-password-icon]');

                if (icon) {
                    icon.innerHTML = showing ? '&#128065;' : '&#10060;';
                }

                input.focus();
            });
        });
    }

    /* Search bar as an icon ---------------------------------------------- */
    function initIconSearch() {
        document.querySelectorAll('[data-search-wrap]').forEach(function (wrap) {
            var toggle = wrap.querySelector('[data-search-toggle]');
            var form = wrap.querySelector('[data-search-form]');
            var input = wrap.querySelector('input[type="search"]');

            if (!toggle || !form) {
                return;
            }

            toggle.addEventListener('click', function () {
                var open = !wrap.classList.contains('is-open');

                wrap.classList.toggle('is-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

                if (open && input) {
                    input.focus();
                }
            });

            document.addEventListener('click', function (event) {
                if (!wrap.contains(event.target) && wrap.classList.contains('is-open')) {
                    wrap.classList.remove('is-open');
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        });
    }

    /* Category row: arrows + drag-to-scroll ------------------------------ */
    function initCategoryScroller() {
        document.querySelectorAll('[data-category-scroll]').forEach(function (wrap) {
            var track = wrap.querySelector('[data-category-track]');
            var prev = wrap.querySelector('[data-category-prev]');
            var next = wrap.querySelector('[data-category-next]');

            if (!track) {
                return;
            }

            var step = function () {
                return Math.max(180, Math.round(track.clientWidth * 0.7));
            };

            if (prev) {
                prev.addEventListener('click', function () {
                    track.scrollBy({ left: -step(), behavior: 'smooth' });
                });
            }

            if (next) {
                next.addEventListener('click', function () {
                    track.scrollBy({ left: step(), behavior: 'smooth' });
                });
            }

            var dragging = false;
            var startX = 0;
            var startScroll = 0;

            track.addEventListener('pointerdown', function (event) {
                if (event.pointerType === 'touch') {
                    return;
                }

                dragging = true;
                startX = event.clientX;
                startScroll = track.scrollLeft;
                wrap.classList.add('is-dragging');
            });

            window.addEventListener('pointermove', function (event) {
                if (!dragging) {
                    return;
                }

                track.scrollLeft = startScroll - (event.clientX - startX);
            });

            window.addEventListener('pointerup', function () {
                dragging = false;
                wrap.classList.remove('is-dragging');
            });
        });
    }

    /* Admin edit dropdowns ------------------------------------------------ */
    function initAdminEditDropdowns() {
        var panels = Array.prototype.slice.call(document.querySelectorAll('[data-edit-panel]'));

        if (panels.length === 0) {
            return;
        }

        function show(id) {
            panels.forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-edit-panel') !== id;
            });

            var active = panels.find(function (panel) {
                return panel.getAttribute('data-edit-panel') === id && !panel.hidden;
            });

            if (active) {
                active.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        document.querySelectorAll('[data-edit-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = button.getAttribute('data-edit-toggle');
                var target = panels.find(function (panel) {
                    return panel.getAttribute('data-edit-panel') === id;
                });

                if (!target) {
                    return;
                }

                var opening = target.hidden;

                if (opening) {
                    show(id);
                } else {
                    target.hidden = true;
                }

                button.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });
        });

        document.querySelectorAll('[data-edit-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                var panel = button.closest('[data-edit-panel]');

                if (panel) {
                    panel.hidden = true;
                }
            });
        });

        var initiallyOpen = panels.find(function (panel) {
            return !panel.hidden;
        });

        if (initiallyOpen) {
            initiallyOpen.scrollIntoView({ block: 'center' });
        }
    }

    /* Admin "+" create forms --------------------------------------------- */
    function initCreatePanels() {
        function setPanel(id, open) {
            var panel = document.querySelector('[data-create-form="' + id + '"]');
            var button = document.querySelector('[data-create-toggle="' + id + '"]');

            if (!panel) {
                return;
            }

            panel.hidden = !open;

            if (button) {
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            if (open) {
                var first = panel.querySelector('input:not([type="hidden"]), select, textarea');

                if (first) {
                    first.focus();
                }
            }
        }

        document.querySelectorAll('[data-create-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var id = button.getAttribute('data-create-toggle');
                var panel = document.querySelector('[data-create-form="' + id + '"]');

                if (panel) {
                    setPanel(id, panel.hidden);
                }
            });
        });

        document.querySelectorAll('[data-create-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                var form = button.closest('[data-create-form]');

                if (form) {
                    setPanel(form.getAttribute('data-create-form'), false);
                }
            });
        });
    }

    /* Designed confirmation pop-up ---------------------------------------- */
    var confirmDialog = null;
    var confirmResolver = null;
    var confirmConfig = null;

    function initConfirmDialog() {
        var dialog = document.querySelector('[data-confirm-dialog]');

        if (!dialog) {
            return;
        }

        var icon = dialog.querySelector('[data-confirm-icon]');
        var title = dialog.querySelector('[data-confirm-title]');
        var message = dialog.querySelector('[data-confirm-message]');
        var confirmButton = dialog.querySelector('[data-confirm-confirm]');
        var cancelButton = dialog.querySelector('[data-confirm-cancel]');
        var backdrop = dialog.querySelector('[data-confirm-backdrop]');

        function settle(result) {
            dialog.hidden = true;
            document.documentElement.classList.remove('is-confirm-open');
            document.body.classList.remove('is-confirm-open');

            if (typeof confirmResolver === 'function') {
                var resolver = confirmResolver;
                confirmResolver = null;
                resolver(result);
            }
        }

        function close() {
            settle(false);
        }

        function confirm() {
            var action = confirmConfig && typeof confirmConfig.action === 'function' ? confirmConfig.action : null;
            confirmConfig = null;
            settle(true);

            if (action) {
                action();
            }
        }

        function show(message, config) {
            if (icon) {
                icon.classList.toggle('confirm-dialog__icon--danger', Boolean(config.danger));
                icon.textContent = config.icon || (config.danger ? '\u26A0' : '\u2139');
            }

            if (title) {
                title.textContent = config.title || 'Please confirm';
            }

            if (message) {
                message.textContent = message;
            }

            if (confirmButton) {
                confirmButton.classList.toggle('btn--danger', Boolean(config.danger));
                confirmButton.classList.toggle('btn--primary', !config.danger);
                confirmButton.textContent = config.confirmLabel || 'Confirm';
            }

            if (cancelButton) {
                cancelButton.textContent = config.cancelLabel || 'Cancel';
            }

            dialog.hidden = false;
            document.documentElement.classList.add('is-confirm-open');
            document.body.classList.add('is-confirm-open');

            var toFocus = config.danger ? confirmButton : cancelButton;

            if (toFocus) {
                toFocus.focus();
            }
        }

        function ask(message, options) {
            var config = {
                title: 'Please confirm',
                confirmLabel: 'Confirm',
                cancelLabel: 'Cancel',
                danger: false,
                icon: null,
                action: null
            };

            if (options && typeof options === 'object') {
                Object.keys(options).forEach(function (key) {
                    config[key] = options[key];
                });
            }

            return new Promise(function (resolve) {
                var previous = confirmResolver;

                confirmResolver = function (result) {
                    resolve(result);

                    if (previous) {
                        previous(result);
                    }
                };

                confirmConfig = config;
                show(message, config);
            });
        }

        window.SkipLyneConfirm = {
            ask: function (message, options) {
                return ask(message, options);
            }
        };

        if (confirmButton) {
            confirmButton.addEventListener('click', function () {
                confirm();
            });
        }

        if (cancelButton) {
            cancelButton.addEventListener('click', function () {
                close();
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function (event) {
                if (event.target === backdrop) {
                    close();
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !dialog.hidden) {
                event.preventDefault();
                close();
            }
        });

        document.addEventListener('submit', function (event) {
            var form = event.target;

            if (!form || typeof form.hasAttribute !== 'function' || !form.hasAttribute('data-confirm')) {
                return;
            }

            event.preventDefault();

            window.SkipLyneConfirm.ask(form.getAttribute('data-confirm'), {
                title: form.getAttribute('data-confirm-title') || undefined,
                confirmLabel: form.getAttribute('data-confirm-label') || undefined,
                danger: form.getAttribute('data-confirm-danger') === '1' || undefined,
                action: function () {
                    if (typeof form.removeAttribute === 'function') {
                        form.removeAttribute('data-confirm');
                    }

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                    }
                }
            });
        }, true);
    }

    /* Cashless QR preview at checkout ------------------------------------ */
    function initPaymentQr() {
        var radios = document.querySelectorAll('input[name="payment_method"]');
        var qr = document.querySelector('[data-payment-qr]');

        if (!qr || radios.length === 0) {
            return;
        }

        function update() {
            var selected = null;

            radios.forEach(function (radio) {
                if (radio.checked) {
                    selected = radio.value;
                }
            });

            qr.hidden = selected !== 'cashless';
        }

        radios.forEach(function (radio) {
            radio.addEventListener('change', update);
        });

        update();
    }

    function boot() {
        initToasts();
        initPasswordToggles();
        initIconSearch();
        initCategoryScroller();
        initAdminEditDropdowns();
        initCreatePanels();
        initPaymentQr();
        initConfirmDialog();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
