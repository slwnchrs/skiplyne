/* ==========================================================================
   SkipLyne - kitchen queue
   Refreshes the staff board and posts status changes through the Fetch API.
   The server returns rendered card markup so display logic stays in the view.
   ========================================================================== */
(function () {
    'use strict';

    var root = document.querySelector('[data-kitchen-queue]');

    if (!root) {
        return;
    }

    var board = root.querySelector('[data-queue-board]');
    var alertBox = root.querySelector('[data-queue-alert]');
    var announcer = root.querySelector('[data-queue-announcer]');
    var liveBox = root.querySelector('[data-queue-live]');
    var liveText = root.querySelector('[data-queue-live-text]');
    var updatedBox = root.querySelector('[data-queue-updated]');
    var filterEmpty = root.querySelector('[data-queue-filter-empty]');
    var detailsToggle = root.querySelector('[data-queue-details-toggle]');
    var shiftGate = document.querySelector('[data-shift-gate]');
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');

    if (!board) {
        return;
    }

    var CONFIG = {
        queueUrl: root.getAttribute('data-queue-url') || '',
        refreshMs: parseInt(root.getAttribute('data-refresh-ms'), 10) || 10000,
        csrf: csrfMeta ? csrfMeta.getAttribute('content') || '' : ''
    };

    var state = {
        filter: 'all',
        timer: null,
        inFlight: false,
        busy: false,
        alertTimer: null,
        expanded: new Set()
    };

    /* ---------------------------------------------------------------------
       Small helpers
       ------------------------------------------------------------------ */

    function announce(message) {
        if (announcer) {
            announcer.textContent = message;
        }
    }

    function showAlert(message, tone) {
        if (!alertBox) {
            return;
        }

        window.clearTimeout(state.alertTimer);
        alertBox.textContent = message;
        alertBox.classList.remove('alert--error', 'alert--success', 'alert--warning');
        alertBox.classList.add(tone === 'success' ? 'alert--success' : 'alert--error');
        alertBox.hidden = message === '';

        if (message !== '' && tone === 'success') {
            state.alertTimer = window.setTimeout(function () {
                alertBox.hidden = true;
            }, 5000);
        }
    }

    function setLive(offline, text) {
        if (liveBox) {
            liveBox.classList.toggle('is-offline', Boolean(offline));
        }

        if (liveText && typeof text === 'string') {
            liveText.textContent = text;
        }
    }

    function setUpdated(label) {
        if (updatedBox && typeof label === 'string' && label !== '') {
            updatedBox.textContent = 'Checked ' + label;
        }
    }

    function updateCounts(summary) {
        if (!summary || typeof summary !== 'object') {
            return;
        }

        var mapping = {
            all: 'active',
            pending: 'pending',
            preparing: 'preparing',
            ready: 'ready'
        };

        Object.keys(mapping).forEach(function (key) {
            var value = summary[mapping[key]];
            var nodes = root.querySelectorAll('[data-filter-count="' + key + '"]');

            nodes.forEach(function (node) {
                node.textContent = String(typeof value === 'number' ? value : 0);
            });
        });

        ['pending', 'preparing', 'ready', 'active'].forEach(function (key) {
            var value = summary[key];
            var nodes = root.querySelectorAll('[data-queue-count="' + key + '"]');

            nodes.forEach(function (node) {
                node.textContent = String(typeof value === 'number' ? value : 0);
            });
        });
    }

    function applyFilter() {
        var cards = board.querySelectorAll('[data-order-card]');
        var visible = 0;

        cards.forEach(function (card) {
            var show = state.filter === 'all' || card.getAttribute('data-status') === state.filter;
            card.hidden = !show;

            if (show) {
                visible++;
            }
        });

        if (filterEmpty) {
            filterEmpty.hidden = !(cards.length > 0 && visible === 0);
        }

        root.querySelectorAll('[data-queue-filter]').forEach(function (button) {
            var active = button.getAttribute('data-queue-filter') === state.filter;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    /* Order details: collapsed by default, expandable per card or all at once.
       State is kept in JS so a polling refresh does not collapse open tickets. */
    function applyOrderDetails() {
        board.querySelectorAll('[data-order-details]').forEach(function (details) {
            var id = details.getAttribute('data-order-id') || '';
            details.open = state.expanded.has(id);
        });

        updateDetailsToggle();
    }

    function updateDetailsToggle() {
        if (!detailsToggle) {
            return;
        }

        var details = board.querySelectorAll('[data-order-details]');
        var allOpen = details.length > 0 && Array.prototype.every.call(details, function (item) {
            return item.open;
        });

        detailsToggle.textContent = allOpen ? 'Hide full orders' : 'Show full orders';
        detailsToggle.setAttribute('aria-pressed', allOpen ? 'true' : 'false');
    }

    function disableActions() {
        board.querySelectorAll('[data-order-action]').forEach(function (button) {
            button.disabled = true;
        });
    }

    /* ---------------------------------------------------------------------
       Queue refresh
       ------------------------------------------------------------------ */

    function schedule() {
        window.clearTimeout(state.timer);
        state.timer = window.setTimeout(function () {
            refresh(false);
        }, CONFIG.refreshMs);
    }

    function refresh(force) {
        if (!CONFIG.queueUrl || state.inFlight) {
            schedule();
            return;
        }

        /* Do not replace the board under a keyboard user mid-action. */
        var active = document.activeElement;

        if (!force && active && board.contains(active)) {
            schedule();
            return;
        }

        if (!force && document.hidden) {
            schedule();
            return;
        }

        state.inFlight = true;
        board.setAttribute('aria-busy', 'true');

        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timeout = controller
            ? window.setTimeout(function () {
                controller.abort();
            }, 8000)
            : null;

        fetch(CONFIG.queueUrl, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: controller ? controller.signal : undefined
        })
            .then(function (response) {
                return response.text().then(function (text) {
                    var payload;

                    try {
                        payload = JSON.parse(text);
                    } catch (error) {
                        payload = null;
                    }

                    if (!response.ok || !payload) {
                        throw new Error((payload && payload.message) || 'The queue could not be refreshed.');
                    }

                    return payload;
                });
            })
            .then(function (payload) {
                if (typeof payload.html !== 'string') {
                    throw new Error('The queue response was incomplete.');
                }

                board.innerHTML = payload.html;
                updateCounts(payload.summary);
                setUpdated(payload.server_label || '');
                setLive(false, 'Live updates on');
                applyFilter();
                applyOrderDetails();

                if (payload.shift_active === false) {
                    disableActions();
                    showAlert('Start your shift before processing kitchen orders.', 'error');
                }
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') {
                    setLive(true, 'Reconnecting…');
                    return;
                }

                setLive(true, 'Live updates paused');
                showAlert(error && error.message ? error.message : 'The queue could not be refreshed.', 'error');
            })
            .then(function () {
                if (timeout) {
                    window.clearTimeout(timeout);
                }

                state.inFlight = false;
                board.setAttribute('aria-busy', 'false');
                schedule();
            });
    }

    /* ---------------------------------------------------------------------
       Status actions
       ------------------------------------------------------------------ */

    function setCardBusy(card, busy) {
        if (!card) {
            return;
        }

        card.setAttribute('aria-busy', busy ? 'true' : 'false');

        card.querySelectorAll('[data-order-action]').forEach(function (button) {
            button.disabled = busy;
        });
    }

    function updateOrder(button) {
        var card = button.closest('[data-order-card]');

        if (!card || state.busy) {
            return;
        }

        var url = card.getAttribute('data-status-url');
        var status = button.getAttribute('data-status');
        var confirmMessage = button.getAttribute('data-confirm');

        if (!url || !status) {
            return;
        }

        if (confirmMessage && !window.confirm(confirmMessage)) {
            return;
        }

        state.busy = true;
        setCardBusy(card, true);
        showAlert('', 'error');

        var body = new URLSearchParams();
        body.set('status', status);

        if (CONFIG.csrf) {
            body.set('_token', CONFIG.csrf);
        }

        fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': CONFIG.csrf
            },
            credentials: 'same-origin',
            cache: 'no-store',
            body: body.toString()
        })
            .then(function (response) {
                return response.text().then(function (text) {
                    var payload;

                    try {
                        payload = JSON.parse(text);
                    } catch (error) {
                        payload = null;
                    }

                    if (!response.ok || !payload || payload.ok !== true) {
                        if (response.status === 419 || response.status === 401) {
                            throw new Error('Your session expired. Refresh the page and sign in again.');
                        }

                        throw new Error((payload && payload.message) || 'That order could not be updated.');
                    }

                    return payload;
                });
            })
            .then(function (payload) {
                var message = payload.message || 'Order updated.';
                announce(message);
                refresh(true);
            })
            .catch(function (error) {
                var message = error && error.message ? error.message : 'That order could not be updated.';
                showAlert(message, 'error');
                announce(message);
            })
            .then(function () {
                state.busy = false;

                if (document.body.contains(card)) {
                    setCardBusy(card, false);
                }
            });
    }

    /* ---------------------------------------------------------------------
       Events
       ------------------------------------------------------------------ */

    board.addEventListener('click', function (event) {
        var button = event.target.closest('[data-order-action]');

        if (button) {
            updateOrder(button);
        }
    });

    /* toggle events do not bubble, so listen in the capture phase. */
    board.addEventListener('toggle', function (event) {
        var details = event.target;

        if (!details.matches || !details.matches('[data-order-details]')) {
            return;
        }

        var id = details.getAttribute('data-order-id') || '';

        if (details.open) {
            state.expanded.add(id);
        } else {
            state.expanded.delete(id);
        }

        updateDetailsToggle();
    }, true);

    if (detailsToggle) {
        detailsToggle.addEventListener('click', function () {
            var details = board.querySelectorAll('[data-order-details]');
            var allOpen = details.length > 0 && Array.prototype.every.call(details, function (item) {
                return item.open;
            });

            details.forEach(function (item) {
                var id = item.getAttribute('data-order-id') || '';
                item.open = !allOpen;

                if (item.open) {
                    state.expanded.add(id);
                } else {
                    state.expanded.delete(id);
                }
            });

            updateDetailsToggle();
        });
    }

    root.querySelectorAll('[data-queue-filter]').forEach(function (button) {
        button.addEventListener('click', function () {
            state.filter = button.getAttribute('data-queue-filter') || 'all';
            applyFilter();
        });
    });

    var refreshButton = root.querySelector('[data-queue-refresh]');

    if (refreshButton) {
        refreshButton.addEventListener('click', function () {
            refresh(true);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refresh(true);
        }
    });

    /* ---------------------------------------------------------------------
       Boot
       ------------------------------------------------------------------ */

    applyFilter();
    applyOrderDetails();

    /* No clock-in yet: keep the board readable but block all ticket actions. */
    if (shiftGate || root.getAttribute('data-shift-active') === '0') {
        disableActions();
        setLive(true, 'Start your shift to process orders');
    } else {
        schedule();
    }
})();
