/**
 * RK PhoneCare - Vanilla JavaScript
 * Mobile navigation, search mode switch, admin sidebar drawer, and RKSwal premium alert system.
 */
(function () {
    'use strict';

    // 1. Public mobile nav toggle
    var publicToggle = document.getElementById('publicNavToggle');
    var publicNav = document.getElementById('publicNav');
    if (publicToggle && publicNav) {
        publicToggle.addEventListener('click', function () {
            var isOpen = publicNav.classList.toggle('is-open');
            publicToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        publicNav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                publicNav.classList.remove('is-open');
                publicToggle.setAttribute('aria-expanded', 'false');
            });
        });
    }

    // 2. Customer Status Search Mode Switch (Nomor Nota vs Nomor WhatsApp)
    var modeTabs = document.querySelectorAll('[data-search-mode]');
    var modeInput = document.getElementById('searchModeInput');
    var queryInput = document.getElementById('statusQueryInput');
    if (modeTabs.length && modeInput && queryInput) {
        modeTabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                var mode = tab.getAttribute('data-search-mode');
                modeTabs.forEach(function (t) {
                    t.classList.remove('is-active');
                    t.setAttribute('aria-selected', 'false');
                });
                tab.classList.add('is-active');
                tab.setAttribute('aria-selected', 'true');
                modeInput.value = mode;

                if (mode === 'wa') {
                    queryInput.placeholder = 'Contoh: 082396024774';
                    queryInput.setAttribute('inputmode', 'tel');
                } else {
                    queryInput.placeholder = 'Contoh: RKPC-SM1001';
                    queryInput.setAttribute('inputmode', 'text');
                }
                queryInput.focus();
            });
        });
    }

    // 3. Quick sample nota click
    document.querySelectorAll('[data-fill-nota]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var val = chip.getAttribute('data-fill-nota');
            if (queryInput && modeInput) {
                modeInput.value = 'nota';
                modeTabs.forEach(function (t) {
                    var isNota = t.getAttribute('data-search-mode') === 'nota';
                    t.classList.toggle('is-active', isNota);
                    t.setAttribute('aria-selected', isNota ? 'true' : 'false');
                });
                queryInput.placeholder = 'Contoh: RKPC-SM1001';
                queryInput.value = val;
                queryInput.focus();
            }
        });
    });

    // 4. Retry button on Not Found card
    var retryBtn = document.getElementById('retrySearchBtn');
    if (retryBtn && queryInput) {
        retryBtn.addEventListener('click', function () {
            queryInput.value = '';
            queryInput.focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    // 5. Admin / Kasir Mobile Drawer
    var adminToggle = document.getElementById('adminSidebarToggle');
    var adminSidebar = document.getElementById('adminSidebar');
    var adminBackdrop = document.getElementById('adminDrawerBackdrop');

    function closeAdminDrawer() {
        if (adminSidebar) adminSidebar.classList.remove('is-open');
        if (adminBackdrop) adminBackdrop.classList.remove('is-open');
    }

    if (adminToggle && adminSidebar) {
        adminToggle.addEventListener('click', function () {
            var opening = !adminSidebar.classList.contains('is-open');
            adminSidebar.classList.toggle('is-open', opening);
            if (adminBackdrop) {
                adminBackdrop.classList.toggle('is-open', opening);
            }
        });
    }

    if (adminBackdrop) {
        adminBackdrop.addEventListener('click', closeAdminDrawer);
    }

    // 6. Toggle New vs Existing Customer fields in Order Create form
    var customerSelect = document.getElementById('existingCustomerSelect');
    var newCustomerFields = document.getElementById('newCustomerFields');
    var custNameInput = document.getElementById('customerNameInput');
    var custPhoneInput = document.getElementById('customerPhoneInput');

    function syncCustomerMode() {
        if (!customerSelect || !newCustomerFields) return;
        var isNew = customerSelect.value === 'new';
        newCustomerFields.style.display = isNew ? 'grid' : 'none';
        if (custNameInput) custNameInput.required = isNew;
        if (custPhoneInput) custPhoneInput.required = isNew;
    }

    if (customerSelect) {
        customerSelect.addEventListener('change', syncCustomerMode);
        syncCustomerMode();
    }

    // 7. RKSwal - Premium SweetAlert-Style Modal System
    var RKSwal = {
        fire: function (options) {
            options = options || {};
            var iconType = options.icon || 'info'; // success | error | warning | danger | info
            var title = options.title || (iconType === 'success' ? 'Berhasil' : (iconType === 'error' ? 'Terjadi Kesalahan' : 'Konfirmasi'));
            var text = options.text || '';
            var confirmText = options.confirmText || 'OK';
            var cancelText = options.cancelText || 'Batal';
            var showCancel = Boolean(options.showCancel);
            var isDanger = Boolean(options.danger) || iconType === 'danger' || iconType === 'error';
            var timerMs = typeof options.timer === 'number' ? options.timer : 0;

            return new Promise(function (resolve) {
                // Remove any existing modal first
                var existing = document.querySelector('.rkswal-backdrop');
                if (existing) existing.remove();

                var backdrop = document.createElement('div');
                backdrop.className = 'rkswal-backdrop';
                backdrop.setAttribute('role', 'dialog');
                backdrop.setAttribute('aria-modal', 'true');
                backdrop.setAttribute('aria-labelledby', 'rkswalTitle');

                var modal = document.createElement('div');
                modal.className = 'rkswal-modal is-' + iconType;

                var iconEl = document.createElement('div');
                iconEl.className = 'rkswal-icon';
                iconEl.setAttribute('aria-hidden', 'true');
                iconEl.textContent = iconType === 'success' ? '✓' : (iconType === 'error' || iconType === 'danger' ? '✕' : (iconType === 'warning' ? '!' : 'i'));

                var kicker = document.createElement('div');
                kicker.className = 'rkswal-kicker';
                kicker.textContent = 'RK PHONECARE SYSTEM';

                var titleEl = document.createElement('h3');
                titleEl.className = 'rkswal-title';
                titleEl.id = 'rkswalTitle';
                titleEl.textContent = title;

                var msgEl = document.createElement('p');
                msgEl.className = 'rkswal-message';
                msgEl.textContent = text;

                var actionsEl = document.createElement('div');
                actionsEl.className = 'rkswal-actions';

                var cancelBtn = null;
                if (showCancel) {
                    cancelBtn = document.createElement('button');
                    cancelBtn.type = 'button';
                    cancelBtn.className = 'btn btn-outline';
                    cancelBtn.textContent = cancelText;
                    actionsEl.appendChild(cancelBtn);
                }

                var confirmBtn = document.createElement('button');
                confirmBtn.type = 'button';
                confirmBtn.className = 'btn ' + (isDanger && showCancel ? 'btn-danger-solid' : 'btn-yellow');
                confirmBtn.textContent = confirmText;
                actionsEl.appendChild(confirmBtn);

                modal.appendChild(iconEl);
                modal.appendChild(kicker);
                modal.appendChild(titleEl);
                modal.appendChild(msgEl);
                modal.appendChild(actionsEl);

                var timerBar = null;
                var timerId = null;
                if (timerMs > 0) {
                    timerBar = document.createElement('div');
                    timerBar.className = 'rkswal-timer';
                    modal.appendChild(timerBar);
                }

                backdrop.appendChild(modal);
                document.body.appendChild(backdrop);

                // Trigger CSS entrance transition
                requestAnimationFrame(function () {
                    backdrop.classList.add('is-visible');
                    confirmBtn.focus();
                    if (timerBar && timerMs > 0) {
                        timerBar.style.transition = 'transform ' + timerMs + 'ms linear';
                        requestAnimationFrame(function () {
                            timerBar.style.transform = 'scaleX(0)';
                        });
                    }
                });

                var closed = false;
                function close(result) {
                    if (closed) return;
                    closed = true;
                    if (timerId) clearTimeout(timerId);
                    document.removeEventListener('keydown', onKeyDown);
                    backdrop.classList.remove('is-visible');
                    setTimeout(function () {
                        backdrop.remove();
                        resolve(result);
                    }, 160);
                }

                function onKeyDown(ev) {
                    if (ev.key === 'Escape') {
                        ev.preventDefault();
                        close(false);
                    }
                }
                document.addEventListener('keydown', onKeyDown);

                confirmBtn.addEventListener('click', function () { close(true); });
                if (cancelBtn) {
                    cancelBtn.addEventListener('click', function () { close(false); });
                }
                backdrop.addEventListener('click', function (ev) {
                    if (ev.target === backdrop) {
                        close(false);
                    }
                });

                if (timerMs > 0) {
                    timerId = setTimeout(function () {
                        close(true);
                    }, timerMs);
                }
            });
        }
    };

    window.RKSwal = RKSwal;

    // 8. Auto-display Flash / Validation Alerts via RKSwal
    var alertNodes = document.querySelectorAll('[data-swal-alert]');
    if (alertNodes.length > 0) {
        var firstAlert = alertNodes[0];
        var alertType = firstAlert.getAttribute('data-swal-type') || 'info';
        var alertTitle = firstAlert.getAttribute('data-swal-title') || (alertType === 'success' ? 'Berhasil' : 'Perhatian');
        var alertMsg = firstAlert.getAttribute('data-swal-text') || firstAlert.textContent.trim();

        // Hide raw inline alert banner cleanly once RKSwal handles it
        alertNodes.forEach(function (n) { n.style.display = 'none'; });

        if (alertMsg) {
            RKSwal.fire({
                icon: alertType === 'error' ? 'error' : (alertType === 'success' ? 'success' : 'info'),
                title: alertTitle,
                text: alertMsg,
                confirmText: 'Mengerti',
                timer: alertType === 'success' ? 3200 : 0
            });
        }
    }

    // 9. Intercept all [data-confirm] actions with RKSwal Confirmation Modal
    document.addEventListener('click', function (ev) {
        var trigger = ev.target.closest('[data-confirm]');
        if (!trigger) return;

        if (trigger.dataset.swalConfirmed === '1') {
            delete trigger.dataset.swalConfirmed;
            return;
        }

        ev.preventDefault();

        // Respect native HTML5 form validity before showing confirmation modal
        var parentForm = trigger.form || trigger.closest('form');
        if (parentForm && typeof parentForm.reportValidity === 'function' && !trigger.hasAttribute('formnovalidate')) {
            if (!parentForm.reportValidity()) {
                return;
            }
        }

        var msg = trigger.getAttribute('data-confirm') || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
        var title = trigger.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan';
        var btnText = trigger.getAttribute('data-confirm-btn') || 'Ya, Lanjutkan';
        var variant = trigger.getAttribute('data-confirm-variant') || 'warning';

        RKSwal.fire({
            icon: variant === 'danger' ? 'danger' : 'warning',
            title: title,
            text: msg,
            showCancel: true,
            confirmText: btnText,
            cancelText: 'Batal',
            danger: variant === 'danger'
        }).then(function (confirmed) {
            if (!confirmed) return;

            if (trigger.tagName === 'A' && trigger.href) {
                window.location.href = trigger.href;
            } else if (parentForm) {
                if (typeof parentForm.requestSubmit === 'function') {
                    parentForm.requestSubmit(trigger);
                } else {
                    if (trigger.name) {
                        var extraInput = document.createElement('input');
                        extraInput.type = 'hidden';
                        extraInput.name = trigger.name;
                        extraInput.value = trigger.value || '1';
                        parentForm.appendChild(extraInput);
                    }
                    HTMLFormElement.prototype.submit.call(parentForm);
                }
            } else {
                trigger.dataset.swalConfirmed = '1';
                trigger.click();
            }
        });
    });

    // 10. Live DP & Sisa Pembayaran Calculator (reusable across Admin & Kasir forms)
    document.querySelectorAll('[data-dp-calc]').forEach(function (scope) {
        var estEl = scope.querySelector('[data-dp-est]');
        var finEl = scope.querySelector('[data-dp-fin]');
        var paidEl = scope.querySelector('[data-dp-paid]');
        var statusEl = scope.querySelector('[data-dp-status]');
        var outRemaining = scope.querySelector('[data-dp-remaining]');
        var outTotal = scope.querySelector('[data-dp-total]');
        var outPaidDisplay = scope.querySelector('[data-dp-paid-display]');

        function fmtRp(n) {
            return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function refresh() {
            var est = estEl ? (parseFloat(estEl.value || '0') || 0) : 0;
            var fin = finEl ? (parseFloat(finEl.value || '0') || 0) : 0;
            var bill = fin > 0 ? fin : est;
            var paid = paidEl ? (parseFloat(paidEl.value || '0') || 0) : 0;
            var rem = Math.max(0, bill - paid);

            if (outTotal) outTotal.textContent = bill > 0 ? fmtRp(bill) : 'Belum ditentukan';
            if (outPaidDisplay) outPaidDisplay.textContent = fmtRp(paid);
            if (outRemaining) outRemaining.textContent = bill > 0 ? fmtRp(rem) : 'Rp 0';
        }

        [estEl, finEl, paidEl].forEach(function (el) {
            if (el) el.addEventListener('input', refresh);
        });

        if (statusEl && paidEl) {
            statusEl.addEventListener('change', function () {
                var est = estEl ? (parseFloat(estEl.value || '0') || 0) : 0;
                var fin = finEl ? (parseFloat(finEl.value || '0') || 0) : 0;
                var bill = fin > 0 ? fin : est;

                if (statusEl.value === 'Lunas' && bill > 0 && (!paidEl.value || parseFloat(paidEl.value) === 0)) {
                    paidEl.value = Math.round(bill);
                } else if (statusEl.value === 'Belum Dibayar') {
                    paidEl.value = '0';
                } else if ((statusEl.value === 'DP' || statusEl.value === 'Sebagian') && (!paidEl.value || parseFloat(paidEl.value) === 0)) {
                    paidEl.focus();
                }
                refresh();
            });
        }

        refresh();
    });

    // 11. Select All & Bulk Delete Orders (Nota Service)
    var selectAllMain = document.getElementById('selectAllOrders');
    var selectAllHead = document.getElementById('selectAllOrdersHead');
    var rowChecks = document.querySelectorAll('.order-row-check');
    var bulkCountEl = document.getElementById('bulkSelectedCount');
    var bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    function syncBulkState() {
        if (!rowChecks.length) return;
        var checkedCount = 0;
        rowChecks.forEach(function (cb) {
            if (cb.checked) checkedCount++;
        });
        var allChecked = checkedCount > 0 && checkedCount === rowChecks.length;

        if (selectAllMain) selectAllMain.checked = allChecked;
        if (selectAllHead) selectAllHead.checked = allChecked;
        if (bulkCountEl) bulkCountEl.textContent = String(checkedCount);

        if (bulkDeleteBtn) {
            bulkDeleteBtn.disabled = checkedCount === 0;
            bulkDeleteBtn.setAttribute(
                'data-confirm',
                'Hapus ' + checkedCount + ' nota service yang dipilih secara permanen? Semua riwayat timeline dan catatan terkait juga akan terhapus.'
            );
        }
    }

    function toggleAllOrders(checked) {
        rowChecks.forEach(function (cb) {
            cb.checked = checked;
        });
        syncBulkState();
    }

    if (selectAllMain) {
        selectAllMain.addEventListener('change', function () {
            toggleAllOrders(selectAllMain.checked);
        });
    }
    if (selectAllHead) {
        selectAllHead.addEventListener('change', function () {
            toggleAllOrders(selectAllHead.checked);
        });
    }
    rowChecks.forEach(function (cb) {
        cb.addEventListener('change', syncBulkState);
    });
    if (rowChecks.length) {
        syncBulkState();
    }
})();
