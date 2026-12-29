<?php

namespace App\Service\ApiWidget;

use App\Service\VaultCipher;

/**
 * Normalise le mapping / override / requête d'un widget API : parsing JSON
 * tolérant, coercition des types et masquage des secrets.
 */
class ApiWidgetMappingHelper
{
    /**
     * @return array<string, mixed>|null
     */
    public function decodeJsonObject(?string $raw): ?array
    {
        if (null === $raw) {
            return null;
        }
        $raw = trim($raw);
        if ('' === $raw) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('JSON invalide.');
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed>|null $mapping
     *
     * @return array<string, mixed>
     */
    public function normalizeMapping(?array $mapping): array
    {
        $mapping ??= [];

        return [
            'path' => is_string($mapping['path'] ?? null) ? trim($mapping['path']) : '',
            'xKey' => is_string($mapping['xKey'] ?? null) ? trim($mapping['xKey']) : '',
            'yKeys' => $this->stringList($mapping['yKeys'] ?? []),
            'columns' => $this->stringList($mapping['columns'] ?? []),
            'kpiFields' => $this->stringList($mapping['kpiFields'] ?? []),
        ];
    }

    /**
     * @param array<string, mixed>|null $override
     *
     * @return array<string, mixed>
     */
    public function normalizeOverride(?array $override): array
    {
        $override ??= [];
        $normalized = [];

        if (isset($override['chartType']) && is_string($override['chartType'])) {
            $allowed = ['line', 'bar', 'pie', 'doughnut', 'radar'];
            if (in_array($override['chartType'], $allowed, true)) {
                $normalized['chartType'] = $override['chartType'];
            }
        }
        if (isset($override['pageSize'])) {
            $normalized['pageSize'] = max(1, min(200, (int) $override['pageSize']));
        }
        if (isset($override['limit'])) {
            $normalized['limit'] = max(1, min(1000, (int) $override['limit']));
        }
        if (isset($override['label']) && is_string($override['label'])) {
            $normalized['label'] = $override['label'];
        }
        if (isset($override['xLabel']) && is_string($override['xLabel'])) {
            $normalized['xLabel'] = $override['xLabel'];
        }
        if (isset($override['yLabel']) && is_string($override['yLabel'])) {
            $normalized['yLabel'] = $override['yLabel'];
        }
        if (isset($override['titles']) && is_array($override['titles'])) {
            $normalized['titles'] = array_map('strval', $override['titles']);
        }
        if (isset($override['chartColors']) && is_array($override['chartColors'])) {
            $normalized['chartColors'] = array_values(array_map('strval', $override['chartColors']));
        }
        if (isset($override['cardColors']) && is_array($override['cardColors'])) {
            if (array_is_list($override['cardColors'])) {
                $normalized['cardColors'] = array_values(array_map('strval', $override['cardColors']));
            } else {
                $colors = [];
                foreach ($override['cardColors'] as $label => $color) {
                    $label = trim((string) $label);
                    if ('' !== $label) {
                        $colors[$label] = (string) $color;
                    }
                }
                if ([] !== $colors) {
                    $normalized['cardColors'] = $colors;
                }
            }
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    public function stringList(mixed $value): array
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
     * Liste des en-têtes interdits (gérés par le proxy ou dangereux).
     */
    public function isForbiddenHeader(string $name): bool
    {
        $name = strtolower(trim($name));

        return in_array($name, [
            'host',
            'content-length',
            'transfer-encoding',
            'connection',
            'keep-alive',
            'upgrade',
            'te',
            'trailer',
            'proxy-authorization',
            'proxy-connection',
            'x-ninegate-user',
            'authorization',
        ], true);
    }

    /**
     * Indique si le secret existe et n'est pas illisible (rotation manquante).
     */
    public function secretLooksReadable(?string $cipher, VaultCipher $vaultCipher): bool
    {
        if (null === $cipher || '' === $cipher) {
            return false;
        }

        try {
            $vaultCipher->versionOf($cipher);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
