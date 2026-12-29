(function () {
    'use strict';

    function init() {
        var form = document.getElementById('apiConfigForm');
        if (!form) { return; }

        var previewUrl = form.getAttribute('data-preview-url');
        var previewBtn = document.getElementById('apiPreviewBtn');
        var previewCard = document.getElementById('apiPreviewCard');
        var statusEl = document.getElementById('apiPreviewStatus');
        var detectionEl = document.getElementById('apiPreviewDetection');
        var sampleEl = document.getElementById('apiPreviewSample');
        var renderEl = document.getElementById('apiPreviewRender');
        var applyBtn = document.getElementById('apiApplyDetectionBtn');

        var lastDetection = null;

        function field(name) {
            var node = form.elements[name];
            return node ? node.value : '';
        }

        function parseOptionalJson(name) {
            var raw = field(name).trim();
            if (!raw) { return null; }
            try {
                return JSON.parse(raw);
            } catch (e) {
                return raw;
            }
        }

        function buildPayload() {
            var widgetInput = document.getElementById('apiWidgetId');
            return {
                widgetId: widgetInput ? widgetInput.value : '',
                url: field('url'),
                method: field('method'),
                authType: field('authType'),
                authName: field('authName'),
                authUsername: field('authUsername'),
                secretMode: field('secretMode'),
                secret: field('secret'),
                bodyFormat: field('bodyFormat'),
                renderKind: field('renderKind'),
                chartType: field('chartType'),
                cardColors: field('cardColors'),
                headersTemplate: parseOptionalJson('headersTemplate'),
                paramsTemplate: parseOptionalJson('paramsTemplate'),
                bodyTemplate: parseOptionalJson('bodyTemplate'),
                mapping: parseOptionalJson('mapping'),
                override: parseOptionalJson('override')
            };
        }

        function renderPreview(envelope) {
            renderEl.replaceChildren();

            if (!envelope || 'ok' !== envelope.status) {
                var error = (envelope && envelope.error) || { message: 'Erreur inconnue.' };
                statusEl.textContent = 'Erreur : ' + error.message + (error.code ? ' [' + error.code + ']' : '');
                statusEl.className = 'small mb-2 text-danger';
                return;
            }

            var meta = envelope.meta || {};
            statusEl.textContent = 'OK — ' + (meta.rowCount || 0) + ' ligne(s), rendu « ' + (meta.renderKind || '?') + ' », ' + (meta.durationMs || 0) + ' ms';
            statusEl.className = 'small mb-2 text-success';

            var detection = envelope.detection;
            if (detection) {
                lastDetection = detection;
                detectionEl.textContent = '';
                var lines = [];
                lines.push('Rendu détecté : ' + detection.renderKind);
                if (detection.mapping && detection.mapping.xKey) { lines.push('xKey : ' + detection.mapping.xKey); }
                if (detection.mapping && detection.mapping.yKeys && detection.mapping.yKeys.length) { lines.push('yKeys : ' + detection.mapping.yKeys.join(', ')); }
                if (detection.columns && detection.columns.length) { lines.push('Colonnes : ' + detection.columns.join(', ')); }
                if (detection.notes && detection.notes.length) { lines.push(detection.notes.join(' ')); }
                detectionEl.textContent = lines.join(' — ');
            }

            if (envelope.sample !== undefined && envelope.sample !== null) {
                var sampleText = (typeof envelope.sample === 'string')
                    ? envelope.sample
                    : JSON.stringify(envelope.sample, null, 2);
                sampleEl.textContent = sampleText;
            } else {
                sampleEl.textContent = '';
            }

            if (envelope && envelope.data) {
                var widget = document.createElement('api-widget');
                widget.setAttribute('data-height', '260');
                var previewOverride = parseOptionalJson('override') || {};
                if (typeof previewOverride !== 'object' || previewOverride === null) { previewOverride = {}; }
                var chartType = field('chartType');
                if (chartType && chartType !== 'auto') {
                    previewOverride.chartType = chartType;
                } else {
                    delete previewOverride.chartType;
                }
                var rawCardColors = (field('cardColors') || '').trim();
                if (rawCardColors.startsWith('{')) {
                    try {
                        var parsedColors = JSON.parse(rawCardColors);
                        if (parsedColors && typeof parsedColors === 'object' && !Array.isArray(parsedColors)) {
                            previewOverride.cardColors = parsedColors;
                        } else {
                            delete previewOverride.cardColors;
                        }
                    } catch (e) {
                        delete previewOverride.cardColors;
                    }
                } else {
                    var cardColors = rawCardColors.split(/[\s,]+/).filter(Boolean);
                    if (cardColors.length) {
                        previewOverride.cardColors = cardColors;
                    } else {
                        delete previewOverride.cardColors;
                    }
                }
                widget.setAttribute('data-override', JSON.stringify(previewOverride));
                widget.setAttribute('data-envelope', JSON.stringify({
                    status: envelope.status,
                    data: envelope.data,
                    meta: envelope.meta,
                    error: envelope.error
                }));
                renderEl.appendChild(widget);
            }
        }

        previewBtn.addEventListener('click', function () {
            previewBtn.disabled = true;
            previewCard.classList.remove('d-none');
            statusEl.textContent = 'Appel en cours…';
            statusEl.className = 'small mb-2 text-muted';
            detectionEl.textContent = '';
            sampleEl.textContent = '';
            renderEl.replaceChildren();

            fetch(previewUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(buildPayload())
            })
                .then(function (r) { return r.json(); })
                .then(renderPreview)
                .catch(function () {
                    statusEl.textContent = 'Impossible de contacter le serveur.';
                    statusEl.className = 'small mb-2 text-danger';
                })
                .finally(function () {
                    previewBtn.disabled = false;
                });
        });

        var renderKindEl = document.getElementById('apiRenderKind');
        var chartTypeWrap = document.getElementById('apiChartTypeWrap');
        var cardColorsWrap = document.getElementById('apiCardColorsWrap');
        function toggleRenderOptions() {
            if (!renderKindEl) { return; }
            if (chartTypeWrap) { chartTypeWrap.style.display = (renderKindEl.value === 'chart') ? '' : 'none'; }
            if (cardColorsWrap) { cardColorsWrap.style.display = (renderKindEl.value === 'card') ? '' : 'none'; }
        }
        if (renderKindEl) {
            renderKindEl.addEventListener('change', toggleRenderOptions);
            toggleRenderOptions();
        }

        applyBtn.addEventListener('click', function () {
            if (!lastDetection) { return; }
            var renderKind = document.getElementById('apiRenderKind');
            if (renderKind) { renderKind.value = lastDetection.renderKind; }
            var mapping = document.getElementById('apiMapping');
            if (mapping) {
                mapping.value = JSON.stringify(lastDetection.mapping || {}, null, 2);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
