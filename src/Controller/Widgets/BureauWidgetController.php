<?php

namespace App\Controller\Widgets;

use App\Repository\BookmarkRepository;
use App\Repository\ItemCategoryRepository;
use App\Repository\ItemRepository;
use App\Repository\PageWidgetRepository;
use App\Service\ItemAccessService;
use App\Service\WidgetConfigResolver;
use App\Service\WidgetConfigService;
use App\Voter\WidgetVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class BureauWidgetController extends AbstractController
{
    #[Route('/user/widget/bureau/{pageWidgetId}', name: 'app_user_pagewidget_bureau')]
    #[Route('/admin/widget/bureau/{pageWidgetId}', name: 'app_admin_pagewidget_bureau')]
    public function __invoke(
        int $pageWidgetId,
        PageWidgetRepository $pageWidgetRepository,
        ItemRepository $itemRepository,
        ItemCategoryRepository $itemCategoryRepository,
        BookmarkRepository $bookmarkRepository,
        WidgetConfigService $widgetConfigService,
        WidgetConfigResolver $widgetConfigResolver,
        ItemAccessService $itemAccessService,
        ?string $_route,
    ): Response {
        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new Response('');
        }

        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);
        $user = $this->getUser();

        // Merge defaults with instance config using resolver
        $instanceConfig = $pageWidget->getContent() ?? [];
        $config = $widgetConfigResolver->resolve($pageWidget->getWidget(), $instanceConfig);

        $category = null;
        if (!empty($config['categoryId'])) {
            $category = $itemCategoryRepository->find($config['categoryId']);
        }

        $items = $itemAccessService->findAccessibleItems($user, $category);

        // Separate favorites for virtual category : items favoris + bookmarks personnels (comme le widget favoris)
        $favoriteItems = [];
        if (!empty($config['showFavorites']) && $user) {
            $favoriteIds = array_map(fn($i) => $i->getId(), $user->getItems()->toArray());
            $favoriteItems = array_filter($items, fn($item) => in_array($item->getId(), $favoriteIds));

            $bookmarks = $bookmarkRepository->findBy(['user' => $user], ['title' => 'ASC']);
            foreach ($bookmarks as $bookmark) {
                $bookmark->_isBookmark = true;
            }
            $favoriteItems = array_merge($favoriteItems, $bookmarks);
            usort($favoriteItems, fn($a, $b) => $a->getTitle() <=> $b->getTitle());
        }

        // Get categories that have at least one accessible item
        $itemCategoryIds = array_map(fn($item) => $item->getCategory()?->getId(), $items);
        $itemCategoryIds = array_filter(array_unique($itemCategoryIds));
        $categories = !empty($itemCategoryIds)
            ? $itemCategoryRepository->findBy(['id' => $itemCategoryIds], ['sortOrder' => 'ASC'])
            : [];

        return $this->render('widget/bureau.html.twig', [
            'pageWidget' => $pageWidget,
            'canManage' => $canManage,
            'items' => $items,
            'favoriteItems' => $favoriteItems,
            'config' => $config,
            'categories' => $categories,
            'user' => $user,
            'favoriteIds' => $user ? array_map(fn($i) => $i->getId(), $user->getItems()->toArray()) : [],
        ]);
    }

    #[Route('/user/widget/bureau/favorite/{itemId}', name: 'app_pagewidget_bureau_favorite', methods: ['POST'])]
    public function toggleFavorite(int $itemId, ItemRepository $itemRepository, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Non autorisé'], 403);
        }

        $item = $itemRepository->find($itemId);
        if (!$item) {
            return new JsonResponse(['error' => 'Item introuvable'], 404);
        }

        if ($item->getUsers()->contains($user)) {
            $item->removeUser($user);
            $isFav = false;
        } else {
            $item->addUser($user);
            $isFav = true;
        }

        $em->flush();

        return new JsonResponse(['success' => true, 'isFavorite' => $isFav]);
    }
}
