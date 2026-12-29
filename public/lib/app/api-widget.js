(function () {
    'use strict';

    if (customElements.get('api-widget')) {
        return;
    }

    var PALETTE = ['#0d6efd', '#198754', '#ffc107', '#dc3545', '#6f42c1', '#20c997', '#fd7e14', '#0dcaf0', '#6610f2', '#d63384'];

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = String(text); }
        return node;
    }

    function formatValue(value) {
        if (value === null || value === undefined) { return ''; }
        if (typeof value === 'object') {
            try { return JSON.stringify(value); } catch (e) { return String(value); }
        }
        return String(value);
    }

    function formatNumber(value) {
        if (typeof value === 'number' && isFinite(value)) {
            return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(value);
        }
        return formatValue(value);
    }

    function isFiniteNumber(value) {
        if (typeof value !== 'string' || '' === value.trim()) { return false; }
        return isFinite(Number(value));
    }

    function humanizeLabel(label) {
        var text = formatValue(label);
        if (!text) { return ''; }
        return text.replace(/[_-]+/g, ' ').replace(/([a-z])([A-Z])/g, '$1 $2').trim();
    }

    function isLightColor(color) {
        var m = /rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/.exec(color || '');
        if (!m) { return false; }
        if (m[4] !== undefined && parseFloat(m[4]) < 0.5) { return false; }
        var r = parseInt(m[1], 10), g = parseInt(m[2], 10), b = parseInt(m[3], 10);
        var lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return lum > 0.65;
    }

    function formatLabel(value) {
        if (typeof value === 'string') {
            var m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(value);
            if (m) {
                var d = new Date(value);
                if (!isNaN(d.getTime())) {
                    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
                }
            }
        }
        return formatValue(value);
    }

    class ApiWidget extends HTMLElement {
        constructor() {
            super();
            this._shadow = this.attachShadow({ mode: 'open' });
            this._chart = null;
            this._resizeObserver = null;
            this._loading = false;
            this._lastEnvelope = null;
            this._page = 0;
            this._override = {};
            this._style = el('style');
            this._style.textContent = [
                ':host { display: block; font-family: inherit; color: inherit; }',
                '.api-w-root { position: relative; min-height: 60px; }',
                '.api-w-loading, .api-w-error { padding: .75rem; font-size: .875rem; }',
                '.api-w-error { color: #b02a37; }',
                '.api-w-error .api-w-code { display: inline-block; font-size: .75rem; color: #6c757d; margin-left: .35rem; }',
                '.api-w-retry { margin-left: .5rem; font-size: .75rem; }',
                '.api-w-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .75rem; padding: .15rem; }',
                '.api-w-card { position: relative; min-width: 0; padding: .85rem 1rem; border-radius: var(--bs-border-radius, .5rem); overflow: hidden; background-color: var(--api-w-accent, var(--bs-card-bg, #303030)); color: var(--app-bs-text-on-dark, #fff); border: 1px solid var(--bs-border-color, rgba(0,0,0,.15)); box-shadow: 0 1px 2px rgba(0,0,0,.08), 0 4px 12px rgba(0,0,0,.1); transition: box-shadow .15s ease, transform .15s ease; }',
                ':host(:not([data-bordered="1"])) .api-w-card:not([data-colored="1"]) { background-color: var(--bs-card-bg, #303030); color: var(--bs-body-color, #fff); }',
                ':host([data-bordered="1"]) .api-w-card:not([data-colored="1"]) { background-color: var(--bs-dark, #303030); color: var(--app-bs-text-on-dark, #fff); }',
                '.api-w-card:hover { box-shadow: 0 2px 4px rgba(0,0,0,.1), 0 8px 20px rgba(0,0,0,.16); transform: translateY(-1px); }',
                '.api-w-card .lbl { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; opacity: .8; overflow-wrap: anywhere; line-height: 1.2; }',
                '.api-w-card .val { margin-top: .3rem; font-size: 1.45rem; font-weight: 700; line-height: 1.15; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }',
                '.api-w-card.is-text .val { font-size: 1rem; font-weight: 600; }',
                '.api-w-card.is-empty .val { opacity: .5; }',
                '.api-w-card.is-dark-text { color: #1b1b1b; }',
                '.api-w-table-wrap { width: 100%; overflow-x: auto; }',
                'table.api-w-table { width: 100%; border-collapse: collapse; font-size: .82rem; }',
                'table.api-w-table th, table.api-w-table td { padding: .35rem .5rem; border-bottom: 1px solid rgba(0,0,0,.1); text-align: left; white-space: nowrap; max-width: 320px; overflow: hidden; text-overflow: ellipsis; }',
                'table.api-w-table th { font-weight: 600; position: sticky; top: 0; background: var(--bs-body-bg, #fff); }',
                '.api-w-pager { display: flex; align-items: center; gap: .5rem; justify-content: flex-end; padding: .5rem 0; font-size: .78rem; }',
                '.api-w-pager button { padding: .15rem .5rem; font-size: .78rem; border: 1px solid rgba(0,0,0,.2); background: transparent; color: inherit; border-radius: .3rem; cursor: pointer; }',
                '.api-w-pager button:disabled { opacity: .4; cursor: default; }',
                '.api-w-chart { position: relative; width: 100%; }',
                '.api-w-chart canvas { display: block; }',
                '.api-w-empty { padding: .75rem; opacity: .7; font-size: .85rem; }'
            ].join('\n');

            this._root = el('div', 'api-w-root');
        }

        static get observedAttributes() {
            return ['data-fetch-url', 'data-render-kind', 'data-override', 'data-height', 'data-envelope'];
        }

        connectedCallback() {
            this._parseOverride();
            this._shadow.appendChild(this._style);
            this._shadow.appendChild(this._root);
            this.addEventListener('api-widget:refresh', this._onRefreshEvent);
            this._renderLoading();

            if (this.hasAttribute('data-envelope')) {
                this._renderEnvelopeFromAttribute();
            } else {
                this._load();
            }

            document.addEventListener('click', this._onDocumentClick);
        }

        disconnectedCallback() {
            document.removeEventListener('click', this._onDocumentClick);
            this.removeEventListener('api-widget:refresh', this._onRefreshEvent);
            this._destroyChart();
            if (this._resizeObserver) {
                this._resizeObserver.disconnect();
                this._resizeObserver = null;
            }
        }

        attributeChangedCallback(name) {
            if (!this.isConnected) { return; }
            if (name === 'data-fetch-url') {
                if (!this.hasAttribute('data-envelope')) { this._load(); }
            } else if (name === 'data-override') {
                this._parseOverride();
                if (this._lastEnvelope) { this._render(this._lastEnvelope); }
            } else if (name === 'data-height') {
                if (this._lastEnvelope) { this._render(this._lastEnvelope); }
            } else if (name === 'data-envelope') {
                this._renderEnvelopeFromAttribute();
            }
        }

        refresh() {
            return this._load();
        }

        renderEnvelope(envelope) {
            this._lastEnvelope = envelope;
            this._render(envelope);
        }

        _renderEnvelopeFromAttribute() {
            try {
                var parsed = JSON.parse(this.getAttribute('data-envelope') || 'null');
                if (parsed) { this.renderEnvelope(parsed); }
            } catch (e) {
                this._root.replaceChildren(el('div', 'api-w-error', 'Aperçu invalide.'));
            }
        }

        _onRefreshEvent = () => {
            this._load();
        };

        _onDocumentClick = (event) => {
            var btn = event.target && event.target.closest ? event.target.closest('.api-widget-refresh') : null;
            if (!btn) { return; }
            if (btn.getAttribute('data-api-widget-id') !== String(this.getAttribute('data-widget-id'))) { return; }
            event.preventDefault();
            this._load();
        };

        _parseOverride() {
            try {
                var raw = this.getAttribute('data-override') || '{}';
                var parsed = JSON.parse(raw);
                this._override = (parsed && typeof parsed === 'object') ? parsed : {};
            } catch (e) {
                this._override = {};
            }
        }

        _height() {
            var h = parseInt(this.getAttribute('data-height') || '', 10);
            return (isFinite(h) && h > 80) ? h : 280;
        }

        _renderLoading() {
            this._destroyChart();
            this._root.replaceChildren(el('div', 'api-w-loading', 'Chargement…'));
        }

        _load() {
            var url = this.getAttribute('data-fetch-url');
            if (!url || this._loading) {
                if (!url) { this._root.replaceChildren(el('div', 'api-w-empty', 'Widget API non configuré.')); }
                return Promise.resolve();
            }
            this._loading = true;
            this._renderLoading();

            return fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    return response.json().then(function (json) {
                        return json;
                    }, function () {
                        return { status: 'error', data: {}, meta: {}, error: { code: 'invalid_response', message: 'Réponse invalide du serveur.' } };
                    });
                })
                .catch(function () {
                    return { status: 'error', data: {}, meta: {}, error: { code: 'network_error', message: 'Impossible de contacter Ninegate.' } };
                })
                .then((envelope) => {
                    this._loading = false;
                    this._lastEnvelope = envelope;
                    this._render(envelope);
                });
        }

        _render(envelope) {
            this._destroyChart();
            var root = this._root;
            root.replaceChildren();

            if (!envelope || 'ok' !== envelope.status) {
                var error = (envelope && envelope.error) || { code: 'unknown', message: 'Erreur inconnue.' };
                var box = el('div', 'api-w-error');
                box.appendChild(el('span', null, (error.message || 'Erreur lors du chargement.')));
                if (error.code) { box.appendChild(el('span', 'api-w-code', '[' + error.code + ']')); }
                var retry = el('button', 'api-w-retry', 'Réessayer');
                retry.type = 'button';
                retry.addEventListener('click', () => this._load());
                box.appendChild(retry);
                root.appendChild(box);
                return;
            }

            var meta = envelope.meta || {};
            var kind = meta.renderKind || this.getAttribute('data-render-kind') || 'card';
            var data = envelope.data || {};

            if ('chart' === kind) {
                this._renderChart(data);
            } else if ('table' === kind) {
                this._renderTable(data);
            } else {
                this._renderCard(data);
            }
        }

        _renderCard(data) {
            var items = Array.isArray(data.items) ? data.items : [];
            if (0 === items.length) {
                this._root.appendChild(el('div', 'api-w-empty', 'Aucune donnée.'));
                return;
            }

            var grid = el('div', 'api-w-cards');
            var cardColors = null;
            var cardColorMap = null;
            if (Array.isArray(this._override.cardColors) && this._override.cardColors.length) {
                cardColors = this._override.cardColors;
            } else if (this._override.cardColors && typeof this._override.cardColors === 'object') {
                cardColorMap = this._override.cardColors;
            }
            var cards = [];
            items.forEach(function (item, index) {
                var card = el('div', 'api-w-card');
                var color = null;
                if (cardColorMap) {
                    color = cardColorMap[String(item.label || '')] || cardColorMap[humanizeLabel(item.label)] || null;
                } else if (cardColors) {
                    color = cardColors[index % cardColors.length];
                }
                if (color) {
                    card.setAttribute('data-colored', '1');
                    card.style.setProperty('--api-w-accent', color);
                }

                var rawValue = item.value;
                var display = (rawValue === null || rawValue === undefined) ? '' : String(rawValue);
                var numeric = isFiniteNumber(display);

                if (numeric) {
                    card.appendChild(el('div', 'val', formatNumber(Number(display))));
                } else {
                    if (!display) { card.classList.add('is-empty'); }
                    if (display.length > 16) { card.classList.add('is-text'); }
                    card.appendChild(el('div', 'val', display));
                }
                card.insertBefore(el('div', 'lbl', humanizeLabel(item.label)), card.firstChild);
                grid.appendChild(card);
                cards.push(card);
            });
            this._root.appendChild(grid);

            cards.forEach(function (card) {
                var bg = window.getComputedStyle(card).backgroundColor;
                var color = window.getComputedStyle(card).color;
                if (card.hasAttribute('data-colored') && isLightColor(bg)) {
                    card.classList.add('is-dark-text');
                } else if (!card.hasAttribute('data-colored') && isLightColor(bg) && isLightColor(color)) {
                    card.classList.add('is-dark-text');
                }
            });
        }

        _renderTable(data) {
            var columns = Array.isArray(data.columns) ? data.columns : [];
            var rows = Array.isArray(data.rows) ? data.rows : [];
            if (!columns.length && rows.length && rows[0] && typeof rows[0] === 'object') {
                columns = Object.keys(rows[0]);
            }
            if (!rows.length) {
                this._root.appendChild(el('div', 'api-w-empty', 'Aucune donnée.'));
                return;
            }

            var pageSize = parseInt(this._override.pageSize, 10);
            if (!isFinite(pageSize) || pageSize < 1) { pageSize = 10; }
            var totalPages = Math.max(1, Math.ceil(rows.length / pageSize));
            if (this._page >= totalPages) { this._page = 0; }
            if (this._page < 0) { this._page = 0; }

            var start = this._page * pageSize;
            var pageRows = rows.slice(start, start + pageSize);

            var wrap = el('div', 'api-w-table-wrap');
            var table = el('table', 'api-w-table');
            var thead = el('thead');
            var headRow = el('tr');
            columns.forEach(function (col) {
                headRow.appendChild(el('th', null, col));
            });
            thead.appendChild(headRow);
            table.appendChild(thead);

            var tbody = el('tbody');
            pageRows.forEach(function (row) {
                var tr = el('tr');
                columns.forEach(function (col) {
                    var cell = (row && typeof row === 'object') ? row[col] : row;
                    tr.appendChild(el('td', null, formatValue(cell)));
                });
                tbody.appendChild(tr);
            });
            table.appendChild(tbody);
            wrap.appendChild(table);
            this._root.appendChild(wrap);

            if (totalPages > 1) {
                var pager = el('div', 'api-w-pager');
                var prev = el('button', null, '‹');
                prev.type = 'button';
                prev.disabled = this._page <= 0;
                prev.addEventListener('click', () => { this._page -= 1; this._render(this._lastEnvelope); });

                var info = el('span', null, (this._page + 1) + ' / ' + totalPages);
                var next = el('button', null, '›');
                next.type = 'button';
                next.disabled = this._page >= totalPages - 1;
                next.addEventListener('click', () => { this._page += 1; this._render(this._lastEnvelope); });

                pager.appendChild(prev);
                pager.appendChild(info);
                pager.appendChild(next);
                this._root.appendChild(pager);
            }
        }

        _renderChart(data) {
            var labels = Array.isArray(data.labels) ? data.labels : [];
            var datasets = Array.isArray(data.datasets) ? data.datasets : [];
            if (!labels.length || !datasets.length) {
                this._root.appendChild(el('div', 'api-w-empty', 'Aucune donnée à afficher.'));
                return;
            }

            var ChartCtor = window.Chart;
            if (!ChartCtor) {
                this._root.appendChild(el('div', 'api-w-error', 'Chart.js n\'est pas chargé.'));
                return;
            }

            var type = this._override.chartType || data.chartType || 'bar';
            var colors = Array.isArray(this._override.chartColors) && this._override.chartColors.length
                ? this._override.chartColors
                : PALETTE;

            var container = el('div', 'api-w-chart');
            container.style.height = this._height() + 'px';
            var canvas = document.createElement('canvas');
            container.appendChild(canvas);
            this._root.appendChild(container);

            var formattedLabels = labels.map(formatLabel);
            var isCircular = (type === 'pie' || type === 'doughnut');
            var chartDatasets;

            if (isCircular) {
                var first = datasets[0] || { label: '', data: [] };
                chartDatasets = [{
                    label: this._override.label || first.label || 'Valeur',
                    data: first.data || [],
                    backgroundColor: (first.data || []).map(function (_, i) { return colors[i % colors.length]; }),
                    borderWidth: 1
                }];
            } else {
                chartDatasets = datasets.map(function (ds, idx) {
                    var color = colors[idx % colors.length];
                    var isRadar = type === 'radar';
                    return {
                        label: ds.label || ('Série ' + (idx + 1)),
                        data: ds.data || [],
                        borderColor: color,
                        backgroundColor: ('line' === type || isRadar) ? 'rgba(0,0,0,0)' : color,
                        pointBackgroundColor: color,
                        tension: 0.25,
                        fill: false
                    };
                });
            }

            var options = {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: datasets.length > 1 || isCircular },
                    tooltip: { enabled: true }
                }
            };

            if (!isCircular) {
                options.scales = {
                    x: {
                        title: { display: !!this._override.xLabel, text: this._override.xLabel || '' },
                        ticks: { autoSkip: true, maxTicksLimit: 12 }
                    },
                    y: {
                        beginAtZero: true,
                        title: { display: !!this._override.yLabel, text: this._override.yLabel || '' }
                    }
                };
            }

            try {
                this._chart = new ChartCtor(canvas, {
                    type: type,
                    data: { labels: formattedLabels, datasets: chartDatasets },
                    options: options
                });
            } catch (e) {
                this._root.replaceChildren(el('div', 'api-w-error', 'Rendu du graphique impossible.'));
                return;
            }

            if (typeof ResizeObserver !== 'undefined') {
                this._resizeObserver = new ResizeObserver(() => {
                    if (this._chart) {
                        this._chart.resize();
                    }
                });
                this._resizeObserver.observe(container);
            }
        }

        _destroyChart() {
            if (this._resizeObserver) {
                this._resizeObserver.disconnect();
                this._resizeObserver = null;
            }
            if (this._chart) {
                try { this._chart.destroy(); } catch (e) { /* ignore */ }
                this._chart = null;
            }
        }
    }

    customElements.define('api-widget', ApiWidget);
})();
