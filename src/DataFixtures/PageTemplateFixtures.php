<?php

namespace App\DataFixtures;

use App\Entity\PageTemplate;
use App\Repository\PageTemplateRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class PageTemplateFixtures extends Fixture
{
    /**
     * Bloc responsive embarqué dans chaque template :
     * - mode tablette (≤ 992px) : grille forcée en 2 colonnes, placement inline annulé ;
     * - mode téléphone (≤ 700px) : grille forcée en une colonne.
     */
    private const RESPONSIVE_STYLE = '<style>
@media (max-width: 992px) {
    .page-grid {
        display: grid !important;
        grid-template-columns: repeat(2, 1fr) !important;
        grid-template-rows: none !important;
    }
    .page-grid > div {
        grid-column: auto !important;
        grid-row: auto !important;
        min-width: 0;
        max-width: 100%;
    }
}
@media (max-width: 700px) {
    .page-grid,
    .page-grid > div {
        display: block !important;
    }
}
</style>';

    public function __construct(
        private PageTemplateRepository $pageTemplateRepository,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $responsive = self::RESPONSIVE_STYLE;

        $data = [
            [
                'name' => 'Grille Simple 3 Colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 2fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes Égales',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 1fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
</div>',
            ],
            [
                'name' => 'Grille Simple 3 Colonnes (Centre Large)',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 3fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes Centre Large + 2 Colonnes Sous le Centre',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="display: grid; grid-template-columns: 1fr 3fr 1fr; grid-template-rows: auto; align-items: start; row-gap: 0;">
    <div id="R1C1" style="grid-column: 1; grid-row: 1; align-self: stretch;"></div>
    <div style="grid-column: 2; grid-row: 1; display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: auto auto; align-items: start; gap: 0 0.5rem;">
        <div id="R1C2" style="grid-column: 1 / span 2; grid-row: 1; margin-bottom: 0;"></div>
        <div id="R2C1" style="grid-column: 1; grid-row: 2; align-self: start;"></div>
        <div id="R2C2" style="grid-column: 2; grid-row: 2; align-self: start;"></div>
    </div>
    <div id="R1C3" style="grid-column: 3; grid-row: 1; align-self: stretch;"></div>
</div>',
            ],
            [
                'name' => 'Grille 3 Colonnes - Côtés sur 2 lignes',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="display: grid; grid-template-columns: 1fr 1.5fr 1fr; align-items: start; row-gap: 0;">
    <div style="display: grid; grid-template-columns: 0.5fr 0.5fr; grid-template-rows: auto auto; align-items: start; gap: 0 0.5rem; align-self: start;">
        <div id="R1C1"></div>
        <div id="R1C2"></div>
        <div id="R2C1" style="grid-column: 1 / span 2;"></div>
    </div>
    <div style="display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: auto auto; align-items: start; gap: 0 0.5rem; align-self: start;">
        <div id="R1C3" style="grid-column: 1 / span 2;"></div>
        <div id="R2C2"></div>
        <div id="R2C3"></div>
    </div>
    <div style="display: grid; grid-template-columns: 0.5fr 0.5fr; grid-template-rows: auto auto; align-items: start; gap: 0 0.5rem; align-self: start;">
        <div id="R1C4"></div>
        <div id="R1C5"></div>
        <div id="R2C4" style="grid-column: 1 / span 2;"></div>
    </div>
</div>',
            ],
            [
                'name' => 'Deux Colonnes Égales',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>',
            ],
            [
                'name' => 'Colonne Large + Colonne Petite',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 2fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>',
            ],
            [
                'name' => 'Colonne Petite + Colonne Large',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 2fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>',
            ],
            [
                'name' => 'Grille 4 Colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 1fr 1fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
    <div id="R1C3"></div>
    <div id="R1C4"></div>
</div>',
            ],
            [
                'name' => 'Grille 2 Lignes (2+1)',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr 1fr;">
    <div id="R1C1"></div>
    <div id="R1C2"></div>
</div>
<div class="page-grid" style="grid-template-columns: 1fr;">
    <div id="R2C1"></div>
</div>',
            ],
            [
                'name' => 'Grille L Pleine + 3 Sous-colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr;">
    <div id="R1C1"></div>
</div>
<div class="page-grid" style="grid-template-columns: 1fr 1fr 1fr;">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
    <div id="R2C3"></div>
</div>',
            ],
            [
                'name' => 'Grille L Pleine + 4 Sous-colonnes',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr;">
    <div id="R1C1"></div>
</div>
<div class="page-grid" style="grid-template-columns: 1fr 1fr 1fr 1fr;">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
    <div id="R2C3"></div>
    <div id="R2C4"></div>
</div>',
            ],
            [
                'name' => 'Grille 3 Lignes (1+2+1)',
                'logo' => 'medias/icon/grid.png',
                'template' => $responsive.'<div class="page-grid" style="grid-template-columns: 1fr;">
    <div id="R1C1"></div>
</div>
<div class="page-grid" style="grid-template-columns: 1fr 1fr;">
    <div id="R2C1"></div>
    <div id="R2C2"></div>
</div>
<div class="page-grid" style="grid-template-columns: 1fr;">
    <div id="R3C1"></div>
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
