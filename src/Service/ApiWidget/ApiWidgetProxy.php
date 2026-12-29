<?php

namespace App\Service\ApiWidget;

use App\Entity\ApiWidgetConfig;
use App\Entity\User;

/**
 * Orchestre fetch + normalisation et renvoie l'enveloppe unique
 * { status, data, meta, error } consommée par le front.
 */
class ApiWidgetProxy
{
    public function __construct(
        private ApiWidgetFetcher $fetcher,
        private ApiWidgetNormalizer $normalizer,
    ) {
    }

    /**
     * @return array{status: string, data: array<string, mixed>, meta: array<string, mixed>, error: array{code: string, message: string}|null}
     */
    public function fetchAndNormalize(ApiWidgetConfig $config, User $user, array $extra = [], ?string $userSecret = null): array
    {
        $meta = [
            'renderKind' => $config->getRenderKind(),
            'mappingSource' => $config->getMappingSource(),
            'fetchedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'rowCount' => 0,
            'httpStatus' => 0,
        ];

        $result = $this->fetcher->fetch($config, $user, $extra, $userSecret);

        if (!$result['ok']) {
            $meta['httpStatus'] = $result['status'] ?? 0;

            return [
                'status' => 'error',
                'data' => [],
                'meta' => $meta,
                'error' => ['code' => $result['code'], 'message' => $result['message']],
            ];
        }

        $envelope = $this->normalizer->normalize($config, $result['body']);
        $envelope['meta']['httpStatus'] = $result['status'];
        $envelope['meta']['durationMs'] = $result['durationMs'];

        return $envelope;
    }
}
