/**
 * RK PhoneCare - Dynamic Smartphone Brand & Model Searchable Combobox
 * Supports clicking dropdown suggestions, instant prefix/series filtering, and free manual typing.
 */
(function () {
    'use strict';

    var BRAND_CATALOG = {
        'Samsung': {
            code: 'SM',
            models: [
                // Galaxy A Series
                'Galaxy A03', 'Galaxy A03s', 'Galaxy A04', 'Galaxy A04e', 'Galaxy A04s',
                'Galaxy A05', 'Galaxy A05s', 'Galaxy A06',
                'Galaxy A12', 'Galaxy A13', 'Galaxy A14', 'Galaxy A14 5G', 'Galaxy A15', 'Galaxy A15 5G', 'Galaxy A16', 'Galaxy A16 5G',
                'Galaxy A22', 'Galaxy A23', 'Galaxy A24', 'Galaxy A25 5G', 'Galaxy A26 5G',
                'Galaxy A32', 'Galaxy A33 5G', 'Galaxy A34 5G', 'Galaxy A35 5G', 'Galaxy A36 5G',
                'Galaxy A51', 'Galaxy A52', 'Galaxy A52s 5G', 'Galaxy A53 5G', 'Galaxy A54 5G', 'Galaxy A55 5G', 'Galaxy A56 5G',
                'Galaxy A71', 'Galaxy A72', 'Galaxy A73 5G',
                // Galaxy S Series
                'Galaxy S20 FE', 'Galaxy S21', 'Galaxy S21 FE', 'Galaxy S21 Ultra',
                'Galaxy S22', 'Galaxy S22+', 'Galaxy S22 Ultra',
                'Galaxy S23', 'Galaxy S23+', 'Galaxy S23 FE', 'Galaxy S23 Ultra',
                'Galaxy S24', 'Galaxy S24+', 'Galaxy S24 FE', 'Galaxy S24 Ultra',
                'Galaxy S25', 'Galaxy S25+', 'Galaxy S25 Ultra',
                // Galaxy M Series
                'Galaxy M12', 'Galaxy M14 5G', 'Galaxy M15 5G', 'Galaxy M23 5G', 'Galaxy M33 5G', 'Galaxy M34 5G', 'Galaxy M54 5G',
                // Galaxy Z Fold / Flip & Note / Tab
                'Galaxy Z Flip 4', 'Galaxy Z Flip 5', 'Galaxy Z Flip 6',
                'Galaxy Z Fold 4', 'Galaxy Z Fold 5', 'Galaxy Z Fold 6',
                'Galaxy Note 10+', 'Galaxy Note 20', 'Galaxy Note 20 Ultra',
                'Galaxy Tab A9', 'Galaxy Tab S9'
            ]
        },
        'OPPO': {
            code: 'OP',
            models: [
                // A Series
                'A3x', 'A3', 'A5 Pro', 'A16', 'A17', 'A17k', 'A18', 'A38',
                'A54', 'A55', 'A57', 'A58', 'A60', 'A74', 'A76', 'A77s', 'A78', 'A79 5G', 'A95', 'A96', 'A98 5G',
                // Reno Series
                'Reno 5', 'Reno 6', 'Reno 7', 'Reno 7 Z 5G', 'Reno 8', 'Reno 8 T', 'Reno 8 5G',
                'Reno 10 5G', 'Reno 10 Pro 5G', 'Reno 11 F 5G', 'Reno 11 5G', 'Reno 11 Pro 5G',
                'Reno 12 F', 'Reno 12 5G', 'Reno 12 Pro 5G', 'Reno 13 F', 'Reno 13 5G',
                // Find & F Series
                'Find N2 Flip', 'Find N3', 'Find N3 Flip', 'Find X5 Pro', 'Find X8', 'Find X8 Pro',
                'F11', 'F11 Pro'
            ]
        },
        'Xiaomi': {
            code: 'MI',
            models: [
                // Redmi Number & A/C Series
                'Redmi A2', 'Redmi A3', 'Redmi A5',
                'Redmi 9', 'Redmi 9A', 'Redmi 9C', 'Redmi 10', 'Redmi 10C', 'Redmi 12', 'Redmi 12C',
                'Redmi 13', 'Redmi 13C', 'Redmi 14C',
                // Redmi Note Series
                'Redmi Note 9', 'Redmi Note 9 Pro', 'Redmi Note 10', 'Redmi Note 10S', 'Redmi Note 10 Pro',
                'Redmi Note 11', 'Redmi Note 11S', 'Redmi Note 11 Pro',
                'Redmi Note 12', 'Redmi Note 12 Pro', 'Redmi Note 12 Pro 5G',
                'Redmi Note 13', 'Redmi Note 13 5G', 'Redmi Note 13 Pro', 'Redmi Note 13 Pro 5G', 'Redmi Note 13 Pro+ 5G',
                'Redmi Note 14', 'Redmi Note 14 5G', 'Redmi Note 14 Pro 5G', 'Redmi Note 14 Pro+ 5G',
                // POCO Series
                'POCO C65', 'POCO C75', 'POCO M5', 'POCO M6', 'POCO M6 Pro',
                'POCO X3 Pro', 'POCO X5 5G', 'POCO X5 Pro 5G', 'POCO X6 5G', 'POCO X6 Pro 5G', 'POCO X7 5G', 'POCO X7 Pro',
                'POCO F4', 'POCO F5', 'POCO F6', 'POCO F6 Pro',
                // Xiaomi Flagship / T Series
                'Xiaomi 12', 'Xiaomi 12 Lite', 'Xiaomi 13T', 'Xiaomi 14', 'Xiaomi 14T', 'Xiaomi 14T Pro', 'Xiaomi 15'
            ]
        },
        'vivo': {
            code: 'VI',
            models: [
                // Y Series
                'Y02', 'Y02t', 'Y03', 'Y12', 'Y15s', 'Y16', 'Y17s', 'Y18', 'Y19s',
                'Y20', 'Y21', 'Y22', 'Y27', 'Y27s', 'Y27 5G', 'Y28', 'Y29',
                'Y35', 'Y36', 'Y36 5G', 'Y100', 'Y100 5G',
                // V Series
                'V21', 'V23 5G', 'V25', 'V25e', 'V27e', 'V27 5G',
                'V29e', 'V29 5G', 'V30e', 'V30 5G', 'V30 Pro', 'V40 Lite', 'V40 5G', 'V50',
                // X & iQOO Series
                'X80', 'X90', 'X100', 'X100 Pro', 'X200', 'X200 Pro',
                'iQOO Z7 5G', 'iQOO Z7x', 'iQOO Z9 5G', 'iQOO Z9x', 'iQOO 12', 'iQOO 13'
            ]
        },
        'Infinix': {
            code: 'IF',
            models: [
                // Smart Series
                'Smart 6', 'Smart 7', 'Smart 8', 'Smart 8 Pro', 'Smart 9',
                // Hot Series
                'Hot 11', 'Hot 11S NFC', 'Hot 12', 'Hot 12 Play',
                'Hot 20', 'Hot 20S', 'Hot 30', 'Hot 30i', 'Hot 30 Play',
                'Hot 40i', 'Hot 40 Pro', 'Hot 50', 'Hot 50i', 'Hot 50 Pro', 'Hot 50 Pro+',
                // Note Series
                'Note 11', 'Note 12', 'Note 12 VIP', 'Note 30', 'Note 30 Pro',
                'Note 40', 'Note 40S', 'Note 40 Pro', 'Note 40 Pro 5G', 'Note 40 Pro+',
                // Zero & GT Series
                'Zero 20', 'Zero 30', 'Zero 30 5G', 'Zero 40 5G', 'Zero Flip',
                'GT 10 Pro', 'GT 20 Pro'
            ]
        },
        'realme': {
            code: 'RL',
            models: [
                // Note & C Series
                'Note 50', 'Note 60',
                'C11', 'C21Y', 'C25Y', 'C30', 'C31', 'C33', 'C35',
                'C51', 'C51s', 'C53', 'C55', 'C61', 'C63', 'C65', 'C67', 'C75',
                // Number Series
                '8', '9', '9i', '9 Pro', '10', '10 Pro', '10 Pro+ 5G',
                '11', '11 Pro', '11 Pro+ 5G', '12', '12+ 5G', '12 Pro+ 5G',
                '13', '13 5G', '13+ 5G', '13 Pro', '13 Pro+ 5G', '14 5G',
                // Narzo & GT Series
                'Narzo 50', 'Narzo 50A', 'Narzo 50i',
                'GT Neo 3', 'GT 6', 'GT 6T', 'GT 7 Pro'
            ]
        },
        'TECNO': {
            code: 'TC',
            models: [
                // Spark Series
                'Spark Go 2023', 'Spark Go 2024', 'Spark Go 1',
                'Spark 10', 'Spark 10C', 'Spark 10 Pro',
                'Spark 20', 'Spark 20C', 'Spark 20 Pro', 'Spark 20 Pro+',
                'Spark 30C', 'Spark 30 Pro',
                // Pova Series
                'Pova 4', 'Pova 4 Pro', 'Pova 5', 'Pova 5 Pro 5G', 'Pova 6', 'Pova 6 Pro 5G',
                // Camon & Phantom Series
                'Camon 19 Pro', 'Camon 20', 'Camon 20 Pro', 'Camon 20 Premier', 'Camon 30', 'Camon 30 Pro',
                'Phantom V Flip', 'Phantom V Fold 2'
            ]
        },
        'ASUS': {
            code: 'AS',
            models: [
                // Zenfone Series
                'Zenfone Max Pro M1', 'Zenfone Max Pro M2',
                'Zenfone 8', 'Zenfone 9', 'Zenfone 10', 'Zenfone 11 Ultra',
                // ROG Phone Series
                'ROG Phone 5', 'ROG Phone 5s', 'ROG Phone 6', 'ROG Phone 6D',
                'ROG Phone 7', 'ROG Phone 7 Ultimate',
                'ROG Phone 8', 'ROG Phone 8 Pro', 'ROG Phone 9', 'ROG Phone 9 Pro'
            ]
        },
        'Apple': {
            code: 'AP',
            models: [
                'iPhone 7', 'iPhone 7 Plus', 'iPhone 8', 'iPhone 8 Plus',
                'iPhone X', 'iPhone XR', 'iPhone XS', 'iPhone XS Max',
                'iPhone 11', 'iPhone 11 Pro', 'iPhone 11 Pro Max',
                'iPhone SE (2020)', 'iPhone SE (2022)',
                'iPhone 12 mini', 'iPhone 12', 'iPhone 12 Pro', 'iPhone 12 Pro Max',
                'iPhone 13 mini', 'iPhone 13', 'iPhone 13 Pro', 'iPhone 13 Pro Max',
                'iPhone 14', 'iPhone 14 Plus', 'iPhone 14 Pro', 'iPhone 14 Pro Max',
                'iPhone 15', 'iPhone 15 Plus', 'iPhone 15 Pro', 'iPhone 15 Pro Max',
                'iPhone 16', 'iPhone 16 Plus', 'iPhone 16 Pro', 'iPhone 16 Pro Max',
                'iPad Air', 'iPad Pro', 'iPad Mini'
            ]
        },
        'itel': {
            code: 'IT',
            models: [
                'A50', 'A70', 'A80',
                'P40', 'P55', 'P55 5G', 'P55 NFC', 'P65',
                'S23', 'S23+', 'S24', 'S25', 'S25 Ultra',
                'RS4'
            ]
        },
        'Huawei': {
            code: 'HW',
            models: [
                'Nova 9', 'Nova 10', 'Nova 11', 'Nova 12i',
                'P40 Pro', 'P50 Pro', 'P60 Pro', 'Pura 70', 'Pura 70 Ultra',
                'Mate 50 Pro', 'Mate X3', 'MatePad 11'
            ]
        },
        'Honor': {
            code: 'HN',
            models: [
                'X7b', 'X8b', 'X9b', 'X9c',
                'Honor 90', 'Honor 200', 'Honor 200 Pro', 'Magic 6 Pro', 'Magic V3'
            ]
        },
        'Nokia': {
            code: 'NK',
            models: [
                'C12', 'C21 Plus', 'C31', 'C32',
                'G10', 'G20', 'G21', 'G22', 'G42 5G', 'X30 5G'
            ]
        },
        'Sony': {
            code: 'SN',
            models: [
                'Xperia 1 III', 'Xperia 1 IV', 'Xperia 1 V', 'Xperia 1 VI',
                'Xperia 5 III', 'Xperia 5 IV', 'Xperia 5 V',
                'Xperia 10 IV', 'Xperia 10 V'
            ]
        },
        'Google': {
            code: 'GP',
            models: [
                'Pixel 6', 'Pixel 6a', 'Pixel 6 Pro',
                'Pixel 7', 'Pixel 7a', 'Pixel 7 Pro',
                'Pixel 8', 'Pixel 8a', 'Pixel 8 Pro',
                'Pixel 9', 'Pixel 9 Pro', 'Pixel 9 Pro XL'
            ]
        },
        'Motorola': {
            code: 'MT',
            models: [
                'Moto G34 5G', 'Moto G45 5G', 'Moto G84 5G',
                'Edge 40', 'Edge 50 Fusion', 'Edge 50 Pro', 'Razr 40 Ultra'
            ]
        },
        'ZTE': {
            code: 'ZT',
            models: [
                'Blade A54', 'Blade A55', 'Blade V50',
                'nubia Neo 2 5G', 'nubia Focus Pro 5G', 'RedMagic 9 Pro'
            ]
        },
        'OnePlus': {
            code: 'ON',
            models: [
                'Nord CE 3 Lite', 'Nord 3', 'Nord 4',
                'OnePlus 11', 'OnePlus 12', 'OnePlus 12R', 'OnePlus 13'
            ]
        }
    };

    // Merge previously saved DB custom brands/models if injected by PHP
    if (Array.isArray(window.RK_DB_DEVICE_MODELS)) {
        window.RK_DB_DEVICE_MODELS.forEach(function (pair) {
            if (!pair || !pair.brand || !pair.model) return;
            var bRaw = String(pair.brand).trim();
            var mRaw = String(pair.model).trim();
            if (!bRaw || !mRaw) return;

            var matchedKey = findCatalogBrandKey(bRaw) || bRaw;
            if (!BRAND_CATALOG[matchedKey]) {
                BRAND_CATALOG[matchedKey] = { code: bRaw.slice(0, 2).toUpperCase(), models: [] };
            }
            var exists = BRAND_CATALOG[matchedKey].models.some(function (m) {
                return m.toLowerCase() === mRaw.toLowerCase();
            });
            if (!exists) {
                BRAND_CATALOG[matchedKey].models.unshift(mRaw);
            }
        });
    }

    function findCatalogBrandKey(brandInput) {
        var q = String(brandInput || '').trim().toLowerCase();
        if (!q) return null;
        var keys = Object.keys(BRAND_CATALOG);
        for (var i = 0; i < keys.length; i++) {
            if (keys[i].toLowerCase() === q) return keys[i];
        }
        // Alias matching (e.g. Redmi / POCO -> Xiaomi, iPhone -> Apple, ROG -> ASUS)
        if (q.indexOf('redmi') !== -1 || q.indexOf('poco') !== -1) return 'Xiaomi';
        if (q.indexOf('iphone') !== -1 || q.indexOf('ipad') !== -1) return 'Apple';
        if (q.indexOf('rog') !== -1) return 'ASUS';
        if (q.indexOf('pixel') !== -1) return 'Google';
        if (q.indexOf('nubia') !== -1) return 'ZTE';

        for (var j = 0; j < keys.length; j++) {
            if (keys[j].toLowerCase().indexOf(q) !== -1 || q.indexOf(keys[j].toLowerCase()) !== -1) {
                return keys[j];
            }
        }
        return null;
    }

    /**
     * Smart ranking for model queries (so typing "A" in Samsung surfaces "Galaxy A..." first).
     */
    function filterAndRankItems(items, query, isModel) {
        var q = String(query || '').trim().toLowerCase();
        if (!q) return items.slice();

        var scored = [];
        items.forEach(function (item) {
            var label = typeof item === 'string' ? item : item.label;
            var low = label.toLowerCase();
            var idx = low.indexOf(q);
            if (idx === -1) return;

            var score = 100 + idx;
            if (low.indexOf(q) === 0) {
                score = 0; // Exact prefix
            } else if (isModel) {
                // Check word start (e.g. "Galaxy A52" -> token "a52" starts with "a")
                var words = low.split(/\s+/);
                for (var w = 0; w < words.length; w++) {
                    if (words[w].indexOf(q) === 0) {
                        score = 10 + w;
                        break;
                    }
                }
            }
            scored.push({ item: item, score: score });
        });

        scored.sort(function (a, b) {
            if (a.score !== b.score) return a.score - b.score;
            var la = typeof a.item === 'string' ? a.item : a.item.label;
            var lb = typeof b.item === 'string' ? b.item : b.item.label;
            return la.localeCompare(lb);
        });

        return scored.map(function (s) { return s.item; });
    }

    function createCombobox(input, options) {
        if (!input || input.dataset.rkComboReady === '1') return null;
        input.dataset.rkComboReady = '1';
        input.setAttribute('autocomplete', 'off');

        var wrap = document.createElement('div');
        wrap.className = 'rk-combo';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        input.classList.add('rk-combo-input');

        var toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'rk-combo-toggle';
        toggleBtn.setAttribute('aria-label', options.toggleLabel || 'Tampilkan pilihan');
        toggleBtn.innerHTML = '&#9662;';
        wrap.appendChild(toggleBtn);

        var menu = document.createElement('div');
        menu.className = 'rk-combo-menu';
        menu.setAttribute('role', 'listbox');
        menu.hidden = true;
        wrap.appendChild(menu);

        var activeIndex = -1;
        var currentList = [];
        var isOpen = false;

        function render(filterText) {
            var source = options.getItems();
            currentList = filterAndRankItems(source, filterText, options.isModel);
            activeIndex = -1;
            menu.innerHTML = '';

            if (currentList.length === 0) {
                var emptyDiv = document.createElement('div');
                emptyDiv.className = 'rk-combo-empty';
                if (filterText.trim() !== '') {
                    emptyDiv.innerHTML = 'Tidak ada di daftar. Input manual <strong>"' + escapeHtml(filterText.trim()) + '"</strong> tetap bisa disimpan.';
                } else {
                    emptyDiv.textContent = options.emptyText || 'Ketik manual nama tipe HP.';
                }
                menu.appendChild(emptyDiv);
                return;
            }

            currentList.slice(0, 60).forEach(function (entry, idx) {
                var label = typeof entry === 'string' ? entry : entry.label;
                var badge = typeof entry === 'string' ? '' : (entry.badge || '');
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'rk-combo-option';
                btn.setAttribute('role', 'option');
                btn.dataset.index = String(idx);

                var spanLabel = document.createElement('span');
                spanLabel.textContent = label;
                btn.appendChild(spanLabel);

                if (badge) {
                    var spanBadge = document.createElement('span');
                    spanBadge.className = 'rk-combo-badge mono';
                    spanBadge.textContent = badge;
                    btn.appendChild(spanBadge);
                }

                btn.addEventListener('mousedown', function (ev) {
                    // mousedown fires before blur so selection never gets lost
                    ev.preventDefault();
                    selectItem(label);
                });

                menu.appendChild(btn);
            });
        }

        function openMenu(showAll) {
            render(showAll ? '' : input.value);
            menu.hidden = false;
            isOpen = true;
            wrap.classList.add('is-open');
        }

        function closeMenu() {
            menu.hidden = true;
            isOpen = false;
            activeIndex = -1;
            wrap.classList.remove('is-open');
        }

        function selectItem(val) {
            input.value = val;
            closeMenu();
            input.dispatchEvent(new Event('change', { bubbles: true }));
            if (typeof options.onSelect === 'function') {
                options.onSelect(val);
            }
        }

        function updateActiveHighlight() {
            var opts = menu.querySelectorAll('.rk-combo-option');
            opts.forEach(function (el, idx) {
                el.classList.toggle('is-active', idx === activeIndex);
                if (idx === activeIndex) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        input.addEventListener('focus', function () {
            openMenu(false);
        });

        input.addEventListener('input', function () {
            openMenu(false);
        });

        input.addEventListener('keydown', function (ev) {
            var opts = menu.querySelectorAll('.rk-combo-option');
            if (ev.key === 'ArrowDown') {
                ev.preventDefault();
                if (!isOpen) {
                    openMenu(false);
                    opts = menu.querySelectorAll('.rk-combo-option');
                }
                if (opts.length > 0) {
                    activeIndex = (activeIndex + 1) % opts.length;
                    updateActiveHighlight();
                }
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                if (isOpen && opts.length > 0) {
                    activeIndex = (activeIndex - 1 + opts.length) % opts.length;
                    updateActiveHighlight();
                }
            } else if (ev.key === 'Enter' && isOpen && activeIndex >= 0 && opts[activeIndex]) {
                ev.preventDefault();
                var chosen = currentList[activeIndex];
                selectItem(typeof chosen === 'string' ? chosen : chosen.label);
            } else if (ev.key === 'Escape') {
                closeMenu();
            }
        });

        toggleBtn.addEventListener('mousedown', function (ev) {
            ev.preventDefault();
            if (isOpen) {
                closeMenu();
            } else {
                input.focus();
                openMenu(true);
            }
        });

        document.addEventListener('click', function (ev) {
            if (!wrap.contains(ev.target)) {
                closeMenu();
            }
        });

        return { openMenu: openMenu, closeMenu: closeMenu, render: render };
    }

    function escapeHtml(str) {
        return str.replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Initialize on any form containing [data-brand-combo] and [data-model-combo]
    var brandInput = document.querySelector('[data-brand-combo]');
    var modelInput = document.querySelector('[data-model-combo]');

    if (brandInput && modelInput) {
        var brandItems = Object.keys(BRAND_CATALOG).map(function (b) {
            return { label: b, badge: BRAND_CATALOG[b].code };
        });

        var modelCombo = null;

        createCombobox(brandInput, {
            isModel: false,
            toggleLabel: 'Daftar semua merk HP',
            emptyText: 'Merk tidak ada di daftar, silakan ketik manual.',
            getItems: function () {
                return brandItems;
            },
            onSelect: function () {
                if (modelCombo) {
                    modelInput.focus();
                    modelCombo.openMenu(true);
                }
            }
        });

        modelCombo = createCombobox(modelInput, {
            isModel: true,
            toggleLabel: 'Daftar tipe berdasarkan merk',
            emptyText: 'Pilih merk HP terlebih dahulu atau ketik manual tipe HP.',
            getItems: function () {
                var key = findCatalogBrandKey(brandInput.value);
                if (key && BRAND_CATALOG[key]) {
                    return BRAND_CATALOG[key].models;
                }
                // If manual/unlisted brand, return empty list (manual input still works seamlessly)
                return [];
            }
        });
    }
})();
