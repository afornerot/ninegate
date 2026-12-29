<?php

namespace App\Tests\Service\ApiWidget;

use App\Entity\ApiWidgetConfig;
use App\Service\ApiWidget\ApiWidgetHeuristicDetector;
use App\Service\ApiWidget\ApiWidgetNormalizer;
use PHPUnit\Framework\TestCase;

class ApiWidgetNormalizerTest extends TestCase
{
    private ApiWidgetNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new ApiWidgetNormalizer(new ApiWidgetHeuristicDetector());
    }

    private function config(string $renderKind, ?array $mapping = null, string $source = 'saved'): ApiWidgetConfig
    {
        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');
        $config->setRenderKind($renderKind);
        $config->setMapping($mapping);
        $config->setMappingSource($source);

        return $config;
    }

    public function testAppliesSavedChartMapping(): void
    {
        $config = $this->config('chart', [
            'path' => 'data',
            'xKey' => 'day',
            'yKeys' => ['visits', 'signups'],
        ]);

        $envelope = $this->normalizer->normalize($config, json_encode([
            'data' => [
                ['day' => '2026-01-01', 'visits' => 10, 'signups' => 2],
                ['day' => '2026-01-02', 'visits' => 20, 'signups' => 3],
            ],
        ]));

        $this->assertSame('ok', $envelope['status']);
        $this->assertSame('chart', $envelope['meta']['renderKind']);
        $this->assertSame('saved', $envelope['meta']['mappingSource']);
        $this->assertSame(['2026-01-01', '2026-01-02'], $envelope['data']['labels']);
        $this->assertCount(2, $envelope['data']['datasets']);
        $this->assertSame('line', $envelope['data']['chartType']);
    }

    public function testReportsPathNotFound(): void
    {
        $config = $this->config('table', [
            'path' => 'missing.path',
            'columns' => ['name'],
        ]);

        $envelope = $this->normalizer->normalize($config, json_encode(['data' => [['name' => 'x']]]));

        $this->assertSame('error', $envelope['status']);
        $this->assertSame('path_not_found', $envelope['error']['code']);
    }

    public function testReportsInvalidJson(): void
    {
        $config = $this->config('card');

        $envelope = $this->normalizer->normalize($config, '<html>not json</html>');

        $this->assertSame('error', $envelope['status']);
        $this->assertSame('invalid_json', $envelope['error']['code']);
    }

    public function testNormalizesTableWithLimit(): void
    {
        $config = $this->config('table', ['path' => 'rows', 'columns' => ['name']]);
        $config->setOverride(['limit' => 2]);

        $rows = [];
        for ($i = 0; $i < 5; ++$i) {
            $rows[] = ['name' => 'row-'.$i];
        }

        $envelope = $this->normalizer->normalize($config, json_encode(['rows' => $rows]));

        $this->assertSame('ok', $envelope['status']);
        $this->assertCount(2, $envelope['data']['rows']);
        $this->assertSame(5, $envelope['data']['total']);
    }

    public function testNormalizesCardKpiFields(): void
    {
        $config = $this->config('card', ['kpiFields' => ['total', 'errors']]);

        $envelope = $this->normalizer->normalize($config, json_encode(['total' => 12, 'errors' => 1, 'extra' => 'x']));

        $this->assertSame('ok', $envelope['status']);
        $labels = array_column($envelope['data']['items'], 'label');
        $this->assertSame(['total', 'errors'], $labels);
    }

    public function testCardExpandsNestedObjectsIntoIndividualKpis(): void
    {
        $config = $this->config('card', ['kpiFields' => ['base', 'rates']]);

        $envelope = $this->normalizer->normalize($config, json_encode([
            'base' => 'EUR',
            'rates' => ['USD' => 1.0662, 'GBP' => 0.83415],
        ]));

        $this->assertSame('ok', $envelope['status']);
        $labels = array_column($envelope['data']['items'], 'label');
        $this->assertSame(['base', 'USD', 'GBP'], $labels);
    }

    public function testFallsBackToHeuristicWithoutMapping(): void
    {
        $config = $this->config('card', null, 'heuristic');

        $envelope = $this->normalizer->normalize($config, json_encode([
            'results' => [
                ['category' => 'A', 'amount' => 1],
                ['category' => 'B', 'amount' => 2],
                ['category' => 'C', 'amount' => 3],
            ],
        ]));

        $this->assertSame('ok', $envelope['status']);
        $this->assertSame('heuristic', $envelope['meta']['mappingSource']);
        $this->assertSame('chart', $envelope['meta']['renderKind']);
    }
}
