/* ==========================================================================
   SkipLyne - order status polling
   Keeps the customer receipt in sync with the kitchen. Polls the status
   endpoint every few seconds, updates the badge and progress timeline in
   place, and stops as soon as the order reaches a final state.
   ========================================================================== */
(function () {
    'use strict';

    var root = document.querySelector('[data-order-status]');

    if (!root) {
        return;
    }

    var liveBox = root.querySelector('[data-order-live]');
    var liveText = root.querySelector('[data-order-live-text]');
    var announcer = root.querySelector('[data-order-announcer]');
    var timeline = root.querySelector('[data-order-timeline]');
    var cancelledBox = root.querySelector('[data-order-cancelled]');

    var CONFIG = {
        url: root.getAttribute('data-status-url') || '',
        pollMs: parseInt(root.getAttribute('data-poll-ms'), 10) || 5000
    };

    var FINAL_STATUSES = ['completed', 'cancelled'];
    var currentStatus = root.getAttribute('data-status') || '';
    var steps = [];

    if (timeline) {
        timeline.querySelectorAll('[data-step]').forEach(function (step) {
            steps.push({
                node: step,
                key: step.getAttribute('data-step') || ''
            });
        });
    }

    var state = {
        timer: null,
        inFlight: false,
        stopped: FINAL_STATUSES.indexOf(currentStatus) !== -1,
        failures: 0
    };

    /* ---------------------------------------------------------------------
       Rendering helpers
       ------------------------------------------------------------------ */

    function announce(message) {
        if (announcer) {
            announcer.textContent = message;
        }
    }

    function setLive(mode, text) {
        if (liveBox) {
            liveBox.classList.toggle('order-live--offline', mode === 'offline');
            liveBox.classList.toggle('order-live--final', mode === 'final');
        }

        if (liveText) {
            liveText.textContent = text;
        }
    }

    function updateBadges(label, tone) {
        root.querySelectorAll('[data-order-badge]').forEach(function (badge) {
            badge.classList.remove(
                'badge--success',
                'badge--warning',
                'badge--danger',
                'badge--neutral'
            );
            badge.classList.add('badge--' + (tone || 'neutral'));
            badge.textContent = label || '';
        });
    }

    function updateTimeline(status) {
        if (!timeline) {
            return;
        }

        if (status === 'cancelled') {
            timeline.hidden = true;
            return;
        }

        timeline.hidden = false;

        var currentIndex = steps.findIndex(function (step) {
            return step.key === status;
        });

        steps.forEach(function (step, index) {
            var mode = 'upcoming';

            if (currentIndex !== -1) {
                if (index < currentIndex) {
                    mode = 'complete';
                } else if (index === currentIndex) {
                    mode = 'current';
                }
            }

            step.node.classList.remove(
                'order-progress__step--complete',
                'order-progress__step--current',
                'order-progress__step--upcoming'
            );
            step.node.classList.add('order-progress__step--' + mode);

            if (mode === 'current') {
                step.node.setAttribute('aria-current', 'step');
            } else {
                step.node.removeAttribute('aria-current');
            }
        });
    }

    function applyOrder(order) {
        if (!order || typeof order.status !== 'string') {
            return;
        }

        var status = order.status;
        var label = order.status_label || status;
        var changed = status !== currentStatus;

        currentStatus = status;
        root.setAttribute('data-status', status);

        updateBadges(label, order.status_tone);
        updateTimeline(status);

        if (cancelledBox) {
            cancelledBox.hidden = !order.is_cancelled;
        }

        if (changed) {
            announce('Order status updated to ' + label + '.');
        }

        if (FINAL_STATUSES.indexOf(status) !== -1) {
            state.stopped = true;
            window.clearTimeout(state.timer);
            setLive(
                'final',
                status === 'cancelled' ? 'Order cancelled' : 'Order complete'
            );
        } else {
            setLive('live', 'Live updates on');
        }
    }

    /* ---------------------------------------------------------------------
       Polling
       ------------------------------------------------------------------ */

    function schedule() {
        window.clearTimeout(state.timer);

        if (state.stopped || !CONFIG.url) {
            return;
        }

        /* Back off gently after failures, but never stop retrying. */
        var factor = Math.min(state.failures, 3);
        var delay = Math.min(CONFIG.pollMs * Math.pow(2, factor), 30000);

        state.timer = window.setTimeout(function () {
            poll(false);
        }, delay);
    }

    function poll(force) {
        if (state.stopped || state.inFlight || !CONFIG.url) {
            schedule();
            return;
        }

        if (!force && document.hidden) {
            schedule();
            return;
        }

        state.inFlight = true;

        fetch(CONFIG.url, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            cache: 'no-store'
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
                        var failure = new Error(
                            (payload && payload.message) || 'The order status could not be refreshed.'
                        );
                        failure.status = response.status;
                        throw failure;
                    }

                    return payload;
                });
            })
            .then(function (payload) {
                state.failures = 0;

                if (payload.order) {
                    applyOrder(payload.order);
                }
            })
            .catch(function (error) {
                if (error && (error.status === 401 || error.status === 419)) {
                    state.stopped = true;
                    setLive('offline', 'Sign in to resume live updates');
                    return;
                }

                state.failures++;
                setLive(
                    'offline',
                    state.failures >= 3 ? 'Live updates paused — retrying' : 'Reconnecting…'
                );
            })
            .then(function () {
                state.inFlight = false;
                schedule();
            });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            poll(true);
        }
    });

    /* ---------------------------------------------------------------------
       Boot
       ------------------------------------------------------------------ */

    if (state.stopped) {
        setLive('final', currentStatus === 'cancelled' ? 'Order cancelled' : 'Order complete');
    } else {
        setLive('live', 'Live updates on');
        schedule();
    }
})();
