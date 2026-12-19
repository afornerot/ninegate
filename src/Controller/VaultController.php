<?php

namespace App\Controller;

use App\Entity\Vault;
use App\Form\VaultType;
use App\Repository\VaultEntryRepository;
use App\Repository\VaultFolderRepository;
use App\Repository\VaultRepository;
use App\Service\SlugService;
use App\Voter\VaultVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultController extends AbstractController
{
    private const ROUTE_PREFIX_USER = 'app_user_vault';
    private const ROUTE_PREFIX_ADMIN = 'app_admin_vault';

    public function __construct(
        private EntityManagerInterface $em,
        private VaultRepository $vaultRepository,
        private VaultEntryRepository $vaultEntryRepository,
        private VaultFolderRepository $vaultFolderRepository,
        private SlugService $slugService,
    ) {
    }

    private function getListRoute(bool $isAdmin): string
    {
        return $isAdmin ? self::ROUTE_PREFIX_ADMIN.'_list' : self::ROUTE_PREFIX_USER.'_list';
    }

    #[Route('/user/vault', name: 'app_user_vault_list')]
    #[Route('/admin/vault', name: 'app_admin_vault_list')]
    public function list(?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $user = $this->getUser();

        if ($isAdmin) {
            $vaults = $this->vaultRepository->findAdminManageableVaults();
        } else {
            $vaults = $this->vaultRepository->findAccessibleVaults($user);
        }

        return $this->render('vault/list.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => $isAdmin ? 'Coffres-forts' : 'Mes Coffres-forts',
            'vaults' => $vaults,
            'isAdmin' => $isAdmin,
        ]);
    }

    #[Route('/user/vault/submit', name: 'app_user_vault_submit')]
    #[Route('/admin/vault/submit', name: 'app_admin_vault_submit')]
    public function submit(Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $listRoute = $this->getListRoute($isAdmin);
        $user = $this->getUser();

        $vault = new Vault();
        $form = $this->createForm(VaultType::class, $vault, [
            'isAdmin' => $isAdmin,
            'user' => $user,
            'mode' => 'submit',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $vault->setSlug($this->slugService->generateUniqueSlug($vault->getTitle(), 'Vault'));
            $this->normalizeSharing($form, $vault, $isAdmin, $user);

            $this->em->persist($vault);
            $this->em->flush();

            $this->addFlash('success', 'Coffre-fort créé avec succès');

            return $this->redirectToRoute($listRoute);
        }

        return $this->render('vault/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Création Coffre-fort',
            'form' => $form,
            'routecancel' => $listRoute,
            'vault' => $vault,
            'isAdmin' => $isAdmin,
        ]);
    }

    #[Route('/user/vault/update/{id}', name: 'app_user_vault_update')]
    #[Route('/admin/vault/update/{id}', name: 'app_admin_vault_update')]
    public function update(int $id, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $listRoute = $this->getListRoute($isAdmin);
        $user = $this->getUser();

        $vault = $this->vaultRepository->find($id);
        if (!$vault) {
            return $this->redirectToRoute($listRoute);
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($listRoute);
        }

        $form = $this->createForm(VaultType::class, $vault, [
            'isAdmin' => $isAdmin,
            'user' => $user,
            'mode' => 'update',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newSlug = $this->slugService->generateUniqueSlug($vault->getTitle(), 'Vault', $vault->getId());
            if ($newSlug !== $vault->getSlug()) {
                $vault->setSlug($newSlug);
            }
            $this->normalizeSharing($form, $vault, $isAdmin, $user);
            $this->em->flush();

            $this->addFlash('success', 'Coffre-fort modifié avec succès');

            return $this->redirectToRoute($listRoute);
        }

        return $this->render('vault/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => true,
            'title' => 'Modification Coffre-fort',
            'form' => $form,
            'routecancel' => $listRoute,
            'vault' => $vault,
            'isAdmin' => $isAdmin,
        ]);
    }

    #[Route('/user/vault/delete/{id}', name: 'app_user_vault_delete')]
    #[Route('/admin/vault/delete/{id}', name: 'app_admin_vault_delete')]
    public function delete(int $id, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $listRoute = $this->getListRoute($isAdmin);

        $vault = $this->vaultRepository->find($id);
        if (!$vault) {
            return $this->redirectToRoute($listRoute);
        }

        if (!$this->isGranted(VaultVoter::DELETE, $vault)) {
            return $this->redirectToRoute($listRoute);
        }

        try {
            $this->em->remove($vault);
            $this->em->flush();
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute($listRoute);
    }

    #[Route('/user/vault/view/{slug}', name: 'app_user_vault_view')]
    #[Route('/admin/vault/view/{slug}', name: 'app_admin_vault_view')]
    public function view(string $slug, ?string $_route = null): Response
    {
        $isAdmin = $_route && str_starts_with($_route, 'app_admin');

        $vault = $this->vaultRepository->findOneBy(['slug' => $slug]);
        if (!$vault) {
            throw $this->createNotFoundException('Coffre-fort non trouvé');
        }

        if (!$this->isGranted(VaultVoter::VIEW, $vault)) {
            throw $this->createAccessDeniedException('Accès refusé');
        }

        $prefix = $isAdmin ? self::ROUTE_PREFIX_ADMIN : self::ROUTE_PREFIX_USER;

        $folders = $this->vaultFolderRepository->findByVault($vault);
        $entries = $this->vaultEntryRepository->findByVault($vault);

        return $this->render('vault/view.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => $vault->getTitle(),
            'vault' => $vault,
            'tree' => $this->buildTree($folders, $entries),
            'rootEntries' => array_values(array_filter($entries, fn ($entry) => null === $entry->getFolder())),
            'isAdmin' => $isAdmin,
            'routeentry_submit' => $prefix.'entry_submit',
            'routeentry_update' => $prefix.'entry_update',
            'routeentry_delete' => $prefix.'entry_delete',
            'routereveal' => $prefix.'entry_reveal',
            'routefolder_submit' => $prefix.'folder_submit',
            'routefolder_update' => $prefix.'folder_update',
            'routefolder_delete' => $prefix.'folder_delete',
        ]);
    }

    /**
     * Construit l'arborescence des dossiers (avec leurs entrées directes) à
     * partir de la liste plate des dossiers et des entrées du coffre.
     */
    private function buildTree(array $folders, array $entries): array
    {
        $entriesByFolder = [];
        foreach ($entries as $entry) {
            $folderId = $entry->getFolder()?->getId();
            if (null !== $folderId) {
                $entriesByFolder[$folderId][] = $entry;
            }
        }

        $childrenByParent = [];
        foreach ($folders as $folder) {
            $parentId = $folder->getParent()?->getId();
            $childrenByParent[$parentId ?? 0][] = $folder;
        }

        $build = function (int $parentId) use (&$build, $childrenByParent, $entriesByFolder): array {
            $nodes = [];
            foreach ($childrenByParent[$parentId] ?? [] as $folder) {
                $nodes[] = [
                    'folder' => $folder,
                    'entries' => $entriesByFolder[$folder->getId()] ?? [],
                    'children' => $build($folder->getId()),
                ];
            }

            return $nodes;
        };

        return $build(0);
    }

    private function normalizeSharing(\Symfony\Component\Form\FormInterface $form, Vault $vault, bool $isAdmin, ?object $user): void
    {
        $allUsers = $form->has('allUsers') && $form->get('allUsers')->getData();
        if ($allUsers) {
            $vault->setRoles(['ROLE_ADMIN', 'ROLE_MASTER', 'ROLE_USER']);
            $vault->clearGroups();
            $vault->setUser(null);

            return;
        }

        $vaultType = $form->has('vaultType') ? $form->get('vaultType')->getData() : null;
        if ('personal' === $vaultType) {
            $vault->setUser($isAdmin ? ($form->get('user')->getData() ?: $user) : $user);
        }
        if (null !== $vault->getUser()) {
            $vault->clearGroups();
            $vault->setRoles(null);
        }
    }
}
