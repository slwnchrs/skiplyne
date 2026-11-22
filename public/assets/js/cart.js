/* ==========================================================================
   SkipLyne - localStorage cart
   Loaded on every student/teacher page so the header badge stays in sync and
   an order confirmation can clear the cart. The cart page adds reconciliation
   against the live catalogue rendered into #cart-config.
   ========================================================================== */
(function () {
    'use strict';

    var DEFAULT_STORAGE_KEY = 'skipline.cart.v1';
    var CART_EVENT = 'skipline:cart-changed';
    var MAX_LINE_QUANTITY = 99;

    var CONFIG = {
        storageKey: DEFAULT_STORAGE_KEY,
        maxItems: 20,
        currencySymbol: '\u20b1',
        catalogue: {}
    };

    var catalog = {};
    var memoryStore = null;
    var toastTimer = null;

    /* ---------------------------------------------------------------------
       Storage helpers
       ------------------------------------------------------------------ */

    function applyConfig(parsed) {
        if (!parsed || typeof parsed !== 'object') {
            return;
        }

        if (typeof parsed.storageKey === 'string' && parsed.storageKey !== '') {
            CONFIG.storageKey = parsed.storageKey;
        }

        if (typeof parsed.maxItems === 'number' && parsed.maxItems > 0) {
            CONFIG.maxItems = Math.floor(parsed.maxItems);
        }

        if (typeof parsed.currencySymbol === 'string') {
            CONFIG.currencySymbol = parsed.currencySymbol;
        }

        if (parsed.catalogue && typeof parsed.catalogue === 'object') {
            catalog = parsed.catalogue;
        }
    }

    function readConfig() {
        /* The footer emits the site-wide defaults on every customer page; the
           cart page adds the live catalogue in #cart-config, which wins. */
        ['cart-global-config', 'cart-config'].forEach(function (id) {
            var node = document.getElementById(id);

            if (!node) {
                return;
            }

            var parsed;

            try {
                parsed = JSON.parse(node.textContent || '{}');
            } catch (error) {
                return;
            }

            applyConfig(parsed);
        });
    }

    function storageGet() {
        try {
            return window.localStorage.getItem(CONFIG.storageKey);
        } catch (error) {
            return memoryStore;
        }
    }

    function storageSet(value) {
        memoryStore = value;

        try {
            window.localStorage.setItem(CONFIG.storageKey, value);
        } catch (error) {
            /* Private mode / quota: the in-memory copy still works this page. */
        }
    }

    function storageRemove() {
        memoryStore = null;

        try {
            window.localStorage.removeItem(CONFIG.storageKey);
        } catch (error) {
            /* Nothing to clean up. */
        }
    }

    function blankCart() {
        return { version: 1, items: {}, updatedAt: null };
    }

    function readCart() {
        var raw = storageGet();

        if (!raw) {
            return blankCart();
        }

        var parsed;

        try {
            parsed = JSON.parse(raw);
        } catch (error) {
            return blankCart();
        }

        var source = parsed && parsed.items ? parsed.items : parsed;
        var items = {};

        if (Array.isArray(source)) {
            source.forEach(function (entry) {
                if (entry && typeof entry === 'object') {
                    addParsedItem(items, entry.id, entry);
                }
            });
        } else if (source && typeof source === 'object') {
            Object.keys(source).forEach(function (key) {
                var entry = source[key];

                if (entry && typeof entry === 'object') {
                    addParsedItem(items, entry.id !== undefined ? entry.id : key, entry);
                } else {
                    addParsedItem(items, key, { quantity: entry });
                }
            });
        }

        return {
            version: 1,
            items: items,
            updatedAt: parsed && parsed.updatedAt ? parsed.updatedAt : null
        };
    }

    function addParsedItem(items, rawId, entry) {
        var id = parseInt(rawId, 10);
        var quantity = parseInt(entry.quantity !== undefined ? entry.quantity : entry.qty, 10);

        if (!isFinite(id) || id <= 0 || !isFinite(quantity) || quantity <= 0) {
            return;
        }

        items[String(id)] = {
            id: id,
            quantity: Math.min(quantity, MAX_LINE_QUANTITY),
            name: typeof entry.name === 'string' ? entry.name : '',
            price: isFinite(parseFloat(entry.price)) ? parseFloat(entry.price) : 0
        };
    }

    function writeCart(cart) {
        cart.version = 1;
        cart.updatedAt = new Date().toISOString();
        storageSet(JSON.stringify(cart));

        document.dispatchEvent(new CustomEvent(CART_EVENT, { detail: cart }));
    }

    function cartQuantity(cart) {
        return Object.keys(cart.items).reduce(function (total, key) {
            return total + (parseInt(cart.items[key].quantity, 10) || 0);
        }, 0);
    }

    /* ---------------------------------------------------------------------
       Rendering helpers
       ------------------------------------------------------------------ */

    function formatMoney(value) {
        var amount = parseFloat(value);

        if (!isFinite(amount)) {
            amount = 0;
        }

        return CONFIG.currencySymbol + amount.toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function initials(name) {
        var words = String(name || '').trim().split(/\s+/).filter(Boolean);

        if (words.length === 0) {
            return '?';
        }

        if (words.length === 1) {
            return words[0].slice(0, 2).toUpperCase();
        }

        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }

    function updateBadges() {
        var count = cartQuantity(readCart());
        var label = count > 99 ? '99+' : String(count);

        document.querySelectorAll('[data-cart-count]').forEach(function (node) {
            node.textContent = count > 0 ? label : '0';
            node.hidden = count <= 0;
        });
    }

    function showToast(message, tone) {
        var toast = document.querySelector('[data-cart-toast]');

        if (!toast) {
            return;
        }

        toast.textContent = message;
        toast.className = 'cart-toast' + (tone ? ' cart-toast--' + tone : '');
        toast.hidden = false;

        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }

        toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 2800);
    }

    /* ---------------------------------------------------------------------
       "Add to cart" buttons (menu page)
       ------------------------------------------------------------------ */

    function handleAdd(button) {
        if (button.disabled) {
            return;
        }

        var id = parseInt(button.getAttribute('data-item-id'), 10);

        if (!isFinite(id) || id <= 0) {
            return;
        }

        var name = button.getAttribute('data-item-name') || 'That item';
        var price = parseFloat(button.getAttribute('data-item-price'));
        var stock = parseInt(button.getAttribute('data-item-stock'), 10);
        var cart = readCart();
        var entry = cart.items[String(id)] || { id: id, quantity: 0, name: name, price: price };
        var nextQuantity = entry.quantity + 1;

        if (isFinite(stock) && nextQuantity > stock) {
            showToast('Only ' + Math.max(0, stock) + ' of “' + name + '” can be added.', 'warning');
            return;
        }

        if (cartQuantity(cart) + 1 > CONFIG.maxItems) {
            showToast('You can add up to ' + CONFIG.maxItems + ' items per order.', 'warning');
            return;
        }

        entry.quantity = nextQuantity;
        entry.name = name;
        entry.price = isFinite(price) ? price : entry.price;
        cart.items[String(id)] = entry;
        writeCart(cart);

        var original = button.getAttribute('data-original-label');

        if (original === null) {
            original = button.textContent.trim();
            button.setAttribute('data-original-label', original);
        }

        button.textContent = 'Added ✓';
        button.classList.add('btn--added');

        window.setTimeout(function () {
            if (document.body.contains(button)) {
                button.textContent = original;
                button.classList.remove('btn--added');
            }
        }, 1300);

        showToast('“' + name + '” is in your cart.', 'success');
    }

    /* ---------------------------------------------------------------------
       Cart page
       ------------------------------------------------------------------ */

    function initCartPage() {
        var root = document.querySelector('[data-cart-page]');

        if (!root) {
            return;
        }

        var linesNode = root.querySelector('[data-cart-lines]');
        var template = document.getElementById('cart-line-template');
        var emptyNode = root.querySelector('[data-cart-empty]');
        var noticesNode = root.querySelector('[data-cart-notices]');
        var form = root.querySelector('[data-cart-form]');
        var hiddenLines = root.querySelector('[data-cart-hidden-lines]');
        var submitButton = root.querySelector('[data-cart-submit]');
        var notices = [];

        if (!linesNode || !template || !form || !hiddenLines || !submitButton) {
            return;
        }

        var cart = readCart();
        var changed = false;

        Object.keys(cart.items).forEach(function (key) {
            var entry = cart.items[key];
            var item = catalog[key];

            if (!item) {
                notices.push('“' + (entry.name || 'An item') + '” is no longer on today’s menu and was removed.');
                delete cart.items[key];
                changed = true;
                return;
            }

            if (!item.available || parseInt(item.stock, 10) <= 0) {
                notices.push('“' + item.name + '” just sold out and was removed.');
                delete cart.items[key];
                changed = true;
                return;
            }

            var stock = Math.max(1, parseInt(item.stock, 10) || 1);

            if (entry.quantity > stock) {
                entry.quantity = stock;
                notices.push('Only ' + stock + ' × “' + item.name + '” left, so the quantity was reduced.');
                changed = true;
            }

            entry.name = item.name;
            entry.price = parseFloat(item.price) || 0;
        });

        if (changed) {
            writeCart(cart);
        }

        function renderNotices() {
            if (!noticesNode) {
                return;
            }

            noticesNode.textContent = '';

            if (notices.length === 0) {
                noticesNode.hidden = true;
                return;
            }

            notices.forEach(function (message) {
                var paragraph = document.createElement('p');
                paragraph.textContent = message;
                noticesNode.appendChild(paragraph);
            });

            noticesNode.hidden = false;
        }

        function render() {
            linesNode.textContent = '';
            hiddenLines.textContent = '';

            var keys = Object.keys(cart.items).sort(function (left, right) {
                var leftItem = catalog[left];
                var rightItem = catalog[right];

                return String(leftItem ? leftItem.name : '').localeCompare(String(rightItem ? rightItem.name : ''));
            });

            var totalQuantity = 0;
            var subtotal = 0;

            keys.forEach(function (key) {
                var entry = cart.items[key];
                var item = catalog[key];

                if (!item) {
                    return;
                }

                var quantity = Math.max(1, parseInt(entry.quantity, 10) || 1);
                var stock = Math.max(1, parseInt(item.stock, 10) || 1);
                var price = parseFloat(item.price) || 0;
                var lineTotal = price * quantity;

                totalQuantity += quantity;
                subtotal += lineTotal;

                var fragment = template.content.cloneNode(true);
                var line = fragment.querySelector('.cart-line');

                if (!line) {
                    return;
                }

                line.setAttribute('data-cart-id', key);
                fragment.querySelector('[data-line-initials]').textContent = initials(item.name);
                fragment.querySelector('[data-line-name]').textContent = item.name;
                fragment.querySelector('[data-line-price]').textContent = formatMoney(price);
                fragment.querySelector('[data-line-stock]').textContent = stock + ' available';
                fragment.querySelector('[data-line-total]').textContent = formatMoney(lineTotal);

                var quantityInput = fragment.querySelector('[data-line-qty]');
                quantityInput.value = String(quantity);
                quantityInput.max = String(stock);
                quantityInput.setAttribute('aria-label', 'Quantity for ' + item.name);

                var decrease = fragment.querySelector('[data-line-decrease]');
                var increase = fragment.querySelector('[data-line-increase]');
                var remove = fragment.querySelector('[data-line-remove]');

                decrease.disabled = quantity <= 1;
                increase.disabled = quantity >= stock;
                remove.setAttribute('aria-label', 'Remove ' + item.name + ' from cart');

                linesNode.appendChild(fragment);

                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'items[' + key + ']';
                hidden.value = String(quantity);
                hiddenLines.appendChild(hidden);
            });

            var empty = keys.length === 0;

            if (emptyNode) {
                emptyNode.hidden = !empty;
            }

            linesNode.hidden = empty;
            submitButton.disabled = empty;

            root.querySelectorAll('[data-cart-summary-count]').forEach(function (node) {
                node.textContent = String(totalQuantity);
            });
            root.querySelectorAll('[data-cart-subtotal], [data-cart-total]').forEach(function (node) {
                node.textContent = formatMoney(subtotal);
            });

            renderNotices();
        }

        function commit() {
            writeCart(cart);
        }

        function changeQuantity(key, delta) {
            var entry = cart.items[key];

            if (!entry) {
                return;
            }

            var item = catalog[key];

            if (!item) {
                return;
            }

            var stock = Math.max(1, parseInt(item.stock, 10) || 1);
            var next = entry.quantity + delta;

            if (next < 1) {
                delete cart.items[key];
                commit();
                return;
            }

            if (next > stock) {
                showToast('Only ' + stock + ' × “' + item.name + '” left today.', 'warning');
                return;
            }

            if (cartQuantity(cart) + delta > CONFIG.maxItems) {
                showToast('You can order up to ' + CONFIG.maxItems + ' items at once.', 'warning');
                return;
            }

            entry.quantity = next;
            commit();
        }

        function setQuantity(key, value) {
            var entry = cart.items[key];
            var item = catalog[key];

            if (!entry || !item) {
                return;
            }

            var stock = Math.max(1, parseInt(item.stock, 10) || 1);
            var parsed = parseInt(value, 10);

            if (!isFinite(parsed) || parsed < 1) {
                parsed = 1;
            }

            if (parsed > stock) {
                parsed = stock;
                showToast('Only ' + stock + ' × “' + item.name + '” left today.', 'warning');
            }

            if (parsed > entry.quantity && cartQuantity(cart) - entry.quantity + parsed > CONFIG.maxItems) {
                parsed = Math.max(1, entry.quantity);
                showToast('You can order up to ' + CONFIG.maxItems + ' items at once.', 'warning');
            }

            entry.quantity = parsed;
            commit();
        }

        linesNode.addEventListener('click', function (event) {
            var button = event.target.closest('button');

            if (!button) {
                return;
            }

            var line = button.closest('[data-cart-id]');

            if (!line) {
                return;
            }

            var key = line.getAttribute('data-cart-id');
            var entry = cart.items[key];

            if (!entry) {
                return;
            }

            if (button.hasAttribute('data-line-increase')) {
                changeQuantity(key, 1);
            } else if (button.hasAttribute('data-line-decrease')) {
                changeQuantity(key, -1);
            } else if (button.hasAttribute('data-line-remove')) {
                delete cart.items[key];
                commit();
            }
        });

        linesNode.addEventListener('change', function (event) {
            var input = event.target.closest('[data-line-qty]');

            if (!input) {
                return;
            }

            var line = input.closest('[data-cart-id]');

            if (!line) {
                return;
            }

            setQuantity(line.getAttribute('data-cart-id'), input.value);
        });

        form.addEventListener('submit', function (event) {
            if (cartQuantity(cart) <= 0) {
                event.preventDefault();
                showToast('Add something to your cart first.', 'warning');
                return;
            }

            /* Keep the button from double-submitting; the browser restores the
               page when the customer navigates back from the receipt. */
            submitButton.disabled = true;
            submitButton.textContent = 'Placing pre-order…';
        });

        window.addEventListener('pageshow', function () {
            submitButton.disabled = cartQuantity(cart) <= 0;
            submitButton.textContent = 'Place Pre-Order';
        });

        document.addEventListener(CART_EVENT, render);
        render();
    }

    /* ---------------------------------------------------------------------
       Compact menu order rail
       ------------------------------------------------------------------ */

    function initMenuCartRail() {
        var root = document.querySelector('[data-menu-cart]');

        if (!root) {
            return;
        }

        var linesNode = root.querySelector('[data-menu-cart-lines]');
        var template = document.getElementById('menu-cart-line-template');
        var emptyNode = root.querySelector('[data-menu-cart-empty]');

        if (!linesNode || !template) {
            return;
        }

        function commit(cart) {
            writeCart(cart);
        }

        function render() {
            var cart = readCart();
            linesNode.textContent = '';
            var changed = false;

            var keys = Object.keys(cart.items).sort(function (left, right) {
                var leftItem = catalog[left];
                var rightItem = catalog[right];

                return String(leftItem ? leftItem.name : '').localeCompare(String(rightItem ? rightItem.name : ''));
            });

            var quantity = 0;
            var total = 0;
            var rendered = 0;

            keys.forEach(function (key) {
                var entry = cart.items[key];
                var item = catalog[key];

                if (item && (!item.available || parseInt(item.stock, 10) <= 0)) {
                    delete cart.items[key];
                    changed = true;
                    return;
                }

                var stock = item
                    ? Math.max(1, parseInt(item.stock, 10) || 1)
                    : MAX_LINE_QUANTITY;
                var lineQuantity = Math.max(1, parseInt(entry.quantity, 10) || 1);

                if (lineQuantity > stock) {
                    lineQuantity = stock;
                    changed = true;
                }

                entry.quantity = lineQuantity;
                if (item) {
                    entry.name = item.name;
                    entry.price = parseFloat(item.price) || 0;
                }

                var lineName = item ? item.name : (entry.name || 'Menu item');
                var linePrice = item
                    ? (parseFloat(item.price) || 0)
                    : (parseFloat(entry.price) || 0);
                var lineTotal = linePrice * lineQuantity;
                quantity += lineQuantity;
                total += lineTotal;
                rendered++;

                var fragment = template.content.cloneNode(true);
                var line = fragment.querySelector('[data-menu-cart-id]');

                line.setAttribute('data-menu-cart-id', key);
                fragment.querySelector('[data-menu-line-initials]').textContent = initials(lineName);
                fragment.querySelector('[data-menu-line-name]').textContent = lineName;
                fragment.querySelector('[data-menu-line-price]').textContent = formatMoney(lineTotal);
                fragment.querySelector('[data-menu-line-qty]').textContent = String(lineQuantity);

                var decrease = fragment.querySelector('[data-menu-line-decrease]');
                var increase = fragment.querySelector('[data-menu-line-increase]');

                decrease.disabled = lineQuantity <= 1;
                increase.disabled = lineQuantity >= stock;

                linesNode.appendChild(fragment);
            });

            if (rendered === 0) {
                linesNode.hidden = true;
                if (emptyNode) {
                    emptyNode.hidden = false;
                }
            } else {
                linesNode.hidden = false;
                if (emptyNode) {
                    emptyNode.hidden = true;
                }
            }

            root.querySelectorAll('[data-menu-cart-count], [data-menu-cart-quantity]').forEach(function (node) {
                node.textContent = String(quantity);
            });
            root.querySelectorAll('[data-menu-cart-total]').forEach(function (node) {
                node.textContent = formatMoney(total);
            });

            if (changed) {
                commit(cart);
            }
        }

        linesNode.addEventListener('click', function (event) {
            var button = event.target.closest('button');

            if (!button) {
                return;
            }

            var line = button.closest('[data-menu-cart-id]');

            if (!line) {
                return;
            }

            var cart = readCart();
            var key = line.getAttribute('data-menu-cart-id');
            var entry = cart.items[key];
            var item = catalog[key];

            if (!entry) {
                return;
            }

            var itemName = item ? item.name : (entry.name || 'Menu item');
            var stock = item
                ? Math.max(1, parseInt(item.stock, 10) || 1)
                : MAX_LINE_QUANTITY;

            if (button.hasAttribute('data-menu-line-increase')) {
                var next = entry.quantity + 1;

                if (next > stock) {
                    showToast('Only ' + stock + ' × “' + itemName + '” left today.', 'warning');
                    return;
                }

                if (cartQuantity(cart) + 1 > CONFIG.maxItems) {
                    showToast('You can order up to ' + CONFIG.maxItems + ' items at once.', 'warning');
                    return;
                }

                entry.quantity = next;
                commit(cart);
            } else if (button.hasAttribute('data-menu-line-decrease')) {
                if (entry.quantity <= 1) {
                    delete cart.items[key];
                } else {
                    entry.quantity -= 1;
                }

                commit(cart);
            }
        });

        document.addEventListener(CART_EVENT, render);
        render();
    }

    /* ---------------------------------------------------------------------
       Boot
       ------------------------------------------------------------------ */

    readConfig();

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-cart-add]');

        if (button) {
            handleAdd(button);
        }
    });

    document.addEventListener(CART_EVENT, updateBadges);

    window.addEventListener('storage', function (event) {
        if (event.key !== CONFIG.storageKey) {
            return;
        }

        updateBadges();

        if (document.querySelector('[data-cart-page]')) {
            window.location.reload();
        }
    });

    function boot() {
        if (document.querySelectorAll('[data-cart-clear]').length > 0) {
            storageRemove();
        }

        updateBadges();
        initCartPage();
        initMenuCartRail();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
