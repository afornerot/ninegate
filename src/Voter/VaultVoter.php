<?php

namespace App\Voter;

use App\Entity\User;
use App\Entity\Vault;
use App\Repository\VaultRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class VaultVoter extends Voter
{
    public const VIEW = 'vault_view';
    public const CREATE = 'vault_create';
    public const EDIT = 'vault_edit';
    public const DELETE = 'vault_delete';

    public function __construct(
        private VaultRepository $vaultRepository,
        private RequestStack $requestStack,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::CREATE, self::EDIT, self::DELETE])) {
            return false;
        }

        if (self::CREATE === $attribute) {
            return true;
        }

        return $subject instanceof Vault;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::CREATE => true,
            self::VIEW => $this->canView($user, $subject),
            self::EDIT, self::DELETE => $this->canManage($user, $subject),
            default => false,
        };
    }

    private function isAdminRoute(): bool
    {
        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route') ?? '';

        return str_starts_with($route, 'app_admin');
    }

    private function canView(User $user, $subject): bool
    {
        if (!$subject instanceof Vault) {
            return false;
        }

        if ($user->hasRole('ROLE_ADMIN') && $this->isAdminRoute()) {
            return true;
        }

        return $this->vaultRepository->isVaultAccessibleForUser($subject, $user);
    }

    private function canManage(User $user, $subject): bool
    {
        if (!$subject instanceof Vault) {
            return false;
        }

        if ($user->hasRole('ROLE_ADMIN') && $this->isAdminRoute()) {
            return $this->vaultRepository->isVaultAdminManageable($subject);
        }

        return $this->vaultRepository->isVaultOwnerOrGroupMaster($subject, $user);
    }
}
