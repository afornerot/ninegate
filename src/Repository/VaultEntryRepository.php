<?php

namespace App\Repository;

use App\Entity\Vault;
use App\Entity\VaultEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<VaultEntry>
 */
class VaultEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VaultEntry::class);
    }

    public function findByVault(Vault $vault, ?int $limit = null): array
    {
        $qb = $this->createQueryBuilder('e')
            ->where('e.vault = :vault')
            ->setParameter('vault', $vault)
            ->orderBy('e.title', 'ASC');

        if (null !== $limit) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }
}
