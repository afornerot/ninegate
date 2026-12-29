<?php

namespace App\Service\ApiWidget;

/**
 * Détection heuristique du rendu à partir d'une charge JSON arbitraire.
 * Utilisée pour le pré-remplissage au setup et comme fallback si aucun
 * mapping n'a été figé.
 */
class ApiWidgetHeuristicDetector
{
    private const CANDIDATE_KEYS = ['data', 'items', 'results', 'rows', 'series', 'records'];

    private const ID_KEY_PATTERN = '/(^|_)(id|uuid|guid|sku|code|zip|postal_code)$|Id$|_id$|^id$|^uuid$|^guid$|^sku$|^code$|^zip$|^postal_code$/i';

    /**
     * @return array{renderKind: string, mapping: array<string, mixed>, rowCount: int, columns: list<string>, notes: list<string>}
     */
    public function detect(mixed $payload): array
    {
        $rows = $this->extractRows($payload);
        $notes = [];

        if ([] !== $rows && $this->isListOfObjects($rows)) {
            $rows = $this->limitRows($rows, 500);
            $profile = $this->detectTabularProfile($rows);
            $notes[] = 'Tableau de '.count($rows).' ligne(s) détecté.';

            if ($profile['isChart']) {
                $notes[] = 'Profil chart : valeurs numériques et axe catégoriel/date.';

                return [
                    'renderKind' => 'chart',
                    'mapping' => [
                        'path' => $this->detectedPath($payload),
                        'xKey' => $profile['xKey'],
                        'yKeys' => $profile['numericKeys'],
                        'columns' => [],
                        'kpiFields' => [],
                    ],
                    'rowCount' => count($rows),
                    'columns' => $profile['columns'],
                    'notes' => $notes,
                ];
            }

            if (count($profile['columns']) >= 2) {
                $notes[] = 'Profil table : colonnes homogènes.';

                return [
                    'renderKind' => 'table',
                    'mapping' => [
                        'path' => $this->detectedPath($payload),
                        'xKey' => '',
                        'yKeys' => [],
                        'columns' => $profile['columns'],
                        'kpiFields' => [],
                    ],
                    'rowCount' => count($rows),
                    'columns' => $profile['columns'],
                    'notes' => $notes,
                ];
            }
        }

        $card = $this->cardProfile($payload);
        $notes[] = 'Profil card : objet clé/valeur ou scalaire.';

        return [
            'renderKind' => 'card',
            'mapping' => [
                'path' => '',
                'xKey' => '',
                'yKeys' => [],
                'columns' => [],
                'kpiFields' => $card,
            ],
            'rowCount' => count($card),
            'columns' => $card,
            'notes' => $notes,
        ];
    }

    public function isIdentifierKey(string $key): bool
    {
        return 1 === preg_match(self::ID_KEY_PATTERN, $key);
    }

    /**
     * Extrait le tableau candidat d'une charge JSON (ou chaîne JSON).
     *
     * @return list<array<string, mixed>|mixed>
     */
    public function extractRows(mixed $payload): array
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        if (!is_array($payload)) {
            return [];
        }

        if (array_is_list($payload)) {
            if ([] !== $payload && is_array($payload[0]) && !array_is_list($payload[0])) {
                return $payload;
            }

            return [];
        }

        foreach (self::CANDIDATE_KEYS as $key) {
            if (isset($payload[$key]) && is_array($payload[$key]) && array_is_list($payload[$key])) {
                if ([] === $payload[$key] || (is_array($payload[$key][0]) && !array_is_list($payload[$key][0]))) {
                    return $payload[$key];
                }
            }
        }

