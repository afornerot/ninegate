<?php

namespace App\Repository;

use App\Entity\ApiWidgetConfig;
use App\Entity\Widget;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiWidgetConfig>
 */
class ApiWidgetConfigRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiWidgetConfig::class);
    }

    public function findOneByWidget(Widget $widget): ?ApiWidgetConfig
    {
        return $this->findOneBy(['widget' => $widget]);
    }
}
