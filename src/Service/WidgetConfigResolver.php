<?php

namespace App\Service;

use App\Entity\Widget;

/**
 * Résout la configuration effective d'un widget de page.
 *
 * Un widget enfant (template non nul) hérite du schéma et des valeurs par
 * défaut de son template. Les valeurs propres à l'enfant sont stockées dans
 * Widget::$settings ; les surcharges de page dans PageWidget::$content ne
 * sont prises en compte que pour les champs marqués "userEditable".
 */
class WidgetConfigResolver
{
    /**
     * Définitions des champs de configuration portées par le widget de
     * définition (template parent si l'enfant en a un).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFieldDefinitions(Widget $widget): array
    {
        return $widget->getDefinition()->getConfig() ?? [];
    }

    /**
     * Indique si un champ est modifiable par l'utilisateur dans une page.
     * Par défaut, les champs d'un template sont réservés à l'admin et ceux
     * d'un widget historique restent modifiables par l'utilisateur.
     */
    public function isUserEditable(Widget $widget, array $definition): bool
    {
        if (array_key_exists('userEditable', $definition)) {
            return (bool) $definition['userEditable'];
        }

        return !$widget->getDefinition()->isTemplate();
    }

    /**
     * Définitions des champs que l'utilisateur peut régler sur sa page.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getUserFieldDefinitions(Widget $widget): array
    {
        return array_filter(
            $this->getFieldDefinitions($widget),
            fn (array $definition): bool => $this->isUserEditable($widget, $definition)
        );
    }

    /**
     * Valeurs effectives de la configuration.
     *
     * Priorité :
     *  - champ userEditable : content de page > settings enfant > défaut ;
     *  - champ admin-only : settings enfant > défaut (content ignoré).
     *
     * @param array<string, mixed> $pageContent
     *
     * @return array<string, mixed>
     */
    public function resolve(Widget $widget, array $pageContent = []): array
    {
        $settings = $widget->getSettings() ?? [];
        $resolved = [];

        foreach ($this->getFieldDefinitions($widget) as $field => $definition) {
            $default = $definition['default'] ?? null;

            if ($this->isUserEditable($widget, $definition) && array_key_exists($field, $pageContent)) {
                $resolved[$field] = $pageContent[$field];
            } elseif (array_key_exists($field, $settings)) {
                $resolved[$field] = $settings[$field];
            } else {
                $resolved[$field] = $default;
            }
        }

        return $resolved;
    }

    /**
     * Valeurs de settings d'un widget enfant (admin), avec défauts du template.
     *
     * @return array<string, mixed>
     */
    public function resolveSettings(Widget $widget): array
    {
        $settings = $widget->getSettings() ?? [];
        $resolved = [];

        foreach ($this->getFieldDefinitions($widget) as $field => $definition) {
            $resolved[$field] = array_key_exists($field, $settings) ? $settings[$field] : ($definition['default'] ?? null);
        }

        return $resolved;
    }
}
