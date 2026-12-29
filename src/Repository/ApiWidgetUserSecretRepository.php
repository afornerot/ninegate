<?php

namespace App\Repository;

use App\Entity\ApiWidgetConfig;
use App\Entity\ApiWidgetUserSecret;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiWidgetUserSecret>
 */
class ApiWidgetUserSecretRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiWidgetUserSecret::class);
    }

    public function findOneByConfigAndUser(ApiWidgetConfig $config, User $user): ?ApiWidgetUserSecret
    {
        return $this->findOneBy(['config' => $config, 'user' => $user]);
    }
}
