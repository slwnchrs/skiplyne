/* Filter the kitchen account's stock list without a page reload. */
(function () {
    'use strict';

    document.querySelectorAll('[data-staff-stock]').forEach(function (root) {
        var controls = root.querySelector('[data-stock-controls]');
        var search = root.querySelector('[data-stock-search]');
        var category = root.querySelector('[data-stock-category]');
        var status = root.querySelector('[data-stock-status]');
        var reset = root.querySelector('[data-stock-reset]');
        var count = root.querySelector('[data-stock-count]');
        var mode = root.querySelector('[data-stock-mode]');
        var empty = root.querySelector('[data-stock-empty]');
        var items = Array.prototype.slice.call(root.querySelectorAll('[data-stock-item]'));

        if (!controls || !search || !category || !status || !count || !mode || !empty) {
            return;
        }

        var popularCount = items.filter(function (item) {
            return item.dataset.popular === '1';
        }).length;

        function applyFilters() {
            var query = search.value.trim().toLocaleLowerCase();
            var selectedCategory = category.value;
            var selectedStatus = status.value;
            var hasFilters = query !== '' || selectedCategory !== '' || selectedStatus !== '';
            var visible = 0;

            items.forEach(function (item) {
                var matchesFilters = item.dataset.search.indexOf(query) !== -1
                    && (selectedCategory === '' || item.dataset.category === selectedCategory)
                    && (selectedStatus === '' || item.dataset.stockState === selectedStatus);
                var matches = matchesFilters && (hasFilters || popularCount === 0 || item.dataset.popular === '1');

                item.hidden = !matches;

                if (matches) {
                    visible += 1;
                }
            });

            count.textContent = hasFilters
                ? 'Showing ' + visible + ' of ' + items.length + ' active item' + (items.length === 1 ? '' : 's')
                : 'Showing ' + visible + (popularCount > 0 ? ' frequently ordered' : '') + ' item' + (visible === 1 ? '' : 's');
            mode.textContent = hasFilters
                ? 'Showing all items that match your search and filters.'
                : popularCount > 0
                    ? 'Showing the most frequently ordered items. Search or filter to find other items.'
                    : 'No order history to rank items yet. Showing all active items.';
            empty.hidden = visible !== 0;
        }

        search.addEventListener('input', applyFilters);
        category.addEventListener('change', applyFilters);
        status.addEventListener('change', applyFilters);

        if (reset) {
            reset.addEventListener('click', function () {
                search.value = '';
                category.value = '';
                status.value = '';
                applyFilters();
                search.focus();
            });
        }

        controls.hidden = false;
        applyFilters();
    });
})();
