<?php

namespace App\Controller\Widgets;

use App\Repository\PageWidgetRepository;
use App\Voter\WidgetVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class RssWidgetController extends AbstractController
{
    #[Route('/user/widget/rss/{pageWidgetId}', name: 'app_user_pagewidget_rss')]
    #[Route('/admin/widget/rss/{pageWidgetId}', name: 'app_admin_pagewidget_rss')]
    public function __invoke(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, \App\Service\WidgetConfigResolver $widgetConfigResolver, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new Response('');
        }

        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);

        $content = $pageWidget->getContent() ?? [];
        $config = $widgetConfigResolver->resolve($pageWidget->getWidget(), $content);

        $feedUrls = $config['feedUrls'] ?? '';
        $maxItems = $config['maxItems'] ?? 10;
        $showDescription = $config['showDescription'] ?? true;
        $showNav = $config['showNav'] ?? true;

        $feedData = $this->fetchAllFeeds($feedUrls, (int) $maxItems, $pageWidget->getId());
        $items = $feedData['items'];
        $feeds = $feedData['feeds'];

        return $this->render('widget/rss.html.twig', [
            'pageWidget' => $pageWidget,
            'canManage' => $canManage,
            'isAdmin' => $isAdmin,
            'feedUrls' => $feedUrls,
            'maxItems' => $maxItems,
            'showDescription' => $showDescription,
            'showNav' => $showNav,
            'items' => $items,
            'feeds' => $feeds,
            'routeSave' => $isAdmin ? 'app_admin_pagewidget_rss_save' : 'app_user_pagewidget_rss_save',
        ]);
    }

    #[Route('/user/widget/rss/save/{pageWidgetId}', name: 'app_user_pagewidget_rss_save')]
    #[Route('/admin/widget/rss/save/{pageWidgetId}', name: 'app_admin_pagewidget_rss_save')]
    public function save(int $pageWidgetId, \Symfony\Component\HttpFoundation\Request $request, PageWidgetRepository $pageWidgetRepository, \Doctrine\ORM\EntityManagerInterface $em): \Symfony\Component\HttpFoundation\JsonResponse
    {
        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new \Symfony\Component\HttpFoundation\JsonResponse(['error' => 'Widget introuvable'], 404);
        }

        if (!$this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget)) {
            return new \Symfony\Component\HttpFoundation\JsonResponse(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);

        $content = $pageWidget->getContent() ?? [];
        $content['feedUrls'] = $data['feedUrls'] ?? $content['feedUrls'] ?? '';
        $content['maxItems'] = $data['maxItems'] ?? $content['maxItems'] ?? 10;
        $content['showDescription'] = $data['showDescription'] ?? $content['showDescription'] ?? true;
        $content['showNav'] = $data['showNav'] ?? $content['showNav'] ?? true;
        $pageWidget->setContent($content);
        $em->flush();

        $cache = new \Symfony\Component\Cache\Adapter\FilesystemAdapter('rss', 3600, $this->getParameter('kernel.cache_dir'));
        $cache->delete('feeds_' . $pageWidgetId . '_' . md5(serialize(array_filter(array_map('trim', explode("\n", $content['feedUrls'] ?? ''))))));

        return new \Symfony\Component\HttpFoundation\JsonResponse(['success' => true]);
    }

    private function fetchAllFeeds(string $feedUrls, int $maxItems, int $pageWidgetId): array
    {
        if (empty($feedUrls)) {
            return ['items' => [], 'feeds' => []];
        }

        $urls = array_filter(array_map('trim', explode("\n", $feedUrls)));
        if (empty($urls)) {
            return ['items' => [], 'feeds' => []];
        }

        $cache = new FilesystemAdapter('rss', 3600, $this->getParameter('kernel.cache_dir'));
        $cacheKey = 'feeds_' . $pageWidgetId . '_' . md5(serialize($urls));

        $cached = $cache->getItem($cacheKey);
        if ($cached->isHit()) {
            return $cached->get();
        }

        $allItems = [];
        $feedNames = [];
        $pageCache = new FilesystemAdapter('rss_page', 3600, $this->getParameter('kernel.cache_dir'));
        foreach ($urls as $url) {
            $feed = $this->fetchFeed($url, $maxItems);
            $title = $feed['title'] ?: parse_url($url, PHP_URL_HOST) ?? $url;
            $feedNames[] = $title;
            foreach ($feed['items'] as &$item) {
                $item['source'] = $title;
                if (empty($item['image']) && empty($item['video']) && !empty($item['link'])) {
                    $media = $this->fetchFallbackMedia($item['link'], $pageCache);
                    $item['video'] = $media['video'];
                    $item['image'] = $media['image'];
                }
            }
            unset($item);
            $allItems = array_merge($allItems, $feed['items']);
        }

        usort($allItems, fn($a, $b) => strtotime($b['pubDate'] ?? '0') - strtotime($a['pubDate'] ?? '0'));

        $cached->set(['items' => $allItems, 'feeds' => $feedNames]);
        $cache->save($cached);

        return ['items' => $allItems, 'feeds' => $feedNames];
    }

    private function fetchFeed(string $url, int $maxItems): array
    {
        try {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'header' => "Accept: application/rss+xml, application/atom+xml, application/xml, text/xml\r\n",
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ],
            ]);

            $xml = @file_get_contents($url, false, $context);
            if ($xml === false) {
                return ['title' => '', 'items' => []];
            }

            $dom = new \DOMDocument();
            $dom->preserveWhiteSpace = false;
            libxml_use_internal_errors(true);
            $dom->loadXML($xml);
            libxml_clear_errors();

            $result = ['title' => '', 'items' => []];

            // RSS 2.0
            $channel = $dom->getElementsByTagName('channel')->item(0);
            if ($channel) {
                $result['title'] = $channel->getElementsByTagName('title')->item(0)?->textContent ?? '';
                $rssItems = $dom->getElementsByTagName('item');
                for ($i = 0; $i < min($rssItems->count(), $maxItems); $i++) {
                    $item = $rssItems->item($i);
                    $result['items'][] = [
                        'title' => $item->getElementsByTagName('title')->item(0)?->textContent ?? '',
                        'link' => $item->getElementsByTagName('link')->item(0)?->textContent ?? '',
                        'description' => $item->getElementsByTagName('description')->item(0)?->textContent ?? '',
                        'pubDate' => $item->getElementsByTagName('pubDate')->item(0)?->textContent ?? '',
                        'image' => $this->extractImage($item),
                        'video' => $this->extractVideo($item),
                    ];
                }
                return $result;
            }

            // Atom
            $feedTag = $dom->getElementsByTagName('feed')->item(0);
            if ($feedTag) {
                $result['title'] = $feedTag->getElementsByTagName('title')->item(0)?->textContent ?? '';
                $entries = $dom->getElementsByTagName('entry');
                for ($i = 0; $i < min($entries->count(), $maxItems); $i++) {
                    $entry = $entries->item($i);
                    $link = '';
                    foreach ($entry->getElementsByTagName('link') as $l) {
                        if ($l->getAttribute('rel') === 'alternate') {
                            $link = $l->getAttribute('href');
                            break;
                        }
                    }
                    $result['items'][] = [
                        'title' => $entry->getElementsByTagName('title')->item(0)?->textContent ?? '',
                        'link' => $link,
                        'description' => $entry->getElementsByTagName('summary')->item(0)?->textContent ?? $entry->getElementsByTagName('content')->item(0)?->textContent ?? '',
                        'pubDate' => $entry->getElementsByTagName('updated')->item(0)?->textContent ?? $entry->getElementsByTagName('published')->item(0)?->textContent ?? '',
                        'image' => $this->extractImage($entry),
                        'video' => $this->extractVideo($entry),
                    ];
                }
                return $result;
            }
        } catch (\Throwable) {
            // Ignore feed parsing errors
        }

        return ['title' => '', 'items' => []];
    }

    private function extractImage(\DOMElement $node): ?string
    {
        // First, try to find image in enclosures (RSS 2.0)
        $enclosures = $node->getElementsByTagName('enclosure');
        foreach ($enclosures as $enclosure) {
            $rel = $enclosure->getAttribute('rel');
            $type = $enclosure->getAttribute('type');
            $url = $enclosure->getAttribute('url');
            if (($rel === 'thumb' || str_starts_with($type, 'image/')) && $url) {
                return $url;
            }
        }

        // Check for media content tags (RSS 2.0 Media RSS extension)
        $mediaContentElements = $node->getElementsByTagName('media:content');
        foreach ($mediaContentElements as $mediaContentElement) {
            $url = $mediaContentElement->getAttribute('url');
            if ($url) {
                return $url;
            }
        }

        // Check for media thumbnail tags (RSS 2.0 Media RSS extension)
        $mediaThumbnailElements = $node->getElementsByTagName('media:thumbnail');
        foreach ($mediaThumbnailElements as $mediaThumbnailElement) {
            $url = $mediaThumbnailElement->getAttribute('url');
            if ($url) {
                return $url;
            }
        }

        // Check for enclosure tags with image types
        $enclosureElements = $node->getElementsByTagName('enclosure');
        foreach ($enclosureElements as $enclosureElement) {
            $url = $enclosureElement->getAttribute('url');
            $type = $enclosureElement->getAttribute('type');
            $rel = $enclosureElement->getAttribute('rel');
            if ($url && (str_starts_with($type, 'image/') || $rel === 'thumb')) {
                return $url;
            }
        }

        // Check description/content for  tags
        $description = $node->getElementsByTagName('description')->item(0)?->textContent ?? '';
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $description, $m)) {
            return $m[1];
        }

        // Check content:encoded for  tags (WordPress RSS feeds)
        $contentEncoded = $node->getElementsByTagName('content:encoded');
        if ($contentEncoded->length > 0) {
            $descriptionHtml = $contentEncoded->item(0)?->textContent ?? '';
            if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $descriptionHtml, $m)) {
                return $m[1];
            }
        }

        // Check for any  tags in the entire document
        $domDocument = $node->ownerDocument;
        if ($domDocument) {
            $imageElements = $domDocument->getElementsByTagName('img');
            foreach ($imageElements as $imageElement) {
                $url = $imageElement->getAttribute('src');
                if ($url) {
                    return $url;
                }
            }
        }

        return null;
    }

    private function fetchFallbackMedia(string $url, FilesystemAdapter $cache): array
    {
        $cacheKey = 'article_media_' . md5($url);
        $cached = $cache->getItem($cacheKey);
        if ($cached->isHit()) {
            $data = $cached->get();
            if (is_array($data)) {
                return $data;
            }
        }

        $result = ['image' => null, 'video' => null];
        try {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'follow_location' => 1,
                    'max_redirects' => 3,
                    'header' => "Accept: text/html,application/xhtml+xml\r\nUser-Agent: Mozilla/5.0 (compatible; ninegate-rss/1.0)\r\n",
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ],
            ]);

            $html = @file_get_contents($url, false, $context);
            if ($html !== false) {
                $videoCandidates = [];

                if (preg_match_all('/<video[^>]*\bsrc=["\']([^"\']+)["\']/i', $html, $m)) {
                    foreach ($m[1] as $src) {
                        $videoCandidates[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }

                if (preg_match_all('/<video[^>]*>(.*?)<\/video>/is', $html, $blocks)) {
                    foreach ($blocks[1] as $block) {
                        if (preg_match_all('/<source[^>]*\bsrc=["\']([^"\']+)["\']/i', $block, $m)) {
                            foreach ($m[1] as $src) {
                                $videoCandidates[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            }
                        }
                    }
                }

                if (preg_match_all('/<meta[^>]+(?:property|name)=["\']og:video(?::url|:secure_url)?["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $m)) {
                    foreach ($m[1] as $src) {
                        $videoCandidates[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }
                if (preg_match_all('/<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']og:video(?::url|:secure_url)?["\']/i', $html, $m)) {
                    foreach ($m[1] as $src) {
                        $videoCandidates[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }

                $videoCandidates = array_values(array_unique(array_filter($videoCandidates)));
                if ([] !== $videoCandidates) {
                    $preferred = $videoCandidates[0];
                    foreach ($videoCandidates as $candidate) {
                        $lower = strtolower($candidate);
                        if (str_contains($lower, '.mp4') && !str_contains($lower, '.av1.mp4')) {
                            $preferred = $candidate;
                            break;
                        }
                    }
                    $result['video'] = $preferred;
                } else {
                    $patterns = [
                        '/<meta[^>]+(?:property|name)=["\']og:image(?::url)?["\'][^>]*content=["\']([^"\']+)["\']/i',
                        '/<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']og:image(?::url)?["\']/i',
                        '/<meta[^>]+(?:property|name)=["\']twitter:image(?::src)?["\'][^>]*content=["\']([^"\']+)["\']/i',
                        '/<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']twitter:image(?::src)?["\']/i',
                    ];
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $html, $m)) {
                            $result['image'] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Ignore article fetch errors
        }

        $cached->set($result);
        $cache->save($cached);

        return $result;
    }

    private function extractVideo(\DOMElement $node): ?string
    {
        $candidates = [];

        foreach ($node->getElementsByTagName('enclosure') as $enclosure) {
            $url = $enclosure->getAttribute('url');
            $type = strtolower($enclosure->getAttribute('type'));
            if ($url && str_starts_with($type, 'video/')) {
                $candidates[] = $url;
            }
        }

        foreach ($node->getElementsByTagName('media:content') as $media) {
            $url = $media->getAttribute('url');
            $type = strtolower($media->getAttribute('type'));
            if ($url && (str_starts_with($type, 'video/') || '' === $type)) {
                $candidates[] = $url;
            }
        }

        if ([] === $candidates) {
            return null;
        }

        $preferred = $candidates[0];
        foreach ($candidates as $candidate) {
            if (str_contains(strtolower($candidate), '.mp4')) {
                $preferred = $candidate;
                break;
            }
        }

        return $preferred;
    }
}