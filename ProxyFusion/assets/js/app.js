/**
 * ProxyFusion client-side utilities.
 */
(function () {
    'use strict';

    /**
     * Confirmation dialog for destructive POST actions.
     */
    document.querySelectorAll('form[data-confirm]:not([data-config-action])').forEach(function (form) {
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

    /**
     * ProxySQL instance switcher (CSP blocks inline onchange handlers).
     */
    document.querySelectorAll('[data-instance-switcher]').forEach(function (select) {
        var previousValue = select.value;

        select.addEventListener('change', function () {
            if (select.value === previousValue) {
                return;
            }

            var form = select.closest('form');
            if (!form) {
                return;
            }

            form.submit();
        });
    });

    /**
     * First-run ProxySQL connection test.
     */
    var setupTestButton = document.getElementById('setup-test-connection');
    if (setupTestButton) {
        setupTestButton.addEventListener('click', function () {
            var result = document.getElementById('setup-test-result');
            var form = setupTestButton.closest('form');
            var url = setupTestButton.getAttribute('data-url');

            if (!result || !form || !url) {
                return;
            }

            var payload = new FormData();
            ['_csrf_token', 'proxysql_host', 'proxysql_port', 'proxysql_username', 'proxysql_password'].forEach(function (name) {
                var input = form.querySelector('[name="' + name + '"]');
                if (input) {
                    payload.append(name, input.value);
                }
            });

            setupTestButton.disabled = true;
            result.className = 'setup-test-result form-actions--full alert alert--info';
            result.textContent = 'Testing ProxySQL Admin connection...';

            fetch(url, {
                method: 'POST',
                body: payload,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json().catch(function () {
                        return {
                            ok: false,
                            message: 'Connection test failed and returned a non-JSON response.'
                        };
                    });
                })
                .then(function (data) {
                    result.className = 'setup-test-result form-actions--full alert ' + (data.ok ? 'alert--success' : 'alert--error');
                    result.textContent = data.message || (data.ok ? 'Connected successfully.' : 'Connection test failed.');
                    if (data.detail) {
                        var detail = document.createElement('pre');
                        detail.className = 'setup-test-detail';
                        detail.textContent = data.detail;
                        result.appendChild(detail);
                    }
                    if (data.debug && typeof data.debug === 'object') {
                        var debugBox = document.createElement('pre');
                        debugBox.className = 'setup-test-detail';
                        var lines = ['What was sent to PDO:'];
                        Object.keys(data.debug).forEach(function (key) {
                            var value = data.debug[key];
                            if (typeof value === 'object' && value !== null) {
                                value = JSON.stringify(value);
                            }
                            lines.push('  ' + key + ' = ' + value);
                        });
                        debugBox.textContent = lines.join('\n');
                        result.appendChild(debugBox);
                    }
                })
                .catch(function () {
                    result.className = 'setup-test-result form-actions--full alert alert--error';
                    result.textContent = 'Connection test request failed. Check Nginx/PHP-FPM logs.';
                })
                .finally(function () {
                    setupTestButton.disabled = false;
                });
        });
    }

    /**
     * Configuration actions with inline spinner and result text.
     */
    document.querySelectorAll('form[data-config-action]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                return;
            }

            var result = form.querySelector('.config-action-result');
            var button = form.querySelector('button[type="submit"]');
            if (!result || !button) {
                form.submit();
                return;
            }

            var payload = new FormData(form);
            payload.append('ajax', '1');

            button.disabled = true;
            result.hidden = false;
            result.className = 'config-action-result alert alert--info is-busy';
            result.innerHTML = '<span class="spinner" aria-hidden="true"></span><span class="config-action-result__text">Executing configuration action...</span>';

            fetch(form.getAttribute('action') || window.location.pathname, {
                method: 'POST',
                body: payload,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json().catch(function () {
                        return {
                            ok: false,
                            message: 'Configuration action failed and returned a non-JSON response.'
                        };
                    });
                })
                .then(function (data) {
                    result.className = 'config-action-result alert ' + (data.ok ? 'alert--success' : 'alert--error');
                    result.textContent = data.message || (data.ok ? 'Configuration action completed.' : 'Configuration action failed.');
                })
                .catch(function () {
                    result.className = 'config-action-result alert alert--error';
                    result.textContent = 'Configuration action request failed. Check application logs.';
                })
                .finally(function () {
                    button.disabled = false;
                });
        });
    });

    /**
     * LDAP service bind test from settings.
     */
    var ldapTestButton = document.getElementById('ldap-test-button');
    if (ldapTestButton) {
        ldapTestButton.addEventListener('click', function () {
            var result = document.getElementById('ldap-test-result');
            var form = document.getElementById('auth-settings-form');
            var url = ldapTestButton.getAttribute('data-url');

            if (!result || !form || !url) {
                return;
            }

            var payload = new FormData(form);
            var timeoutField = form.querySelector('#timeout');
            var timeoutSeconds = parseInt(timeoutField && timeoutField.value ? timeoutField.value : '5', 10);
            if (!Number.isFinite(timeoutSeconds) || timeoutSeconds < 1) {
                timeoutSeconds = 5;
            }
            var controller = new AbortController();
            var abortTimer = window.setTimeout(function () {
                controller.abort();
            }, (timeoutSeconds + 5) * 1000);

            ldapTestButton.disabled = true;
            result.hidden = false;
            result.className = 'alert alert--info is-busy';
            result.innerHTML = '<span class="spinner" aria-hidden="true"></span><span>Testing LDAP service bind (timeout ' + timeoutSeconds + 's)...</span>';

            fetch(url, {
                method: 'POST',
                body: payload,
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'Accept': 'application/json'
                }
            })
                .then(function (response) {
                    return response.json().catch(function () {
                        return {
                            ok: false,
                            message: 'LDAP test failed and returned a non-JSON response.',
                            hint: 'The request may have timed out at the web server. Check /var/log/proxyfusion/error.log and confirm LDAP host, port, and CA certificate settings.'
                        };
                    });
                })
                .then(function (data) {
                    result.className = 'alert ' + (data.ok ? 'alert--success' : 'alert--error');
                    result.replaceChildren();
                    var title = document.createElement('strong');
                    title.textContent = data.message || (data.ok ? 'LDAP service bind succeeded.' : 'LDAP test failed.');
                    result.appendChild(title);
                    if (data.hint) {
                        var hint = document.createElement('p');
                        hint.className = 'text-muted text-small';
                        hint.textContent = data.hint;
                        result.appendChild(hint);
                    }
                })
                .catch(function (error) {
                    result.className = 'alert alert--error';
                    result.replaceChildren();
                    var title = document.createElement('strong');
                    var hint = document.createElement('p');
                    hint.className = 'text-muted text-small';
                    if (error && error.name === 'AbortError') {
                        title.textContent = 'LDAP test timed out in the browser.';
                        hint.textContent = 'Verify host, port, firewall, and CA certificate path. Increase Timeout only after basic connectivity works.';
                    } else {
                        title.textContent = 'LDAP test request failed.';
                        hint.textContent = 'Check /var/log/proxyfusion/error.log and Nginx/PHP-FPM logs.';
                    }
                    result.appendChild(title);
                    result.appendChild(hint);
                })
                .finally(function () {
                    window.clearTimeout(abortTimer);
                    ldapTestButton.disabled = false;
                });
        });
    }
})();
