<?php

namespace App\Controller\Widgets;

use App\Entity\ApiWidgetUserSecret;
use App\Entity\PageWidget;
use App\Entity\User;
use App\Repository\ApiWidgetConfigRepository;
use App\Repository\ApiWidgetUserSecretRepository;
use App\Repository\PageWidgetRepository;
use App\Service\ApiWidget\ApiWidgetConfigDto;
use App\Service\ApiWidget\ApiWidgetFetcher;
use App\Service\ApiWidget\ApiWidgetHeuristicDetector;
use App\Service\ApiWidget\ApiWidgetNormalizer;
use App\Service\ApiWidget\ApiWidgetProxy;
use App\Voter\PageVoter;
use App\Voter\WidgetVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ApiWidgetController extends AbstractController
{
    public function __construct(
        private ApiWidgetConfigRepository $configRepository,
        private ApiWidgetProxy $proxy,
        private ApiWidgetFetcher $fetcher,
        private ApiWidgetNormalizer $normalizer,
        private ApiWidgetHeuristicDetector $detector,
        private \App\Service\ApiWidget\ApiWidgetMappingHelper $mappingHelper,
        private \App\Service\VaultCipher $vaultCipher,
        private \App\Repository\WidgetRepository $widgetRepository,
        private ApiWidgetUserSecretRepository $userSecretRepository,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/user/widget/api/{pageWidgetId}', name: 'app_user_pagewidget_api', requirements: ['pageWidgetId' => '\d+'])]
    #[Route('/admin/widget/api/{pageWidgetId}', name: 'app_admin_pagewidget_api', requirements: ['pageWidgetId' => '\d+'])]
    public function __invoke(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, ?string $_route): Response
    {
        $isAdmin = str_starts_with((string) $_route, 'app_admin');

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget || !$pageWidget->getWidget()) {
            return new Response('');
        }

        $config = $this->resolveConfig($pageWidget);
        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);

        if (!$config) {
            if (!$canManage) {
                return new Response('');
            }

            return $this->render('widget/api.html.twig', [
                'pageWidget' => $pageWidget,
                'config' => null,
                'canManage' => true,
                'isAdmin' => $isAdmin,
                'fetchUrl' => null,
            ]);
        }

        $isUserSecretMode = !$config->usesSharedSecret();
        $secretUrl = $isUserSecretMode ? $this->generateUrl('app_widget_api_secret', [
            'pageWidgetId' => $pageWidget->getId(),
            'return' => $this->generateUrl($isAdmin ? 'app_admin_page_view' : 'app_page_view', [
                'slug' => $pageWidget->getPage()?->getSlug(),
            ]),
        ]) : null;

        if ($isUserSecretMode) {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return new Response('');
            }

            $userSecret = $this->userSecretRepository->findOneByConfigAndUser($config, $user);
            if (!$userSecret) {
                return $this->render('widget/api.html.twig', [
                    'pageWidget' => $pageWidget,
                    'config' => ApiWidgetConfigDto::fromEntity($config),
                    'canManage' => $canManage,
                    'isAdmin' => $isAdmin,
                    'fetchUrl' => null,
                    'missingSecret' => true,
                    'isUserSecretMode' => true,
                    'secretUrl' => $secretUrl,
                    'editUrl' => $secretUrl,
                ]);
            }
        }

        return $this->render('widget/api.html.twig', [
            'pageWidget' => $pageWidget,
            'config' => ApiWidgetConfigDto::fromEntity($config),
            'canManage' => $canManage,
            'isAdmin' => $isAdmin,
            'fetchUrl' => $this->generateUrl('app_widget_api_fetch', ['pageWidgetId' => $pageWidget->getId()]),
            'isUserSecretMode' => $isUserSecretMode,
            'secretUrl' => $secretUrl,
        ]);
    }

    #[Route('/widget/api/{pageWidgetId}/fetch', name: 'app_widget_api_fetch', methods: ['GET'], requirements: ['pageWidgetId' => '\d+'])]
    public function fetch(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, Request $request): JsonResponse
    {
        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget || !$pageWidget->getWidget()) {
            return new JsonResponse($this->errorEnvelope('not_found', 'Widget introuvable.'), Response::HTTP_NOT_FOUND);
        }

        $page = $pageWidget->getPage();
        if (!$page || !$this->isGranted(PageVoter::VIEW, $page)) {
            return new JsonResponse($this->errorEnvelope('forbidden', 'Accès refusé.'), Response::HTTP_FORBIDDEN);
        }

        $config = $this->resolveConfig($pageWidget);

        if (!$config) {
            return new JsonResponse($this->errorEnvelope('not_configured', 'Widget API non configuré.'), Response::HTTP_BAD_REQUEST);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse($this->errorEnvelope('forbidden', 'Session requise.'), Response::HTTP_FORBIDDEN);
        }

        $userSecret = null;
        if (!$config->usesSharedSecret()) {
            $entry = $this->userSecretRepository->findOneByConfigAndUser($config, $user);
            if (!$entry) {
                return new JsonResponse($this->errorEnvelope('secret_required', 'Renseignez votre secret API pour ce widget.'), Response::HTTP_BAD_REQUEST);
            }
            try {
                $userSecret = $this->vaultCipher->decrypt($entry->getSecretEncrypted());
            } catch (\Throwable) {
                return new JsonResponse($this->errorEnvelope('secret_unreadable', 'Secret utilisateur illisible.'), Response::HTTP_BAD_REQUEST);
            }
        }

        $envelope = $this->proxy->fetchAndNormalize($config, $user, [
            'pageId' => $page->getId(),
            'pageWidgetId' => $pageWidget->getId(),
        ], $userSecret);

        return new JsonResponse($envelope);
    }

    #[Route('/widget/api/{pageWidgetId}/secret', name: 'app_widget_api_secret', methods: ['GET', 'POST'], requirements: ['pageWidgetId' => '\d+'])]
    public function secret(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget || !$pageWidget->getWidget()) {
            throw $this->createNotFoundException('Widget introuvable.');
        }

        $page = $pageWidget->getPage();
        if (!$page || !$this->isGranted(PageVoter::VIEW, $page)) {
            throw $this->createAccessDeniedException('Accès refusé.');
        }

        $config = $this->resolveConfig($pageWidget);
        if (!$config || $config->usesSharedSecret()) {
            throw $this->createNotFoundException('Ce widget n\'utilise pas de secret utilisateur.');
        }

        $entry = $this->userSecretRepository->findOneByConfigAndUser($config, $user);
        $saved = false;
        $error = null;

        $returnParam = $request->isMethod('POST')
            ? (string) $request->request->get('return', '')
            : $request->query->getString('return');
        $returnUrl = $this->sanitizeReturn($returnParam, $request)
            ?? $this->sanitizeReturn((string) $request->headers->get('referer', ''), $request)
            ?? $this->generateUrl('app_page_view', ['slug' => $page->getSlug()]);

        // Referer equal to the secret page itself is not a valid return target.
        if ($returnUrl === $request->getRequestUri()) {
            $returnUrl = $this->generateUrl('app_page_view', ['slug' => $page->getSlug()]);
        }

        if ($request->isMethod('POST')) {
            $secret = trim((string) $request->request->get('secret', ''));
            $clear = $request->request->getBoolean('clearSecret');

            if ($clear) {
                if ($entry) {
                    $this->em->remove($entry);
                    $this->em->flush();
                }
                $this->addFlash('success', 'Secret supprimé.');

                return $this->redirect($returnUrl);
            }

            if ('' === $secret) {
                $error = 'Le secret ne peut pas être vide.';
            } else {
                if (!$entry) {
                    $entry = new ApiWidgetUserSecret();
                    $entry->setConfig($config);
                    $entry->setUser($user);
                    $this->em->persist($entry);
                }
                $entry->setSecretEncrypted($this->vaultCipher->encrypt($secret));
                $entry->setSecretKeyVersion($this->vaultCipher->getActiveVersion());
                $entry->touch();
                $this->em->flush();
                $saved = true;
                $this->addFlash('success', 'Secret enregistré.');

                return $this->redirect($returnUrl);
            }
        }

        return $this->render('widget/api_secret.html.twig', [
            'pageWidget' => $pageWidget,
            'hasSecret' => null !== $entry,
            'saved' => $saved,
            'error' => $error,
            'title' => $pageWidget->getTitle() ?: $pageWidget->getWidget()->getTitle(),
            'returnUrl' => $returnUrl,
            'backUrl' => $returnUrl,
        ]);
    }

    /**
     * Aperçu + détection heuristique pour l'écran d'administration.
     */
    #[Route('/admin/widget/api/preview', name: 'app_admin_widget_api_preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['error' => 'Accès refusé.'], Response::HTTP_FORBIDDEN);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Session requise.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            $data = $request->request->all();
        }

        $config = new \App\Entity\ApiWidgetConfig();
        $config->setUrl(trim((string) ($data['url'] ?? '')));
        $config->setMethod(in_array($data['method'] ?? 'GET', ['GET', 'POST'], true) ? $data['method'] : 'GET');
        $config->setAuthType(in_array($data['authType'] ?? 'none', \App\Entity\ApiWidgetConfig::AUTH_TYPES, true) ? $data['authType'] : 'none');
        $config->setAuthName(($data['authName'] ?? '') !== '' ? (string) $data['authName'] : null);
        $config->setAuthUsername(($data['authUsername'] ?? '') !== '' ? (string) $data['authUsername'] : null);
        $config->setBodyFormat('form' === ($data['bodyFormat'] ?? 'json') ? 'form' : 'json');
        $config->setRenderKind(in_array($data['renderKind'] ?? 'card', \App\Entity\ApiWidgetConfig::RENDER_KINDS, true) ? $data['renderKind'] : 'card');
        $config->setHeadersTemplate($this->decodeTemplate($data['headersTemplate'] ?? null));
        $config->setParamsTemplate($this->decodeTemplate($data['paramsTemplate'] ?? null));
        $config->setBodyTemplate($this->decodeTemplate($data['bodyTemplate'] ?? null));

        $secretMode = in_array($data['secretMode'] ?? 'shared', \App\Entity\ApiWidgetConfig::SECRET_MODES, true) ? $data['secretMode'] : 'shared';
        $config->setSecretMode($secretMode);

        $secret = trim((string) ($data['secret'] ?? ''));
        $previewUserSecret = null;
        if ('user' === $secretMode) {
            $previewUserSecret = '' !== $secret ? $secret : null;
        } elseif ('' !== $secret) {
            $config->setSecretEncrypted($this->vaultCipher->encrypt($secret));
            $config->setSecretKeyVersion($this->vaultCipher->getActiveVersion());
        } else {
            $widgetId = (int) ($data['widgetId'] ?? 0);
            if ($widgetId > 0 && null !== ($widget = $this->widgetRepository->find($widgetId))) {
                $existing = $this->configRepository->findOneByWidget($widget);
                if ($existing && $existing->hasSecret()) {
                    $config->setSecretEncrypted($existing->getSecretEncrypted());
                    $config->setSecretKeyVersion($existing->getSecretKeyVersion());
                }
            }
        }

        $mapping = $this->decodeTemplate($data['mapping'] ?? null);
        if (null !== $mapping && [] !== $mapping) {
            $config->setMapping($mapping);
            $config->setMappingSource('saved');
        } else {
            $config->setMapping(null);
            $config->setMappingSource('heuristic');
        }

        $override = $this->decodeTemplate($data['override'] ?? null) ?? [];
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
        if ([] !== $override) {
            $config->setOverride($override);
        }

        $result = $this->fetcher->fetch($config, $user, [
            'pageId' => 0,
            'pageWidgetId' => 0,
        ], $previewUserSecret);

        if (!$result['ok']) {
            return new JsonResponse([
                'status' => 'error',
                'data' => [],
                'meta' => ['httpStatus' => $result['status'] ?? 0],
                'error' => ['code' => $result['code'], 'message' => $result['message']],
            ]);
        }

        $payload = json_decode($result['body'], true);
        $detection = $this->detector->detect($payload);
        $normalized = $this->normalizer->normalize($config, $result['body']);

        return new JsonResponse([
            'status' => $normalized['status'],
            'data' => $normalized['data'],
            'meta' => array_merge($normalized['meta'], ['httpStatus' => $result['status'], 'durationMs' => $result['durationMs']]),
            'error' => $normalized['error'],
            'detection' => [
                'renderKind' => $detection['renderKind'],
                'mapping' => $detection['mapping'],
                'rowCount' => $detection['rowCount'],
                'columns' => $detection['columns'],
                'notes' => $detection['notes'],
            ],
            'sample' => $this->samplePayload($payload),
        ]);
    }

    private function sanitizeReturn(string $return, Request $request): ?string
    {
        $return = trim($return);
        if ('' === $return) {
            return null;
        }

        if (str_starts_with($return, '/') && !str_starts_with($return, '//')) {
            return $return;
        }

        $parts = parse_url($return);
        if (false === $parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        if (strtolower($parts['host']) !== strtolower($request->getHost())) {
            return null;
        }

        return $return;
    }

    private function resolveConfig(PageWidget $pageWidget): ?\App\Entity\ApiWidgetConfig
    {
        $widget = $pageWidget->getWidget();
        if (!$widget) {
            return null;
        }

        $def = $widget->getDefinition();

        return $this->configRepository->findOneByWidget($widget)
            ?? $this->configRepository->findOneByWidget($def);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeTemplate(mixed $value): ?array
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function samplePayload(mixed $payload): mixed
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (null === $decoded && JSON_ERROR_NONE === json_last_error()) {
                $payload = $decoded;
            }
        }
        if (!is_array($payload)) {
            return is_scalar($payload) ? mb_substr((string) $payload, 0, 500) : null;
        }

        $rows = $this->detector->extractRows($payload);
        if ([] !== $rows) {
            return array_slice($rows, 0, 5);
        }

        $encoded = json_encode($payload, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        if (false === $encoded) {
            return null;
        }

        return mb_substr($encoded, 0, 2000);
    }

    /**
     * @return array{status: string, data: array<string, mixed>, meta: array<string, mixed>, error: array{code: string, message: string}}
     */
    private function errorEnvelope(string $code, string $message): array
    {
        return [
            'status' => 'error',
            'data' => [],
            'meta' => ['renderKind' => 'card', 'fetchedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'rowCount' => 0, 'httpStatus' => 0],
            'error' => ['code' => $code, 'message' => $message],
        ];
    }
}
