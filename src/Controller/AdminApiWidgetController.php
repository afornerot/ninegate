<?php

namespace App\Controller;

use App\Entity\ApiWidgetConfig;
use App\Repository\ApiWidgetConfigRepository;
use App\Repository\WidgetRepository;
use App\Service\ApiWidget\ApiWidgetMappingHelper;
use App\Service\VaultCipher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AdminApiWidgetController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private WidgetRepository $widgetRepository,
        private ApiWidgetConfigRepository $configRepository,
        private ApiWidgetMappingHelper $mappingHelper,
        private VaultCipher $vaultCipher,
    ) {
    }

    #[Route('/admin/widget/api/{id}/edit', name: 'app_admin_widget_api_edit', requirements: ['id' => '\d+'])]
    public function edit(int $id, Request $request): Response
    {
        $widget = $this->widgetRepository->find($id);
        if (!$widget) {
            throw $this->createNotFoundException('Widget introuvable');
        }

        if ($widget->isTemplate() || 'pagewidget_api' !== $widget->getRoute()) {
            return $this->redirectToRoute('app_admin_widget_list');
        }

        $config = $this->configRepository->findOneByWidget($widget);
        $isNew = null === $config;
        if (null === $config) {
            $config = new ApiWidgetConfig();
            $config->setWidget($widget);
        }

        if ($request->isMethod('POST')) {
            $data = json_decode($request->getContent(), true);
            if (!is_array($data)) {
                $data = $request->request->all();
            }

            try {
                $this->applyPayload($config, $data);
                if ($isNew) {
                    $this->em->persist($config);
                }
                $config->touch();
                $this->em->flush();
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->render('widget/api_edit.html.twig', [
                    'usemenu' => true,
                    'usesidebar' => true,
                    'title' => 'Configuration API — '.$widget->getTitle(),
                    'widget' => $widget,
                    'config' => $config,
                    'previewUrl' => $this->generateUrl('app_admin_widget_api_preview'),
                    'saveUrl' => $this->generateUrl('app_admin_widget_api_edit', ['id' => $widget->getId()]),
                    'backUrl' => $this->generateUrl('app_admin_widget_list'),
                ]);
            }

            $this->addFlash('success', 'Configuration API enregistrée.');

            return $this->redirectToRoute('app_admin_widget_api_edit', ['id' => $widget->getId()]);
        }

        return $this->render('widget/api_edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Configuration API — '.$widget->getTitle(),
            'widget' => $widget,
            'config' => $config,
            'previewUrl' => $this->generateUrl('app_admin_widget_api_preview'),
            'saveUrl' => $this->generateUrl('app_admin_widget_api_edit', ['id' => $widget->getId()]),
            'backUrl' => $this->generateUrl('app_admin_widget_list'),
        ]);
    }

    #[Route('/admin/widget/api/{id}/delete-config', name: 'app_admin_widget_api_delete_config', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteConfig(int $id): JsonResponse
    {
        $widget = $this->widgetRepository->find($id);
        if (!$widget) {
            return new JsonResponse(['error' => 'Widget introuvable'], 404);
        }
        $config = $this->configRepository->findOneByWidget($widget);
        if ($config) {
            $this->em->remove($config);
            $this->em->flush();
        }

        return new JsonResponse(['success' => true]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyPayload(ApiWidgetConfig $config, array $data): void
    {
        $url = trim((string) ($data['url'] ?? ''));
        if ('' !== $url && !preg_match('#^https?://#i', $url)) {
            throw new \InvalidArgumentException('L\'URL doit commencer par http:// ou https://.');
        }
        $config->setUrl($url);

        $method = strtoupper(trim((string) ($data['method'] ?? 'GET')));
        if (!in_array($method, ApiWidgetConfig::METHODS, true)) {
            throw new \InvalidArgumentException('Méthode HTTP invalide.');
        }
        $config->setMethod($method);

        $authType = (string) ($data['authType'] ?? 'none');
        if (!in_array($authType, ApiWidgetConfig::AUTH_TYPES, true)) {
            throw new \InvalidArgumentException('Type d\'authentification invalide.');
        }
        $config->setAuthType($authType);

        $authName = trim((string) ($data['authName'] ?? ''));
        $config->setAuthName('' !== $authName ? $authName : null);

        $authUsername = trim((string) ($data['authUsername'] ?? ''));
        $config->setAuthUsername('' !== $authUsername ? $authUsername : null);

        $bodyFormat = 'form' === ($data['bodyFormat'] ?? 'json') ? 'form' : 'json';
        $config->setBodyFormat($bodyFormat);

        $renderKind = (string) ($data['renderKind'] ?? 'card');
        if (!in_array($renderKind, ApiWidgetConfig::RENDER_KINDS, true)) {
            throw new \InvalidArgumentException('Type de rendu invalide.');
        }
        $config->setRenderKind($renderKind);

        $headers = $this->decodeJsonColumn($data['headersTemplate'] ?? null, 'En-têtes');
        $config->setHeadersTemplate($headers);

        $params = $this->decodeJsonColumn($data['paramsTemplate'] ?? null, 'Paramètres');
        $config->setParamsTemplate($params);

        $body = $this->decodeJsonColumn($data['bodyTemplate'] ?? null, 'Corps');
        $config->setBodyTemplate($body);

        $mapping = $this->decodeJsonColumn($data['mapping'] ?? null, 'Mapping');
        if (null !== $mapping) {
            $config->setMapping($this->mappingHelper->normalizeMapping($mapping));
            $config->setMappingSource('saved');
        } else {
            $config->setMapping(null);
            $config->setMappingSource('heuristic');
        }

        $override = $this->decodeJsonColumn($data['override'] ?? null, 'Surcharges') ?? [];
        $chartType = trim((string) ($data['chartType'] ?? ''));
        if ('' !== $chartType && 'auto' !== $chartType) {
            $override['chartType'] = $chartType;
        } else {
            unset($override['chartType']);
        }
        $rawCardColors = $data['cardColors'] ?? '';
        $parsedCardColors = null;
        if (is_string($rawCardColors) && str_starts_with(trim($rawCardColors), '{')) {
            $decoded = json_decode($rawCardColors, true);
            if (is_array($decoded) && !array_is_list($decoded)) {
                $parsedCardColors = $decoded;
            }
        } elseif (is_array($rawCardColors) && !array_is_list($rawCardColors)) {
            $parsedCardColors = $rawCardColors;
        }
        if (null !== $parsedCardColors) {
            $override['cardColors'] = $parsedCardColors;
        } else {
            $cardColors = $this->mappingHelper->stringList($rawCardColors);
            if ([] !== $cardColors) {
                $override['cardColors'] = $cardColors;
            } else {
                unset($override['cardColors']);
            }
        }
        $config->setOverride([] !== $override ? $this->mappingHelper->normalizeOverride($override) : null);

        $secretMode = (string) ($data['secretMode'] ?? 'shared');
        if (!in_array($secretMode, ApiWidgetConfig::SECRET_MODES, true)) {
            throw new \InvalidArgumentException('Mode de secret invalide.');
        }
        $config->setSecretMode($secretMode);

        $secret = trim((string) ($data['secret'] ?? ''));
        $clearSecret = (bool) ($data['clearSecret'] ?? false);
        if ($clearSecret) {
            $config->setSecretEncrypted(null);
            $config->setSecretKeyVersion(null);
        } elseif ('' !== $secret) {
            $config->setSecretEncrypted($this->vaultCipher->encrypt($secret));
            $config->setSecretKeyVersion($this->vaultCipher->getActiveVersion());
        }

        if ('shared' === $secretMode && in_array($authType, ['bearer', 'api_key_header', 'api_key_query', 'basic'], true) && !$config->hasSecret()) {
            throw new \InvalidArgumentException('Un secret est requis pour ce type d\'authentification en mode partagé.');
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonColumn(mixed $value, string $label): ?array
    {
        if (null === $value || '' === $value || (is_string($value) && '' === trim($value))) {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }

        try {
            return $this->mappingHelper->decodeJsonObject((string) $value);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException(sprintf('%s : JSON invalide.', $label));
        }
    }
}
