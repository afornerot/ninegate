<?php

namespace App\Service\ApiWidget;

use App\Entity\ApiWidgetConfig;
use JmesPath\Env as JmesPath;

/**
 * Applique le mapping figé (ou la détection heuristique en fallback) à une
 * charge JSON et produit des données prêtes à rendre, selon le renderKind.
 */
class ApiWidgetNormalizer
{
    public function __construct(
        private ApiWidgetHeuristicDetector $detector,
    ) {
    }

    /**
     * @return array{status: string, data: array<string, mixed>, meta: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function normalize(ApiWidgetConfig $config, string $rawBody): array
    {
        $meta = [
            'renderKind' => $config->getRenderKind(),
            'mappingSource' => $config->getMappingSource(),
            'fetchedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'rowCount' => 0,
            'httpStatus' => 200,
        ];

        $payload = json_decode($rawBody, true);
        if (null === $payload && JSON_ERROR_NONE !== json_last_error()) {
            $trimmed = trim($rawBody);
            if ('' !== $trimmed && !is_numeric($trimmed)) {
                return $this->error('invalid_json', 'La réponse du service distant n\'est pas un JSON valide.', $meta);
            }
            $payload = is_numeric($trimmed) ? $trimmed + 0 : null;
        }

        $mapping = $config->getMapping();
        $mappingSource = 'saved';

        if (null === $mapping || [] === $mapping) {
            $detection = $this->detector->detect($payload);
            $mapping = $detection['mapping'];
            $renderKind = $detection['renderKind'];
            $mappingSource = 'heuristic';
            $meta['renderKind'] = $renderKind;
        } else {
            $mapping = $this->normalizeMappingShape($mapping);
            $renderKind = in_array($config->getRenderKind(), ApiWidgetConfig::RENDER_KINDS, true)
                ? $config->getRenderKind()
                : 'card';
        }
        $meta['mappingSource'] = $mappingSource;

        $path = $mapping['path'] ?? '';
        $scoped = $payload;
        if (is_string($path) && '' !== $path && '@' !== $path) {
            try {
                $scoped = JmesPath::search($path, $payload);
            } catch (\Throwable) {
                return $this->error('invalid_mapping', 'Expression de mapping invalide.', $meta);
            }
            if (null === $scoped) {
                $meta['renderKind'] = $renderKind;

                return $this->error('path_not_found', sprintf('Le chemin de mapping « %s » est introuvable dans la réponse.', $path), $meta);
            }
        }

        $override = $config->getOverride() ?? [];

        $data = match ($renderKind) {
            'chart' => $this->normalizeChart($scoped, $mapping, $override, $meta),
            'table' => $this->normalizeTable($scoped, $mapping, $override, $meta),
            default => $this->normalizeCard($scoped, $mapping, $override, $meta),
        };

        if (isset($data['error'])) {
            $error = $data['error'];
            unset($data['error']);
            $meta['renderKind'] = $renderKind;

            return $this->error($error['code'], $error['message'], $meta);
        }

        $meta['renderKind'] = $renderKind;

        return [
            'status' => 'ok',
            'data' => $data,
            'meta' => $meta,
            'error' => null,
        ];
    }

    /**
     * @param array<string, mixed>|null $mapping
     *
     * @return array<string, mixed>
     */
    private function normalizeMappingShape(?array $mapping): array
    {
        $mapping ??= [];

        return [
            'path' => is_string($mapping['path'] ?? null) ? $mapping['path'] : '',
            'xKey' => is_string($mapping['xKey'] ?? null) ? $mapping['xKey'] : '',
            'yKeys' => $this->stringList($mapping['yKeys'] ?? []),
            'columns' => $this->stringList($mapping['columns'] ?? []),
            'kpiFields' => $this->stringList($mapping['kpiFields'] ?? []),
        ];
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $override
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed>
     */
    private function normalizeChart(mixed $scoped, array $mapping, array $override, array &$meta): array
    {
        $rows = $this->toRows($scoped);
        if ([] === $rows) {
            return ['rows' => [], 'xKey' => '', 'yKeys' => [], 'chartType' => 'bar', 'labels' => [], 'datasets' => [], 'error' => ['code' => 'invalid_data', 'message' => 'Le rendu chart attend un tableau de lignes.']];
        }

        $detection = $this->detector->detect($scoped);
        $xKey = $mapping['xKey'] ?: ($detection['mapping']['xKey'] ?? '');
        $yKeys = $mapping['yKeys'];
        if ([] === $yKeys) {
            $yKeys = $detection['mapping']['yKeys'] ?? [];
        }

        if ('' === $xKey && $rows[0] && is_array($rows[0])) {
            foreach (array_keys($rows[0]) as $key) {
                $key = (string) $key;
                if (!$this->detector->isIdentifierKey($key) && !in_array($key, $yKeys, true)) {
                    $xKey = $key;
                    break;
                }
            }
        }

        if ('' === $xKey || [] === $yKeys) {
            return ['rows' => [], 'xKey' => '', 'yKeys' => [], 'chartType' => 'bar', 'labels' => [], 'datasets' => [], 'error' => ['code' => 'mapping_incomplete', 'message' => 'Mapping chart incomplet (xKey/yKeys).']];
        }

        $xType = 'category';
        $labels = [];
        $datasets = array_fill_keys($yKeys, []);

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawX = $row[$xKey] ?? null;
            if ($this->isDateString($rawX)) {
                $xType = 'date';
            }
            $labels[] = $this->stringify($rawX);
            foreach ($yKeys as $yKey) {
                $datasets[$yKey][] = $this->toNumber($row[$yKey] ?? null);
            }
        }

        $chartType = $override['chartType'] ?? ('date' === $xType ? 'line' : 'bar');

        $datasetPayload = [];
        foreach ($datasets as $key => $values) {
            $datasetPayload[] = ['label' => (string) $key, 'data' => $values];
        }

        $meta['rowCount'] = count($labels);

        return [
            'xKey' => $xKey,
            'yKeys' => array_values($yKeys),
            'xType' => $xType,
            'chartType' => $chartType,
            'rows' => array_values(array_map([$this, 'redactRow'], $rows)),
            'labels' => $labels,
            'datasets' => $datasetPayload,
        ];
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $override
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed>
     */
    private function normalizeTable(mixed $scoped, array $mapping, array $override, array &$meta): array
    {
        $rows = $this->toRows($scoped);
        if ([] === $rows) {
            $row = is_array($scoped) && !array_is_list($scoped) ? [$scoped] : [];
            if ([] === $row) {
                return ['columns' => [], 'rows' => [], 'total' => 0, 'error' => ['code' => 'invalid_data', 'message' => 'Le rendu table attend un tableau de lignes.']];
            }
            $rows = $row;
        }

        $limit = $override['limit'] ?? 500;
        $total = count($rows);
        if ($total > $limit) {
            $rows = array_slice($rows, 0, $limit);
        }

        $columns = $mapping['columns'];
        if ([] === $columns) {
            $detection = $this->detector->detect($rows);
            $columns = $detection['columns'];
        }

        $columns = array_values($columns);
        $normalizedRows = [];
        foreach ($rows as $row) {
            $normalizedRows[] = is_array($row) ? $this->redactRow($row) : ['value' => $row];
        }

        $meta['rowCount'] = count($normalizedRows);
        $meta['totalRows'] = $total;

        return [
            'columns' => $columns,
            'rows' => $normalizedRows,
            'total' => $total,
        ];
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $override
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed>
     */
    private function normalizeCard(mixed $scoped, array $mapping, array $override, array &$meta): array
    {
        $fields = $mapping['kpiFields'];
        $items = [];

        if (is_array($scoped) && !array_is_list($scoped)) {
            if ([] === $fields) {
                foreach ($scoped as $key => $value) {
                    $key = (string) $key;
                    if ($this->detector->isIdentifierKey($key)) {
                        continue;
                    }
                    $this->expandKpi($override['titles'][$key] ?? $key, $value, $items);
                }
            } else {
                foreach ($fields as $field) {
                    if (array_key_exists($field, $scoped)) {
                        $this->expandKpi($override['titles'][$field] ?? $field, $scoped[$field], $items);
                    }
                }
            }
        } elseif (is_array($scoped) && array_is_list($scoped)) {
            if ([] !== $fields && is_array($scoped[0] ?? null)) {
                foreach ($fields as $field) {
                    $values = array_map(fn ($row) => is_array($row) ? ($row[$field] ?? null) : null, $scoped);
                    $this->expandKpi($override['titles'][$field] ?? $field, $values, $items);
                }
            } else {
                $this->expandKpi($override['label'] ?? 'Valeur', $scoped, $items);
            }
        } else {
            $this->expandKpi($override['label'] ?? 'Valeur', $scoped, $items);
        }

        $meta['rowCount'] = count($items);

        return ['items' => $items];
    }

    /**
     * Déplie les objets imbriqués (ex. rates: {USD: 1.06}) en cartes KPI
     * individuelles plutôt que d'afficher un JSON brut.
     *
     * @param list<array{label: string, value: string}> $items
     */
    private function expandKpi(string $label, mixed $value, array &$items, int $depth = 0): void
    {
        if (is_array($value) && !array_is_list($value) && [] !== $value && $depth < 2) {
            foreach ($value as $key => $child) {
                $this->expandKpi((string) $key, $child, $items, $depth + 1);
            }

            return;
        }

        if (is_array($value) && array_is_list($value) && [] !== $value && $depth < 2 && !is_array($value[0])) {
            $items[] = ['label' => $label, 'value' => implode(', ', array_map([$this, 'stringify'], array_slice($value, 0, 20)))];

            return;
        }

        $items[] = ['label' => $label, 'value' => $this->stringify($value)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function toRows(mixed $scoped): array
    {
        if (!is_array($scoped)) {
            return [];
        }
        if (array_is_list($scoped)) {
            return array_values(array_filter($scoped, 'is_array'));
        }
        foreach (['data', 'items', 'results', 'rows', 'series', 'records'] as $key) {
            if (isset($scoped[$key]) && is_array($scoped[$key]) && array_is_list($scoped[$key])) {
                return array_values(array_filter($scoped[$key], 'is_array'));
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function redactRow(array $row): array
    {
        return $row;
    }

    private function stringify(mixed $value): string
    {
        if (null === $value) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    private function toNumber(mixed $value): float|int|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return null;
    }

    private function isDateString(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        return 1 === preg_match('/^\d{4}-\d{2}(-\d{2})?([T ]\d{2}:\d{2}(:\d{2})?)?/', trim($value))
            || 1 === preg_match('#^\d{2}/\d{2}/\d{4}$#', trim($value));
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value) ?: [];
        }
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $item = trim((string) $item);
                if ('' !== $item) {
                    $out[] = $item;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param array<string, mixed> $meta
     *
     * @return array{status: string, data: array<string, mixed>, meta: array<string, mixed>, error: array{code: string, message: string}}
     */
    private function error(string $code, string $message, array $meta): array
    {
        return [
            'status' => 'error',
            'data' => [],
            'meta' => $meta,
            'error' => ['code' => $code, 'message' => $message],
        ];
    }
}
