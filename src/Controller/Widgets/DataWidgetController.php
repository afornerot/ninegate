<?php

namespace App\Controller\Widgets;

use App\Entity\User;
use App\Repository\PageWidgetRepository;
use App\Service\WidgetTokenIssuer;
use App\Voter\WidgetVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Widget générique « Données externes ».
 *
 * Ninegate ne connaît aucune application en particulier : il appelle une URL
 * fournie en configuration, présente une assertion JWT (identité de
 * l'utilisateur courant, signée RS256) et affiche l'HTML renvoyé par l'app.
 * C'est l'application distante qui sait reconnaître Ninegate et décider de la
 * réponse.
 */
class DataWidgetController extends AbstractController
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private WidgetTokenIssuer $tokenIssuer,
    ) {
    }

    #[Route('/user/widget/data/{pageWidgetId}', name: 'app_user_pagewidget_data')]
    #[Route('/admin/widget/data/{pageWidgetId}', name: 'app_admin_pagewidget_data')]
    public function __invoke(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, Request $request, ?string $_route): Response
    {
        $isAdmin = str_starts_with($_route, 'app_admin');

        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new Response('');
        }

        $canManage = $this->isGranted(WidgetVoter::CAN_MANAGE, $pageWidget);

        $content = $pageWidget->getContent() ?? [];
        $config = $pageWidget->getWidget()?->getConfig() ?? [];

        $url = trim((string) ($content['url'] ?? $config['url']['default'] ?? ''));
        $audience = trim((string) ($content['audience'] ?? $config['audience']['default'] ?? ''));
        $ttl = (int) ($content['ttl'] ?? $config['ttl']['default'] ?? 60);
        $isPartial = $request->query->getBoolean('partial');
        $month = $request->query->getString('month');

        if ('' === $url) {
            return $canManage
                ? new Response('<div class="text-muted small p-2"><i class="fas fa-link"></i> Renseignez l\'URL de l\'application dans les paramètres du widget.</div>')
                : new Response('');
        }

        if (!$this->isAllowedUrl($url)) {
            return $canManage
                ? new Response('<div class="text-muted small p-2"><i class="fas fa-triangle-exclamation"></i> URL invalide (http/https uniquement).</div>')
                : new Response('');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('');
        }

        if ('' === $audience) {
            return $canManage
                ? new Response('<div class="text-muted small p-2"><i class="fas fa-id-badge"></i> Renseignez l\'audience (identifiant logique stable de l\'application, ex. <code>suivi</code>, <code>schedule</code>).</div>')
                : new Response('');
        }

        try {
            $token = $this->tokenIssuer->issue($this->userClaims($user), $audience, max(10, min(300, $ttl)));

            $response = $this->httpClient->request('GET', $url, [
                'query' => '' !== $month ? ['month' => $month] : [],
                'headers' => [
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'text/html',
                    'X-Ninegate-User' => (string) $user->getId(),
                ],
                'timeout' => 5,
                'max_duration' => 8,
                'max_redirects' => 0,
            ]);

            $status = $response->getStatusCode();
            if ($status >= 400) {
                return $this->unavailable($canManage, sprintf('Réponse %d de l\'application.', $status), $isPartial);
            }

            $html = $response->getContent();
        } catch (\Throwable $e) {
            return $this->unavailable($canManage, 'Application distante injoignable.', $isPartial);
        }

        if ($isPartial) {
            return new Response($html);
        }

        return $this->wrapNavigable($pageWidgetId, $isAdmin, $html);
    }

    /**
     * Enveloppe l'HTML renvoyé par l'app distante et branche la navigation
     * mensuelle (boutons `data-month`) en AJAX vers la même route Ninegate,
     * afin que le navigateur reste dans la session Ninegate.
     */
    private function wrapNavigable(int $pageWidgetId, bool $isAdmin, string $html): Response
    {
        $route = $isAdmin ? 'app_admin_pagewidget_data' : 'app_user_pagewidget_data';
        $endpoint = $this->generateUrl($route, ['pageWidgetId' => $pageWidgetId]);

        $wrapper = <<<'HTML'
<div class="ninegate-data-widget" data-data-widget-endpoint="%s">%s</div>
<script>
(function() {
    var root = document.currentScript.previousElementSibling;
    if (!root || root.dataset.ninegateNavInit) { return; }
    root.dataset.ninegateNavInit = '1';
    var endpoint = root.getAttribute('data-data-widget-endpoint');
    root.addEventListener('click', function(e) {
        var btn = e.target.closest('.schedule-nav[data-month]');
        if (!btn || btn.disabled) { return; }
        e.preventDefault();
        var month = btn.getAttribute('data-month');
        if (!month) { return; }
        btn.disabled = true;
        fetch(endpoint + '?partial=1&month=' + encodeURIComponent(month), { credentials: 'same-origin' })
            .then(function(r) { return r.ok ? r.text() : Promise.reject(r); })
            .then(function(html) { root.innerHTML = html; })
            .catch(function() { btn.disabled = false; });
    });
})();
</script>
HTML;

        return new Response(sprintf($wrapper, htmlspecialchars($endpoint, ENT_QUOTES), $html));
    }

    /**
     * @return array{id:int|string, username:?string, email:?string, displayName:?string, roles:array<int,string>}
     */
    private function userClaims(User $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            'roles' => $user->getRoles(),
        ];
    }

    private function isAllowedUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && null !== parse_url($url, PHP_URL_HOST);
    }

    private function unavailable(bool $canManage, string $message, bool $isPartial = false): Response
    {
        if (!$canManage) {
            return new Response('');
        }

        $html = sprintf(
            '<div class="text-muted small p-2"><i class="fas fa-plug-circle-xmark"></i> %s</div>',
            htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );

        return new Response($html);
    }
}
