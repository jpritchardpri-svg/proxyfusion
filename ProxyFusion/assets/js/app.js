/**
 * ProxyFusion client-side utilities.
 */
(function () {
    'use strict';

    /**
     * Confirmation dialog for destructive POST actions.
     */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    /**
     * Sortable data tables.
     */
    document.querySelectorAll('table.sortable').forEach(function (table) {
        var headers = table.querySelectorAll('th[data-sort]');
        headers.forEach(function (header, columnIndex) {
            header.addEventListener('click', function () {
                var tbody = table.querySelector('tbody');
                if (!tbody) {
                    return;
                }

                var rows = Array.from(tbody.querySelectorAll('tr'));
                var sortType = header.getAttribute('data-sort') || 'string';
                var currentDir = header.classList.contains('sort-asc') ? 'asc' :
                    header.classList.contains('sort-desc') ? 'desc' : null;
                var newDir = currentDir === 'asc' ? 'desc' : 'asc';

                headers.forEach(function (h) {
                    h.classList.remove('sort-asc', 'sort-desc');
                });
                header.classList.add(newDir === 'asc' ? 'sort-asc' : 'sort-desc');

                rows.sort(function (a, b) {
                    var aCell = a.children[columnIndex];
                    var bCell = b.children[columnIndex];
                    if (!aCell || !bCell) {
                        return 0;
                    }

                    var aVal = aCell.textContent.trim();
                    var bVal = bCell.textContent.trim();

                    if (sortType === 'number') {
                        var aNum = parseFloat(aVal.replace(/,/g, '')) || 0;
                        var bNum = parseFloat(bVal.replace(/,/g, '')) || 0;
                        return newDir === 'asc' ? aNum - bNum : bNum - aNum;
                    }

                    return newDir === 'asc'
                        ? aVal.localeCompare(bVal, undefined, { sensitivity: 'base' })
                        : bVal.localeCompare(aVal, undefined, { sensitivity: 'base' });
                });

                rows.forEach(function (row) {
                    tbody.appendChild(row);
                });
            });
        });
    });

    /**
     * Auto-dismiss flash alerts after 8 seconds.
     */
    document.querySelectorAll('.alert--success, .alert--info').forEach(function (alert) {
        setTimeout(function () {
            alert.style.transition = 'opacity 0.4s';
            alert.style.opacity = '0';
            setTimeout(function () {
                alert.remove();
            }, 400);
        }, 8000);
    });
})();
