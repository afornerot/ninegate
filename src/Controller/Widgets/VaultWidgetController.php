<?php

namespace App\Controller\Widgets;

use App\Entity\User;
use App\Entity\Vault;
use App\Repository\PageWidgetRepository;
use App\Repository\VaultEntryRepository;
use App\Repository\VaultRepository;
use App\Service\WidgetConfigResolver;
use App\Voter\WidgetVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VaultWidgetController extends AbstractController
{
    public function __construct(
        private VaultRepository $vaultRepository,
        private VaultEntryRepository $vaultEntryRepository,
        private WidgetConfigResolver $widgetConfigResolver,
    ) {
    }

    #[Route('/user/widget/vault/{pageWidgetId}', name: 'app_user_pagewidget_vault')]
    #[Route('/admin/widget/vault/{pageWidgetId}', name: 'app_admin_pagewidget_vault')]
    public function __invoke(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new Response('');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('');
        }

        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);

        $instanceConfig = $pageWidget->getContent() ?? [];
        $config = $this->widgetConfigResolver->resolve($pageWidget->getWidget(), $instanceConfig);

        $mode = $config['mode'] ?? 'selected';
        $nbEntries = (int) ($config['nbEntries'] ?? 10);
        $showNav = (bool) ($config['showNav'] ?? true);
        $showSearch = (bool) ($config['showSearch'] ?? true);
        $singleVault = false;

        if ('linked' === $mode) {
            $vaults = $this->vaultRepository->findVaultsByGroups($pageWidget->getPage()->getGroups()->toArray());
            $vaults = array_filter($vaults, fn (Vault $v) => $this->vaultRepository->isVaultAccessibleForUser($v, $user));
        } else {
            $vaultId = $config['vaultId'] ?? null;
            if (!is_numeric($vaultId)) {
                // Aucun coffre sélectionné : tous les coffres accessibles à l'utilisateur.
                $vaults = $this->vaultRepository->findAccessibleVaults($user);
            } else {
                $vault = $this->vaultRepository->find((int) $vaultId);
                if (null === $vault || !$this->vaultRepository->isVaultAccessibleForUser($vault, $user)) {
                    return new Response('');
                }
                $vaults = [$vault];
                $singleVault = true;
            }
        }

        if (empty($vaults)) {
            return new Response('');
        }

        $groups = [];
        foreach ($vaults as $vault) {
            $entries = $this->vaultEntryRepository->findByVault($vault, $nbEntries);
            if (empty($entries)) {
                continue;
            }
            usort($entries, fn ($a, $b) => $a->getTitle() <=> $b->getTitle());
            $groups[] = ['vault' => $vault, 'entries' => $entries];
        }

        if (empty($groups)) {
            return new Response('');
        }

        return $this->render('widget/vault.html.twig', [
            'pageWidget' => $pageWidget,
            'canManage' => $canManage,
            'groups' => $groups,
            'isAll' => !$singleVault,
            'showNav' => $showNav,
            'showSearch' => $showSearch,
            'isAdmin' => $isAdmin,
            'routeReveal' => $isAdmin ? 'app_admin_vaultentry_reveal' : 'app_user_vaultentry_reveal',
            'routeList' => $isAdmin ? 'app_admin_vault_list' : 'app_user_vault_list',
        ]);
    }
}
