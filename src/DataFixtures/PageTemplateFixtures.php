<?php

namespace App\DataFixtures;

use App\Entity\PageTemplate;
use App\Repository\PageTemplateRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class PageTemplateFixtures extends Fixture
{
    public function __construct(
        private PageTemplateRepository $pageTemplateRepository,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $data = [
            [
                'name' => 'Grille Simple 3 Colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-3-simple">
<div class="page-grid">
    <div id="R1C1" class="cell-left"></div>
    <div id="R1C2" class="cell-center"></div>
    <div id="R1C3" class="cell-right"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes Égales',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-3-equal">
<div class="page-grid grid-3-cols">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille Simple 3 Colonnes (Centre Large)',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-3-center-large">
<div class="page-grid">
    <div id="R1C1" class="cell-left"></div>
    <div id="R1C2" class="cell-center"></div>
    <div id="R1C3" class="cell-right"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes Centre Large + 2 Colonnes Sous le Centre',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-3-center-split">
<div class="page-grid">
    <div id="R1C1" class="cell-left"></div>
    <div class="page-subgrid cell-center">
        <div id="R1C2" class="subgrid-full"></div>
        <div id="R2C1"></div>
        <div id="R2C2"></div>
    </div>
    <div id="R1C3" class="cell-right"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes - Côtés sur 2 lignes',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-3-sides-2lines">
<div class="page-grid">
    <div class="page-subgrid">
        <div id="R1C1"></div>
        <div id="R1C2"></div>
        <div id="R2C1" class="subgrid-full"></div>
    </div>
    <div class="page-subgrid">
        <div id="R1C3" class="subgrid-full"></div>
        <div id="R2C2"></div>
        <div id="R2C3"></div>
    </div>
    <div class="page-subgrid">
        <div id="R1C4"></div>
        <div id="R1C5"></div>
        <div id="R2C4" class="subgrid-full"></div>
    </div>
</div>
</div>',
            ],
            [
                'name' => 'Deux Colonnes Égales',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-2-equal">
<div class="page-grid grid-2-cols">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>
</div>',
            ],
            [
                'name' => 'Colonne Large + Colonne Petite',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-2-large-left">
<div class="page-grid">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>
</div>',
            ],
            [
                'name' => 'Colonne Petite + Colonne Large',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-2-large-right">
<div class="page-grid">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 4 Colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-4-equal">
<div class="page-grid grid-4-cols">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
    <div id="R1C4"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 2 Lignes (2+1)',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template">
<div class="page-grid grid-2-cols">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>
<div class="page-grid grid-full">
    <div id="R2C1"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille L Pleine + 3 Sous-colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-full-3">
<div class="page-grid grid-full">
    <div id="R1C1"></div>
</div>
<div class="page-grid grid-3-cols">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
    <div id="R2C3"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille L Pleine + 4 Sous-colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template tpl-grid-full-4">
<div class="page-grid grid-full">
    <div id="R1C1"></div>
</div>
<div class="page-grid grid-4-cols">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
    <div id="R2C3"></div>
    <div id="R2C4"></div>
</div>
</div>',
            ],
            [
                'name' => 'Grille 3 Lignes (1+2+1)',
                'logo' => 'medias/icon/grid.png',
                'template' => '<div class="page-template">
<div class="page-grid grid-full">
    <div id="R1C1"></div>
</div>
<div class="page-grid grid-2-cols">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
</div>
<div class="page-grid grid-full">
    <div id="R3C1"></div>
</div>
</div>',
            ],
        ];

        foreach ($data as $item) {
            $template = $this->pageTemplateRepository->findOneBy(['name' => $item['name']]);

            if (!$template) {
                $template = new PageTemplate();
                $template->setName($item['name']);

                $manager->persist($template);
            }

            $template->setLogo($item['logo']);
            $template->setTemplate($item['template']);
        }

        $manager->flush();
    }
}
