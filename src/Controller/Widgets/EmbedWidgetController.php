<?php

namespace App\Controller\Widgets;

use App\Entity\User;
use App\Repository\PageWidgetRepository;
use App\Service\WidgetConfigResolver;
use App\Voter\WidgetVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class EmbedWidgetController extends AbstractController
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private WidgetConfigResolver $widgetConfigResolver,
    ) {
    }

    #[Route('/user/widget/embed/{pageWidgetId}', name: 'app_user_pagewidget_embed')]
    #[Route('/admin/widget/embed/{pageWidgetId}', name: 'app_admin_pagewidget_embed')]
    public function __invoke(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new Response('');
        }

        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);

        $content = $pageWidget->getContent() ?? [];
        $config = $this->widgetConfigResolver->resolve($pageWidget->getWidget(), $content);

        $rawUrl = trim((string) ($config['url'] ?? ''));
        $heightMode = $config['heightMode'] ?? 'auto';

        $url = '' !== $rawUrl ? $this->resolveUrl($rawUrl) : '';
        $reachable = '' !== $url && $this->isReachable($url);

        if (!$reachable && !$canManage) {
            return new Response('');
        }

        return $this->render('widget/embed.html.twig', [
            'pageWidget' => $pageWidget,
            'canManage' => $canManage,
            'isAdmin' => $isAdmin,
            'url' => $url,
            'urlOrigin' => '' !== $url ? $this->extractOrigin($url) : '',
            'heightMode' => 'fixed' === $heightMode ? 'fixed' : 'auto',
            'initialHeight' => $pageWidget->getHeight() ?: 300,
            'reachable' => $reachable,
            'hasUrl' => '' !== $rawUrl,
        ]);
    }

    private function resolveUrl(string $url): string
    {
        if (!$this->isAllowedUrl($url)) {
            return '';
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $url;
        }

        $values = [
            '{userId}' => $user->getId(),
            '{username}' => $user->getUsername(),
            '{email}' => $user->getEmail(),
            '{firstname}' => $user->getFirstname(),
            '{lastname}' => $user->getLastname(),
            '{displayName}' => $user->getDisplayName(),
        ];

        return strtr($url, array_map(
            static fn ($value) => rawurlencode((string) $value),
            $values,
        ));
    }

    private function isAllowedUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && null !== parse_url($url, PHP_URL_HOST);
    }

    private function extractOrigin(string $url): string
    {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return '';
        }

        $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }

    private function isReachable(string $url): bool
    {
        $cache = new FilesystemAdapter('embed', 120, $this->getParameter('kernel.cache_dir'));
        $cacheKey = 'embed_'.md5($url);

        $item = $cache->getItem($cacheKey);
        if ($item->isHit()) {
            return (bool) $item->get();
        }

        try {
            $response = $this->httpClient->request('HEAD', $url, [
                'timeout' => 2,
                'max_duration' => 3,
                'max_redirects' => 3,
            ]);
            $reachable = $response->getStatusCode() < 500;
        } catch (\Throwable) {
            $reachable = false;
        }

        $item->set($reachable);
        $cache->save($item);

        return $reachable;
    }
}
