/**
 * ProxyFusion client-side utilities.
 */
(function () {
    'use strict';

    /**
     * Show or hide an inline spinner on a button.
     *
     * @param {HTMLButtonElement|null} button
     * @param {boolean} busy
     * @param {string} busyLabel
     */
    function setButtonBusy(button, busy, busyLabel) {
        if (!button) {
            return;
        }

        if (busy) {
            if (!button.dataset.originalHtml) {
                button.dataset.originalHtml = button.innerHTML;
            }
            button.disabled = true;
            button.classList.add('is-busy');
            button.innerHTML = '<span class="spinner" aria-hidden="true"></span><span>' +
                (busyLabel || 'Working…') + '</span>';
            return;
        }

        button.classList.remove('is-busy');
        if (button.dataset.originalHtml) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    }

    /**
     * Disable all controls in a form while a submission is in flight.
     *
     * @param {HTMLFormElement} form
     */
    function lockFormControls(form) {
        form.querySelectorAll('button, input, select, textarea').forEach(function (control) {
            control.disabled = true;
        });
    }

    /**
     * Confirmation dialog for destructive POST actions.
     */
    document.querySelectorAll('form[data-confirm]:not([data-config-action]):not([data-busy-on-submit])').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    /**
     * Typed confirmation gates destructive actions (e.g. RESTORE).
     */
    document.querySelectorAll('form[data-confirm-text]').forEach(function (form) {
        var requiredText = form.getAttribute('data-confirm-text') || '';
        var inputName = form.getAttribute('data-confirm-input') || 'confirm_restore';
        var input = form.querySelector('[name="' + inputName + '"]');
        var button = form.querySelector('button[type="submit"]');
        var hint = form.querySelector('[data-confirm-hint]');
        var restoreAllowed = form.getAttribute('data-restore-allowed') === '1';

        if (!input || !button) {
            return;
        }

        function updateConfirmState() {
            var value = input.value.trim();
            var matches = value === requiredText;
            var canSubmit = restoreAllowed && matches;

            button.disabled = !canSubmit;
            input.classList.toggle('confirm-input--valid', restoreAllowed && matches);
            input.classList.toggle('confirm-input--invalid', restoreAllowed && value.length > 0 && !matches);

            if (!hint) {
                return;
            }

            if (!restoreAllowed) {
                hint.textContent = 'Current configuration already matches this backup. Restore is not available.';
                hint.className = 'form-hint form-hint--muted';
                return;
            }

            if (matches) {
                hint.textContent = 'Confirmed. You can restore this backup.';
                hint.className = 'form-hint form-hint--success';
                return;
            }

            if (value.length > 0) {
                hint.textContent = 'Type RESTORE exactly (all caps) to enable the restore button.';
                hint.className = 'form-hint form-hint--warning';
                return;
            }

            hint.textContent = 'Type RESTORE to enable the restore button.';
            hint.className = 'form-hint form-hint--muted';
        }

        input.addEventListener('input', updateConfirmState);
        updateConfirmState();
    });

    /**
     * Full-page POST actions that may take several seconds.
     */
    document.querySelectorAll('form[data-busy-on-submit]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }

            var message = form.getAttribute('data-confirm');
            if (message && !window.confirm(message)) {
                event.preventDefault();
                return;
            }

            var button = form.querySelector('button[type="submit"]');
            var busyLabel = form.getAttribute('data-busy-label') ||
                (button ? button.textContent.trim() : '') ||
                'Working…';

            setButtonBusy(button, true, busyLabel);
            lockFormControls(form);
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
            setButtonBusy(setupTestButton, true, 'Testing connection…');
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
                    setButtonBusy(setupTestButton, false);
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
            setButtonBusy(button, true, 'Executing…');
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
                    setButtonBusy(button, false);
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
            setButtonBusy(ldapTestButton, true, 'Testing LDAP bind…');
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
                    setButtonBusy(ldapTestButton, false);
                    ldapTestButton.disabled = false;
                });
        });
    }
})();
