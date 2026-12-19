<?php

namespace App\Controller;

use App\Entity\Vault;
use App\Entity\VaultFolder;
use App\Form\VaultFolderType;
use App\Repository\VaultFolderRepository;
use App\Repository\VaultRepository;
use App\Voter\VaultVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultFolderController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private VaultRepository $vaultRepository,
        private VaultFolderRepository $vaultFolderRepository,
    ) {
    }

    private function vaultRoute(bool $isAdmin): string
    {
        return $isAdmin ? 'app_admin_vault_view' : 'app_user_vault_view';
    }

    private function listRoute(bool $isAdmin): string
    {
        return $isAdmin ? 'app_admin_vault_list' : 'app_user_vault_list';
    }

    #[Route('/user/vault/folder/submit/{vaultId}', name: 'app_user_vaultfolder_submit')]
    #[Route('/admin/vault/folder/submit/{vaultId}', name: 'app_admin_vaultfolder_submit')]
    public function submit(int $vaultId, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($this->listRoute($isAdmin));
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        $folder = new VaultFolder();
        $folder->setVault($vault);

        $parentId = $request->query->getInt('parent');
        if ($parentId > 0) {
            $parent = $this->vaultFolderRepository->find($parentId);
            if ($parent && $parent->getVault()?->getId() === $vaultId) {
                $folder->setParent($parent);
            }
        }

        $form = $this->createForm(VaultFolderType::class, $folder, [
            'vault' => $vault,
            'excludeIds' => [],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->validateParent($folder, $vaultId);

            $this->em->persist($folder);
            $this->em->flush();

            $this->addFlash('success', 'Dossier créé avec succès');

            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        return $this->render('vault/folder/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Nouveau dossier',
            'form' => $form,
            'vault' => $vault,
            'folder' => $folder,
            'isAdmin' => $isAdmin,
            'routecancel' => $this->vaultRoute($isAdmin),
        ]);
    }

    #[Route('/user/vault/folder/update/{vaultId}/{id}', name: 'app_user_vaultfolder_update')]
    #[Route('/admin/vault/folder/update/{vaultId}/{id}', name: 'app_admin_vaultfolder_update')]
    public function update(int $vaultId, int $id, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($this->listRoute($isAdmin));
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        $folder = $this->vaultFolderRepository->find($id);
        if (!$folder || $folder->getVault()?->getId() !== $vaultId) {
            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        $excludeIds = $this->collectFolderAndDescendantIds($folder);

        $form = $this->createForm(VaultFolderType::class, $folder, [
            'vault' => $vault,
            'excludeIds' => $excludeIds,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->validateParent($folder, $vaultId);

            $this->em->flush();

            $this->addFlash('success', 'Dossier modifié avec succès');

            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        return $this->render('vault/folder/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Modifier le dossier',
            'form' => $form,
            'vault' => $vault,
            'folder' => $folder,
            'isAdmin' => $isAdmin,
            'routecancel' => $this->vaultRoute($isAdmin),
        ]);
    }

    #[Route('/user/vault/folder/delete/{vaultId}/{id}', name: 'app_user_vaultfolder_delete')]
    #[Route('/admin/vault/folder/delete/{vaultId}/{id}', name: 'app_admin_vaultfolder_delete')]
    public function delete(int $vaultId, int $id, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($this->listRoute($isAdmin));
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
        }

        $folder = $this->vaultFolderRepository->find($id);
        if ($folder && $folder->getVault()?->getId() === $vaultId) {
            // Les sous-dossiers et entrées remontent au parent du dossier supprimé
            $parent = $folder->getParent();
            foreach ($folder->getChildren() as $child) {
                $child->setParent($parent);
            }
            foreach ($folder->getEntries() as $entry) {
                $entry->setFolder($parent);
            }
            $this->em->remove($folder);
            $this->em->flush();
            $this->addFlash('success', 'Dossier supprimé');
        }

        return $this->redirectToRoute($this->vaultRoute($isAdmin), ['slug' => $vault->getSlug()]);
    }

    private function validateParent(VaultFolder $folder, int $vaultId): void
    {
        $parent = $folder->getParent();
        if (null === $parent) {
            return;
        }

        if ($parent->getVault()?->getId() !== $vaultId || in_array($parent->getId(), $this->collectFolderAndDescendantIds($folder), true)) {
            $folder->setParent(null);
        }
    }

    /**
     * @return int[]
     */
    private function collectFolderAndDescendantIds(VaultFolder $folder): array
    {
        $ids = [];
        $stack = [$folder];

        while ($stack) {
            $current = array_pop($stack);
            if (null === $current || in_array($current->getId(), $ids, true)) {
                continue;
            }
            $ids[] = $current->getId();
            foreach ($current->getChildren() as $child) {
                $stack[] = $child;
            }
        }

        return $ids;
    }
}
