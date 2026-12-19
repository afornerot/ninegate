<?php

namespace App\Repository;

use App\Entity\Group;
use App\Entity\User;
use App\Entity\UserGroup;
use App\Entity\Vault;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Vault>
 */
class VaultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vault::class);
    }

    public function findAccessibleVaults(?User $user): array
    {
        $vaults = $this->findBy([], ['vaultOrder' => 'ASC']);

        return array_filter($vaults, fn (Vault $v) => $this->isVaultAccessibleForUser($v, $user));
    }

    public function findAdminManageableVaults(): array
    {
        $vaults = $this->findBy([], ['vaultOrder' => 'ASC']);

        return array_filter($vaults, fn (Vault $v) => $this->isVaultAdminManageable($v));
    }

    /**
     * Un admin peut gérer les coffres partagés (rôles, groupes Organisation,
     * groupes de travail sans master), mais pas les coffres personnels des
     * utilisateurs ni les coffres d'un groupe de travail ayant un master.
     */
    public function isVaultAdminManageable(Vault $vault): bool
    {
        if (null !== $vault->getUser()) {
            return false;
        }

        foreach ($vault->getGroups() as $group) {
            if (Group::TYPE_WORK_GROUP !== $group->getType()) {
                continue;
            }

            foreach ($group->getUserGroups() as $ug) {
                if (UserGroup::ROLE_MASTER === $ug->getRole()) {
                    return false;
                }
            }
        }

        return true;
    }

    public function isVaultAccessibleForUser(Vault $vault, ?User $user): bool
    {
        if (!$user instanceof User) {
            return false;
        }

        if ($vault->getUser() && $vault->getUser()->getId() === $user->getId()) {
            return true;
        }

        if (!empty($vault->getRoles()) && [] !== array_intersect($user->getRoles(), $vault->getRoles())) {
            return true;
        }

        foreach ($vault->getGroups() as $group) {
            if (null !== $group->getUserGroup($user)) {
                return true;
            }
        }

        return false;
    }

    public function isVaultOwnerOrGroupMaster(Vault $vault, User $user): bool
    {
        if ($vault->getUser() && $vault->getUser()->getId() === $user->getId()) {
            return true;
        }

        foreach ($vault->getGroups() as $group) {
            $ug = $group->getUserGroup($user);
            if ($ug && UserGroup::ROLE_MASTER === $ug->getRole()) {
                return true;
            }
        }

        return false;
    }

    public function findVaultsByGroups(array $groups): array
    {
        if (empty($groups)) {
            return [];
        }
        $groupIds = array_map(fn (Group $g) => $g->getId(), $groups);

        return $this->createQueryBuilder('v')
            ->innerJoin('v.groups', 'g')
            ->where('g.id IN (:groupIds)')
            ->setParameter('groupIds', $groupIds)
            ->orderBy('v.vaultOrder', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
