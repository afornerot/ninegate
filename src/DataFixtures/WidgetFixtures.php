<?php

namespace App\DataFixtures;

use App\Entity\Widget;
use App\Repository\IconRepository;
use App\Repository\PageWidgetRepository;
use App\Repository\WidgetRepository;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;

class WidgetFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(
        private WidgetRepository $widgetRepository,
        private IconRepository $iconRepository,
        private PageWidgetRepository $pageWidgetRepository,
        private EntityManagerInterface $em,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $data = [
            [
                'code' => 'note',
                'title' => 'Notes',
                'description' => 'Bloc de notes rapide pour garder une idée, un pense-bête ou un commentaire.',
                'route' => 'pagewidget_note',
                'icon' => 'pencil',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => '#fff9c4',
                'bodyFontColor' => '#333333',
                'withBorder' => true,
                'withTitle' => false,
                'height' => null,
            ],
            [
                'code' => 'file',
                'title' => 'Fichiers',
                'description' => 'Espace de stockage et de partage de fichiers.',
                'route' => 'pagewidget_file',
                'icon' => 'folder',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
            ],
            [
                'code' => 'gallery',
                'title' => 'Galerie',
                'description' => 'Affiche vos images dans une galerie immersive.',
                'route' => 'pagewidget_gallery',
                'icon' => 'image',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => false,
                'withTitle' => false,
                'height' => null,
            ],
            [
                'code' => 'carousel',
                'title' => 'Carousel',
                'description' => 'Diaporama d\'images défilantes en plein écran.',
                'route' => 'pagewidget_carousel',
                'icon' => 'slr',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => false,
                'withTitle' => false,
                'height' => 400,
            ],
            [
                'code' => 'bureau',
                'title' => 'Bureau',
                'description' => 'Centre de navigation avec vos raccourcis, favoris et accès rapides.',
                'route' => 'pagewidget_bureau',
                'icon' => 'computer',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'categoryId' => ['type' => 'entity', 'class' => 'App\\Entity\\ItemCategory', 'label' => 'Catégorie', 'placeholder' => 'Toutes les catégories'],
                    'display' => ['type' => 'choice', 'label' => 'Taille des items', 'choices' => ['Petit' => 'small', 'Moyen' => 'medium', 'Grand' => 'large', 'Liste' => 'list', 'Condensé' => 'compact'], 'default' => 'medium'],
                    'showFavorites' => ['type' => 'checkbox', 'label' => 'Afficher les favoris en premier', 'default' => true],
                    'showSearch' => ['type' => 'checkbox', 'label' => 'Afficher la zone de recherche', 'default' => true],
                    'showCategoryNav' => ['type' => 'checkbox', 'label' => 'Afficher la navbar catégories', 'default' => true],
                ],
            ],
            [
                'code' => 'bookmark',
                'title' => 'Favoris',
                'description' => 'Vos raccourcis et signets favoris toujours à portée de main.',
                'route' => 'pagewidget_bookmark',
                'icon' => 'pin',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'display' => ['type' => 'choice', 'label' => 'Taille', 'choices' => ['Petit' => 'small', 'Moyen' => 'medium', 'Grand' => 'large', 'Liste' => 'list'], 'default' => 'medium'],
                ],
            ],
            [
                'code' => 'link',
                'title' => 'Liens',
                'description' => 'Liste de liens web organisés et cliquables.',
                'route' => 'pagewidget_link',
                'icon' => 'globe',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
            ],
            [
                'code' => 'rss',
                'title' => 'Flux RSS',
                'description' => 'Agrège et affiche les actualités de vos flux RSS préférés.',
                'route' => 'pagewidget_rss',
                'icon' => 'rss',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'feedUrls' => ['type' => 'textarea', 'label' => 'URLs des flux (une par ligne)', 'default' => ''],
                    'maxItems' => ['type' => 'number', 'label' => 'Nombre max d\'articles', 'default' => 10],
                    'showDescription' => ['type' => 'checkbox', 'label' => 'Afficher la description', 'default' => true],
                    'showNav' => ['type' => 'checkbox', 'label' => 'Afficher la navbar des flux', 'default' => true],
                ],
            ],
            [
                'code' => 'weather',
                'title' => 'Météo',
                'description' => 'Prévisions météo en temps réel pour la ville de votre choix.',
                'route' => 'pagewidget_weather',
                'icon' => 'cloud',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'latitude' => ['type' => 'hidden', 'label' => 'Latitude', 'default' => null],
                    'longitude' => ['type' => 'hidden', 'label' => 'Longitude', 'default' => null],
                    'city' => ['type' => 'text', 'label' => 'Ville', 'default' => ''],
                ],
            ],
            [
                'code' => 'clock',
                'title' => 'Horloge',
                'description' => 'Affiche l\'heure actuelle, avec option de plusieurs fuseaux horaires.',
                'route' => 'pagewidget_clock',
                'icon' => 'hourglass',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'timezone' => ['type' => 'choice', 'label' => 'Fuseau horaire principal', 'choices' => ['Paris' => 'Europe/Paris', 'Londres' => 'Europe/London', 'Berlin' => 'Europe/Berlin', 'New York' => 'America/New_York', 'Tokyo' => 'Asia/Tokyo'], 'default' => 'Europe/Paris'],
                    'extraTimezones' => ['type' => 'text', 'label' => 'Fuseaux horaires supplémentaires (séparés par des virgules)', 'default' => ''],
                ],
            ],
            [
                'code' => 'blog',
                'title' => 'Blog',
                'description' => 'Derniers articles de blog publiés sur la plateforme.',
                'route' => 'pagewidget_blog',
                'icon' => 'news',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'config' => [
                    'nbArticles' => ['type' => 'number', 'label' => 'Nombre d\'articles', 'default' => 10],
                    'mode' => ['type' => 'choice', 'label' => 'Mode', 'choices' => ['Tous les blogs' => 'all', 'Blogs liés à la page' => 'linked'], 'default' => 'all'],
                ],
            ],
            [
                'code' => 'annonce',
                'title' => 'Annonces',
                'description' => 'Affiche les annonces accessibles à l\'utilisateur',
                'route' => 'pagewidget_annonce',
                'icon' => 'megaphone',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => false,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
            ],
            [
                'code' => 'tache',
                'title' => 'Tâches',
                'description' => 'Gestion de tâches (todo list)',
                'route' => 'pagewidget_tache',
                'icon' => 'clipboard',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => false,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'config' => [
                    'mode' => ['type' => 'choice', 'label' => 'Mode', 'choices' => ['Mes tâches' => 'user', 'Tâches de la page' => 'linked'], 'default' => 'user'],
                ],
            ],
            [
                'code' => 'calendar',
                'title' => 'Calendrier',
                'description' => 'Affiche les prochains événements des calendriers',
                'route' => 'pagewidget_calendar',
                'icon' => 'calendar',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => false,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'config' => [
                    'mode' => ['type' => 'choice', 'label' => 'Mode', 'choices' => ['Mes calendriers' => 'user', 'Calendriers de la page' => 'linked'], 'default' => 'user'],
                    'nbEvents' => ['type' => 'number', 'label' => 'Nombre d\'événements', 'default' => 10],
                ],
            ],
            [
                'code' => 'vault',
                'title' => 'Coffre-fort',
                'description' => 'Vos identifiants et mots de passe partagés.',
                'route' => 'pagewidget_vault',
                'icon' => 'locked',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'config' => [
                    'mode' => ['type' => 'choice', 'label' => 'Mode', 'choices' => ['Coffre sélectionné' => 'selected', 'Coffres des groupes de la page' => 'linked'], 'default' => 'selected'],
                    'vaultId' => ['type' => 'entity', 'class' => 'App\\Entity\\Vault', 'label' => 'Coffre-fort', 'placeholder' => 'Tous les coffres accessibles', 'filter_type' => 'accessible_vaults'],
                    'nbEntries' => ['type' => 'integer', 'label' => 'Nombre d\'entrées', 'default' => 10],
                    'showNav' => ['type' => 'checkbox', 'label' => 'Afficher la navbar des coffres', 'default' => true],
                    'showSearch' => ['type' => 'checkbox', 'label' => 'Afficher la zone de recherche', 'default' => true],
                ],
            ],
            [
                'code' => 'embed',
                'title' => 'Intégration',
                'description' => 'Intègre une application externe via une iframe.',
                'route' => 'pagewidget_embed',
                'icon' => 'browser',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'config' => [
                    'url' => ['type' => 'text', 'label' => 'URL de l\'application (placeholders : {userId}, {username}, {email}, {firstname}, {lastname}, {displayName})', 'default' => ''],
                    'heightMode' => ['type' => 'choice', 'label' => 'Hauteur', 'choices' => ['Auto (contenu via postMessage) ou fixe si la hauteur est renseignée' => 'auto', 'Fixe (hauteur du widget)' => 'fixed'], 'default' => 'auto'],
                ],
            ],
            [
                'code' => 'data',
                'title' => 'Données',
                'description' => 'Affiche le contenu produit par une application externe.',
                'route' => 'pagewidget_data',
                'icon' => 'browser',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'isTemplate' => true,
                'selectable' => false,
                'config' => [
                    'url' => ['type' => 'text', 'label' => 'URL de l\'application à interroger', 'default' => '', 'userEditable' => false],
                    'audience' => ['type' => 'text', 'label' => 'Audience du jeton : identifiant logique stable de l\'application (ex. suivi, schedule)', 'default' => '', 'userEditable' => false],
                    'ttl' => ['type' => 'integer', 'label' => 'Durée de vie du jeton (s)', 'default' => 60, 'min' => 10, 'userEditable' => false],
                ],
            ],
            [
                'code' => 'api',
                'title' => 'API (widget)',
                'description' => 'Interroge une API HTTP (GET/POST) et affiche un graphique, un tableau ou des cartes.',
                'route' => 'pagewidget_api',
                'icon' => 'browser',
                'titleBgColor' => null,
                'titleFontColor' => null,
                'bodyBgColor' => null,
                'bodyFontColor' => null,
                'withBorder' => true,
                'withTitle' => true,
                'height' => null,
                'hideIfEmpty' => true,
                'isTemplate' => true,
                'selectable' => false,
                'config' => [],
            ],
        ];

        foreach ($data as $item) {
            $widget = $this->widgetRepository->findOneBy(['code' => $item['code']]);
            $isNew = false;

            if (!$widget) {
                $widget = $this->findLegacyFixtureWidget($item['route']);

                if (!$widget) {
                    $widget = new Widget();
                    $isNew = true;
                    $manager->persist($widget);
                }

                $widget->setCode($item['code']);
            }

            $widget->setTitle($item['title']);
            $widget->setDescription($item['description'] ?? null);
            $widget->setRoute($item['route']);
            $widget->setTitleBgColor($item['titleBgColor']);
            $widget->setTitleFontColor($item['titleFontColor']);
            $widget->setBodyBgColor($item['bodyBgColor']);
            $widget->setBodyFontColor($item['bodyFontColor']);
            $widget->setWithBorder($item['withBorder']);
            $widget->setWithTitle($item['withTitle'] ?? true);
            $widget->setHeight($item['height']);
            $widget->setHideIfEmpty($item['hideIfEmpty'] ?? false);
            $widget->setIsTemplate($item['isTemplate'] ?? false);
            $widget->setSelectable($item['selectable'] ?? true);
            $widget->setConfig($item['config'] ?? null);
            $widget->setTemplate(null);

            if ($isNew) {
                $widget->setEnabled($item['enabled'] ?? true);
            }

            if (!empty($item['icon'])) {
                $icon = $this->iconRepository->findOneBy(['tags' => $item['icon']]);
                if ($icon) {
                    $widget->setIcon($icon);
                }
            }
        }

        $manager->flush();

        $this->migrateLegacyDataWidgetInstances($manager);
    }

    /**
     * Récupère un widget fixturé existant (créé avant l'ajout de `code`),
     * uniquement s'il est unique et non personnalisé (ni template ni enfant).
     */
    private function findLegacyFixtureWidget(string $route): ?Widget
    {
        $candidates = $this->widgetRepository->findBy([
            'route' => $route,
            'code' => null,
            'template' => null,
            'isTemplate' => false,
        ]);

        return 1 === count($candidates) ? $candidates[0] : null;
    }

    /**
     * Transforme les instances existantes du widget fixturé « Données » en
     * widgets enfants (non fixturés) rattachés au template `data`, en
     * déplaçant leur ancienne configuration (url/audience/ttl) vers settings.
     */
    private function migrateLegacyDataWidgetInstances(EntityManagerInterface $manager): void
    {
        $template = $this->widgetRepository->findOneBy(['code' => 'data']);
        if (!$template) {
            return;
        }

        $pageWidgets = $this->pageWidgetRepository->findBy(['widget' => $template]);

        foreach ($pageWidgets as $pageWidget) {
            $content = $pageWidget->getContent() ?? [];

            $child = new Widget();
            $child->setTitle($pageWidget->getTitle() ?: $template->getTitle());
            $child->setDescription($template->getDescription());
            $child->setRoute($template->getRoute());
            $child->setTitleBgColor($pageWidget->getTitleBgColor() ?? $template->getTitleBgColor());
            $child->setTitleFontColor($pageWidget->getTitleFontColor() ?? $template->getTitleFontColor());
            $child->setBodyBgColor($pageWidget->getBodyBgColor() ?? $template->getBodyBgColor());
            $child->setBodyFontColor($pageWidget->getBodyFontColor() ?? $template->getBodyFontColor());
            $child->setWithBorder($pageWidget->isWithBorder());
            $child->setWithTitle($pageWidget->isWithTitle());
            $child->setHeight($pageWidget->getHeight());
            $child->setIcon($pageWidget->getIcon() ?? $template->getIcon());
            $child->setHideIfEmpty($pageWidget->isHideIfEmpty());
            $child->setEnabled(true);
            $child->setSelectable(true);
            $child->setIsTemplate(false);
            $child->setTemplate($template);
            $child->setSettings([
                'url' => $content['url'] ?? '',
                'audience' => $content['audience'] ?? '',
                'ttl' => $content['ttl'] ?? 60,
            ]);

            $manager->persist($child);
            $pageWidget->setWidget($child);
            $pageWidget->setContent(null);
        }

        if ($pageWidgets) {
            $manager->flush();
        }
    }

    public function getDependencies(): array
    {
        return [IconFixtures::class];
    }
}
