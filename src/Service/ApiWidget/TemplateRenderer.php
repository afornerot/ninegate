<?php

namespace App\Service\ApiWidget;

use App\Entity\User;

/**
 * Substitue les placeholders ({userId}, {username}, ...) dans les valeurs de
 * templates JSON (headers, query params, body) sans jamais injecter de
 * caractères de contrôle dans les en-têtes.
 */
class TemplateRenderer
{
    private const PLACEHOLDER_PATTERN = '/\{([a-zA-Z0-9_]+)\}/';

    /**
     * @param array<string, mixed>|null $template
     *
     * @return array<string, mixed>
     */
    public function renderArray(?array $template, User $user, array $extra = []): array
    {
        if (null === $template) {
            return [];
        }

        $rendered = [];
        foreach ($template as $key => $value) {
            $rendered[(string) $key] = $this->renderValue($value, $user, $extra);
        }

        return $rendered;
    }

    /**
     * @param array<string, string> $values
     */
    public function renderString(string $value, array $values): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            static fn (array $m): string => $values[$m[1]] ?? $m[0],
            $value
        );
    }

    /**
     * @return array<string, string>
     */
    public function buildValues(User $user, array $extra = []): array
    {
        $values = [
            'userId' => (string) $user->getId(),
            'username' => (string) $user->getUsername(),
            'email' => (string) $user->getEmail(),
            'firstname' => (string) $user->getFirstname(),
            'lastname' => (string) $user->getLastname(),
            'displayName' => (string) $user->getDisplayName(),
        ];

        foreach ($extra as $key => $value) {
            $values[(string) $key] = (string) $value;
        }

        return $values;
    }

    public function assertSafeHeaderValue(string $value): string
    {
        if (preg_match('/[\r\n\x00]/', $value)) {
            throw new \InvalidArgumentException('Valeur d\'en-tête invalide.');
        }

        return $value;
    }

    private function renderValue(mixed $value, User $user, array $extra): mixed
    {
        if (is_string($value)) {
            return $this->renderString($value, $this->buildValues($user, $extra));
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->renderValue($v, $user, $extra);
            }

            return $out;
        }

        return $value;
    }
}
