<?php

namespace App\Repository;

use App\Entity\Vault;
use App\Entity\VaultFolder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<VaultFolder>
 */
class VaultFolderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VaultFolder::class);
    }

    public function findByVault(Vault $vault): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.vault = :vault')
            ->setParameter('vault', $vault)
            ->orderBy('f.sortOrder', 'ASC')
            ->addOrderBy('f.title', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
