<?php

namespace App\Service\ApiWidget;

/**
 * DTO de sortie sûr : ne contient jamais de secret ni de chiffré.
 */
final class ApiWidgetConfigDto
{
    /**
     * @param array<string, mixed>|null $mapping
     * @param array<string, mixed>|null $override
     */
    public static function fromConfig(
        int $id,
        string $url,
        string $method,
        string $authType,
        ?string $authName,
        string $renderKind,
        string $mappingSource,
        bool $hasSecret,
        string $secretMode,
        ?array $mapping,
        ?array $override,
    ): array {
        return [
            'id' => $id,
            'url' => $url,
            'method' => $method,
            'authType' => $authType,
            'authName' => $authName,
            'renderKind' => $renderKind,
            'mappingSource' => $mappingSource,
            'hasSecret' => $hasSecret,
            'secretMode' => $secretMode,
            'mapping' => $mapping,
            'override' => $override,
        ];
    }

    public static function fromEntity(\App\Entity\ApiWidgetConfig $config): array
    {
        return self::fromConfig(
            (int) $config->getId(),
            $config->getUrl(),
            $config->getMethod(),
            $config->getAuthType(),
            $config->getAuthName(),
            $config->getRenderKind(),
            $config->getMappingSource(),
            $config->hasSecret(),
            $config->getSecretMode(),
            $config->getMapping(),
            $config->getOverride(),
        );
    }
}
