<?php

namespace App\Controller;

use App\Entity\VaultEntry;
use App\Form\VaultEntryType;
use App\Repository\VaultEntryRepository;
use App\Repository\VaultFolderRepository;
use App\Repository\VaultRepository;
use App\Service\VaultCipher;
use App\Voter\VaultVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultEntryController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private VaultRepository $vaultRepository,
        private VaultEntryRepository $vaultEntryRepository,
        private VaultFolderRepository $vaultFolderRepository,
        private VaultCipher $vaultCipher,
    ) {
    }

    #[Route('/user/vault/entry/submit/{vaultId}', name: 'app_user_vaultentry_submit')]
    #[Route('/admin/vault/entry/submit/{vaultId}', name: 'app_admin_vaultentry_submit')]
    public function submit(int $vaultId, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $vaultRoute = $isAdmin ? 'app_admin_vault_view' : 'app_user_vault_view';
        $listRoute = $isAdmin ? 'app_admin_vault_list' : 'app_user_vault_list';

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($listRoute);
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        $entry = new VaultEntry();
        $entry->setVault($vault);
        $folderId = $request->query->getInt('folder');
        if ($folderId > 0) {
            $folder = $this->vaultFolderRepository->find($folderId);
            if ($folder && $folder->getVault()?->getId() === $vaultId) {
                $entry->setFolder($folder);
            }
        }
        $folders = $this->vaultFolderRepository->findByVault($vault);
        $form = $this->createForm(VaultEntryType::class, $entry, ['folders' => $folders]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plain = $form->get('password')->getData();
            if (null !== $plain && '' !== $plain) {
                $entry->setPasswordCipher($this->vaultCipher->encrypt((string) $plain));
            }

            $this->em->persist($entry);
            $this->em->flush();

            $this->addFlash('success', 'Entrée créée avec succès');

            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        return $this->render('vault/entry/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Nouvelle entrée',
            'form' => $form,
            'vault' => $vault,
            'entry' => $entry,
            'isAdmin' => $isAdmin,
            'routecancel' => $vaultRoute,
        ]);
    }

    #[Route('/user/vault/entry/update/{vaultId}/{id}', name: 'app_user_vaultentry_update')]
    #[Route('/admin/vault/entry/update/{vaultId}/{id}', name: 'app_admin_vaultentry_update')]
    public function update(int $vaultId, int $id, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $vaultRoute = $isAdmin ? 'app_admin_vault_view' : 'app_user_vault_view';
        $listRoute = $isAdmin ? 'app_admin_vault_list' : 'app_user_vault_list';

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($listRoute);
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        $entry = $this->vaultEntryRepository->find($id);
        if (!$entry || $entry->getVault()?->getId() !== $vaultId) {
            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        $form = $this->createForm(VaultEntryType::class, $entry, ['folders' => $this->vaultFolderRepository->findByVault($vault)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plain = $form->get('password')->getData();
            if (null !== $plain && '' !== $plain) {
                $entry->setPasswordCipher($this->vaultCipher->encrypt((string) $plain));
            }
            $entry->setUpdatedAt(new \DateTime());
            $this->em->flush();

            $this->addFlash('success', 'Entrée modifiée avec succès');

            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        return $this->render('vault/entry/edit.html.twig', [
            'usemenu' => true,
            'usesidebar' => $isAdmin,
            'title' => 'Modifier l\'entrée',
            'form' => $form,
            'vault' => $vault,
            'entry' => $entry,
            'isAdmin' => $isAdmin,
            'routecancel' => $vaultRoute,
        ]);
    }

    #[Route('/user/vault/entry/delete/{vaultId}/{id}', name: 'app_user_vaultentry_delete')]
    #[Route('/admin/vault/entry/delete/{vaultId}/{id}', name: 'app_admin_vaultentry_delete')]
    public function delete(int $vaultId, int $id, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');
        $vaultRoute = $isAdmin ? 'app_admin_vault_view' : 'app_user_vault_view';
        $listRoute = $isAdmin ? 'app_admin_vault_list' : 'app_user_vault_list';

        $vault = $this->vaultRepository->find($vaultId);
        if (!$vault) {
            return $this->redirectToRoute($listRoute);
        }

        if (!$this->isGranted(VaultVoter::EDIT, $vault)) {
            return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
        }

        $entry = $this->vaultEntryRepository->find($id);
        if ($entry && $entry->getVault()?->getId() === $vaultId) {
            $this->em->remove($entry);
            $this->em->flush();
            $this->addFlash('success', 'Entrée supprimée');
        }

        return $this->redirectToRoute($vaultRoute, ['slug' => $vault->getSlug()]);
    }

    #[Route('/user/vault/entry/reveal/{id}', name: 'app_user_vaultentry_reveal', methods: ['POST'])]
    #[Route('/admin/vault/entry/reveal/{id}', name: 'app_admin_vaultentry_reveal', methods: ['POST'])]
    public function reveal(int $id): JsonResponse
    {
        $entry = $this->vaultEntryRepository->find($id);
        if (!$entry) {
            return new JsonResponse(['error' => 'Entrée introuvable'], 404);
        }

        if (!$this->isGranted(VaultVoter::VIEW, $entry->getVault())) {
            return new JsonResponse(['error' => 'Accès refusé'], 403);
        }

        if (null === $entry->getPasswordCipher()) {
            return new JsonResponse(['password' => '']);
        }

        try {
            return new JsonResponse(['password' => $this->vaultCipher->decrypt($entry->getPasswordCipher())]);
        } catch (\RuntimeException) {
            return new JsonResponse(['error' => 'Impossible de déchiffrer le mot de passe'], 500);
        }
    }
}
