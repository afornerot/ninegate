<?php

namespace App\Service;

use App\Repository\BlogArticleRepository;
use App\Repository\BlogRepository;
use App\Repository\CalendarEventRepository;
use App\Repository\CalendarRepository;
use App\Repository\GroupRepository;
use App\Repository\PageRepository;
use App\Repository\VaultRepository;
use Symfony\Component\String\Slugger\SluggerInterface;

class SlugService
{
    public function __construct(
        private SluggerInterface $slugger,
        private PageRepository $pageRepository,
        private BlogRepository $blogRepository,
        private BlogArticleRepository $blogArticleRepository,
        private CalendarRepository $calendarRepository,
        private CalendarEventRepository $calendarEventRepository,
        private GroupRepository $groupRepository,
        private VaultRepository $vaultRepository,
    ) {
    }

    public function generateUniqueSlug(string $title, string $entityClass, ?int $excludeId = null): string
    {
        $baseSlug = $this->slugger->slug($title)->lower();
        $slug = $baseSlug;
        $counter = 1;

        while ($this->slugExists($slug, $entityClass, $excludeId)) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    private function slugExists(string $slug, string $entityClass, ?int $excludeId): bool
    {
        $entity = match ($entityClass) {
            'Page' => $this->pageRepository->findOneBy(['slug' => $slug]),
            'Blog' => $this->blogRepository->findOneBy(['slug' => $slug]),
            'BlogArticle' => $this->blogArticleRepository->findOneBy(['slug' => $slug]),
            'Calendar' => $this->calendarRepository->findOneBy(['slug' => $slug]),
            'CalendarEvent' => $this->calendarEventRepository->findOneBy(['slug' => $slug]),
            'Group' => $this->groupRepository->findOneBy(['slug' => $slug]),
            'Vault' => $this->vaultRepository->findOneBy(['slug' => $slug]),
            default => null,
        };

        if (!$entity) {
            return false;
        }

        if ($excludeId && method_exists($entity, 'getId') && $entity->getId() === $excludeId) {
            return false;
        }

        return true;
    }
}
