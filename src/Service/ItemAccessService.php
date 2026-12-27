<?php

namespace App\Service;

use App\Entity\Item;
use App\Entity\ItemCategory;
use App\Entity\User;
use App\Repository\ItemRepository;

/**
 * Résout les items (raccourcis du Bureau) accessibles pour un utilisateur.
 *
 * Un item est accessible à un utilisateur si :
 * - il appartient à l'un des groupes associés à l'item (via user_group) ;
 * - ou l'un de ses rôles figure dans les rôles de l'item (ROLE_VISITOR dans
 *   les rôles de l'item signifiant « tout le monde »).
 */
class ItemAccessService
{
    public function __construct(
        private ItemRepository $itemRepository,
    ) {
    }

    /**
     * @return Item[] items accessibles, triés par catégorie puis par ordre d'item
     */
    public function findAccessibleItems(?User $user, ?ItemCategory $category = null): array
    {
        $groupItems = [];
        if (null !== $user) {
            $groupItems = $this->itemRepository->createQueryBuilder('i')
                ->leftJoin('i.groups', 'g')
                ->leftJoin('g.userGroups', 'ug', 'WITH', 'ug.user = :user')
                ->where('ug.user IS NOT NULL')
                ->setParameter('user', $user)
                ->distinct()
                ->getQuery()
                ->getResult();
        }

        /** @var Item[] $allItems */
        $allItems = $this->itemRepository->createQueryBuilder('i')
            ->orderBy('i.sortOrder', 'ASC')
            ->getQuery()
            ->getResult();

        $userRoles = $user ? $user->getRoles() : ['ROLE_VISITOR'];
        $roleItems = array_filter(
            $allItems,
            fn (Item $item): bool => $this->isAccessibleByRoles($item, $userRoles)
        );

        $itemsById = [];
        foreach (array_merge($groupItems, $roleItems) as $item) {
            if (null !== $category && $item->getCategory() !== $category) {
                continue;
            }
            $itemsById[$item->getId()] = $item;
        }

        $items = array_values($itemsById);

        usort($items, static function (Item $a, Item $b): int {
            $catA = $a->getCategory()?->getSortOrder() ?? 0;
            $catB = $b->getCategory()?->getSortOrder() ?? 0;
            if ($catA !== $catB) {
                return $catA <=> $catB;
            }

            return $a->getSortOrder() <=> $b->getSortOrder();
        });

        return $items;
    }

    /**
     * Items accessibles regroupés par catégorie (seules les catégories
     * contenant au moins un item accessible sont retournées).
     *
     * @return array<int, array{category: ItemCategory, items: Item[]}>
     */
    public function findAccessibleByCategory(?User $user): array
    {
        $groups = [];

        foreach ($this->findAccessibleItems($user) as $item) {
            $category = $item->getCategory();
            if (null === $category || null === $category->getId()) {
                continue;
            }

            $groups[$category->getId()] ??= ['category' => $category, 'items' => []];
            $groups[$category->getId()]['items'][] = $item;
        }

        usort(
            $groups,
            static fn (array $a, array $b): int => $a['category']->getSortOrder() <=> $b['category']->getSortOrder()
        );

        return array_values($groups);
    }

    /**
     * @param string[] $userRoles
     */
    public function isAccessibleByRoles(Item $item, array $userRoles): bool
    {
        $itemRoles = $item->getRoles() ?? [];

        if (in_array('ROLE_VISITOR', $itemRoles, true)) {
            return true;
        }

        return !empty(array_intersect($userRoles, $itemRoles));
    }
}