        return [];
    }

    private function detectedPath(mixed $payload): string
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        if (!is_array($payload) || array_is_list($payload)) {
            return '@';
        }

        foreach (self::CANDIDATE_KEYS as $key) {
            if (isset($payload[$key]) && is_array($payload[$key]) && array_is_list($payload[$key])) {
                return $key;
            }
        }

        return '@';
    }

    /**
     * @param list<mixed> $rows
     */
    private function isListOfObjects(array $rows): bool
    {
        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row)) {
                return false;
            }
        }

        return [] !== $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{columns: list<string>, numericKeys: list<string>, xKey: string, isChart: bool}
     */
    private function detectTabularProfile(array $rows): array
    {
        $total = count($rows);
        $keyStats = [];

        foreach ($rows as $row) {
            $seen = [];
            foreach ($row as $key => $value) {
                $key = (string) $key;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if (!isset($keyStats[$key])) {
                    $keyStats[$key] = ['present' => 0, 'numeric' => 0, 'date' => 0, 'scalar' => 0];
                }
                ++$keyStats[$key]['present'];
                if ($this->isNumericValue($value)) {
                    ++$keyStats[$key]['numeric'];
                }
                if ($this->isDateLikeKey($key) || $this->isDateValue($value)) {
                    ++$keyStats[$key]['date'];
                }
                if (is_scalar($value) || null === $value) {
                    ++$keyStats[$key]['scalar'];
                }
            }
        }

        $columns = [];
        $numericKeys = [];
        $xCandidate = '';
        $xIsDate = false;

        foreach ($keyStats as $key => $stat) {
            $coverage = $stat['present'] / $total;
            if ($coverage >= 0.6) {
                $columns[] = $key;
            }
            if ($this->isIdentifierKey($key)) {
                continue;
            }
            if ($stat['numeric'] / $total >= 0.7) {
                $numericKeys[] = $key;
                continue;
            }
            if ('' === $xCandidate && $coverage >= 0.6 && ($stat['date'] / $total >= 0.6 || $stat['numeric'] / $total < 0.5)) {
                $xCandidate = $key;
                $xIsDate = $stat['date'] / $total >= 0.6;
            }
        }

        if ('' === $xCandidate) {
            foreach ($keyStats as $key => $stat) {
                if ($this->isIdentifierKey($key) || in_array($key, $numericKeys, true)) {
                    continue;
                }
                if ($stat['present'] / $total >= 0.6) {
                    $xCandidate = $key;
                    $xIsDate = $stat['date'] / $total >= 0.6;
                    break;
                }
            }
        }

        $isChart = [] !== $numericKeys && '' !== $xCandidate && ($xIsDate || $total >= 3);

        if (count($numericKeys) > 1) {
            $numericKeys = array_slice($numericKeys, 0, 6);
        }

        return [
            'columns' => $columns,
            'numericKeys' => $numericKeys,
            'xKey' => $isChart ? $xCandidate : '',
            'isChart' => $isChart,
        ];
    }

    private function isNumericValue(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return true;
        }
        if (is_string($value) && is_numeric($value)) {
            return true;
        }

        return false;
    }

    private function isDateLikeKey(string $key): bool
    {
        return 1 === preg_match('/(date|time|day|month|year|jour|mois|annee|année|created|updated|timestamp)/i', $key);
    }

    private function isDateValue(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $value = trim($value);
        if ('' === $value) {
            return false;
        }

        if (preg_match('/^\d{4}-\d{2}(-\d{2})?([T ]\d{2}:\d{2}(:\d{2})?)?/', $value)) {
            return true;
        }
        if (preg_match('#^\d{2}/\d{2}/\d{4}$#', $value)) {
            return true;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function cardProfile(mixed $payload): array
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        if (!is_array($payload)) {
            return ['value'];
        }
        if (array_is_list($payload)) {
            return ['value'];
        }

        $keys = [];
        foreach ($payload as $key => $value) {
            $key = (string) $key;
            if ($this->isIdentifierKey($key)) {
                continue;
            }
            if (is_array($value) && !array_is_list($value)) {
                continue;
            }
            $keys[] = $key;
        }

        if ([] === $keys) {
            $keys = array_map('strval', array_keys($payload));
        }

        return array_slice($keys, 0, 12);
    }

    /**
     * @param list<mixed> $rows
     *
     * @return list<mixed>
     */
    private function limitRows(array $rows, int $max): array
    {
        return array_slice(array_values($rows), 0, $max);
    }
}
