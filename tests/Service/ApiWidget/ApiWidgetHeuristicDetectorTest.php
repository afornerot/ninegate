<?php

namespace App\Tests\Service\ApiWidget;

use App\Service\ApiWidget\ApiWidgetHeuristicDetector;
use PHPUnit\Framework\TestCase;

class ApiWidgetHeuristicDetectorTest extends TestCase
{
    private ApiWidgetHeuristicDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new ApiWidgetHeuristicDetector();
    }

    public function testDetectsChartFromDataArray(): void
    {
        $payload = [
            'data' => [
                ['date' => '2026-01-01', 'total' => 10, 'id' => 1],
                ['date' => '2026-01-02', 'total' => 20, 'id' => 2],
                ['date' => '2026-01-03', 'total' => 30, 'id' => 3],
            ],
        ];

        $result = $this->detector->detect($payload);

        $this->assertSame('chart', $result['renderKind']);
        $this->assertSame('data', $result['mapping']['path']);
        $this->assertSame('date', $result['mapping']['xKey']);
        $this->assertSame(['total'], $result['mapping']['yKeys']);
    }

    public function testDetectsTableWhenNoChartProfile(): void
    {
        $payload = [
            'items' => [
                ['name' => 'Alpha', 'status' => 'ok', 'owner' => 'alice'],
                ['name' => 'Beta', 'status' => 'ko', 'owner' => 'bob'],
            ],
        ];

        $result = $this->detector->detect($payload);

        $this->assertSame('table', $result['renderKind']);
        $this->assertSame('items', $result['mapping']['path']);
        $this->assertContains('name', $result['mapping']['columns']);
    }

    public function testIdentifierKeysAreExcludedFromMetrics(): void
    {
        $payload = [
            'rows' => [
                ['id' => 1, 'uuid' => 'abc', 'sku' => 9, 'code' => 7, 'postal_code' => 75001, 'user_id' => 3, 'userId' => 4, 'total' => 5],
                ['id' => 2, 'uuid' => 'def', 'sku' => 8, 'code' => 6, 'postal_code' => 75002, 'user_id' => 3, 'userId' => 4, 'total' => 6],
            ],
        ];

        $result = $this->detector->detect($payload);

        $this->assertNotContains('id', $result['mapping']['yKeys']);
        $this->assertNotContains('uuid', $result['mapping']['yKeys']);
        $this->assertNotContains('sku', $result['mapping']['yKeys']);
        $this->assertNotContains('postal_code', $result['mapping']['yKeys']);
        $this->assertNotContains('user_id', $result['mapping']['yKeys']);
        $this->assertNotContains('userId', $result['mapping']['yKeys']);
    }

    public function testFallsBackToCardForScalarOrKeyValue(): void
    {
        $scalar = $this->detector->detect(42);
        $this->assertSame('card', $scalar['renderKind']);

        $object = $this->detector->detect(['count' => 3, 'label' => 'Test']);
        $this->assertSame('card', $object['renderKind']);
        $this->assertContains('count', $object['mapping']['kpiFields']);
    }

    public function testRootArrayOfObjectsIsSupported(): void
    {
        $payload = [
            ['name' => 'A', 'value' => 1],
            ['name' => 'B', 'value' => 2],
            ['name' => 'C', 'value' => 3],
        ];

        $result = $this->detector->detect($payload);

        $this->assertSame('chart', $result['renderKind']);
        $this->assertSame('@', $result['mapping']['path']);
    }
}
