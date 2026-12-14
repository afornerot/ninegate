<?php

namespace App\Controller\Widgets;

use App\Entity\User;
use App\Repository\PageWidgetRepository;
use App\Service\WidgetTokenIssuer;
use App\Voter\WidgetVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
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

        return $this->wrapNavigable($pageWidgetId, $isAdmin, $html, $this->extractOrigin($url));
    }

    #[Route('/user/widget/data/{pageWidgetId}/action', name: 'app_user_pagewidget_data_action', methods: ['POST'])]
    #[Route('/admin/widget/data/{pageWidgetId}/action', name: 'app_admin_pagewidget_data_action', methods: ['POST'])]
    public function action(int $pageWidgetId, PageWidgetRepository $pageWidgetRepository, Request $request, ?string $_route): JsonResponse
    {
        $pageWidget = $pageWidgetRepository->find($pageWidgetId);
        if (!$pageWidget) {
            return new JsonResponse(['error' => 'Widget introuvable'], Response::HTTP_NOT_FOUND);
        }

        $content = $pageWidget->getContent() ?? [];
        $config = $pageWidget->getWidget()?->getConfig() ?? [];

        $url = trim((string) ($content['url'] ?? $config['url']['default'] ?? ''));
        $audience = trim((string) ($content['audience'] ?? $config['audience']['default'] ?? ''));
        $ttl = (int) ($content['ttl'] ?? $config['ttl']['default'] ?? 60);

        if ('' === $url || '' === $audience || !$this->isAllowedUrl($url)) {
            return new JsonResponse(['error' => 'Widget mal configuré'], Response::HTTP_BAD_REQUEST);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Non autorisé'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true) ?: [];
        $actionUrl = rtrim($url, '/').'/action';

        try {
            $token = $this->tokenIssuer->issue($this->userClaims($user), $audience, max(10, min(300, $ttl)));

            $response = $this->httpClient->request('POST', $actionUrl, [
                'headers' => [
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Ninegate-User' => (string) $user->getId(),
                ],
                'json' => $payload,
                'timeout' => 5,
                'max_duration' => 8,
                'max_redirects' => 0,
            ]);

            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Application distante injoignable.'], Response::HTTP_BAD_GATEWAY);
        }

        return new JsonResponse(
            json_decode($body, true) ?: ['error' => 'Réponse invalide de l\'application.'],
            $status
        );
    }

    /**
     * Enveloppe l'HTML renvoyé par l'app distante et branche la navigation
     * mensuelle (boutons `data-month`) en AJAX vers la même route Ninegate,
     * afin que le navigateur reste dans la session Ninegate.
     */
    private function wrapNavigable(int $pageWidgetId, bool $isAdmin, string $html, string $appOrigin = ''): Response
    {
        $route = $isAdmin ? 'app_admin_pagewidget_data' : 'app_user_pagewidget_data';
        $actionRoute = $isAdmin ? 'app_admin_pagewidget_data_action' : 'app_user_pagewidget_data_action';
        $endpoint = $this->generateUrl($route, ['pageWidgetId' => $pageWidgetId]);
        $actionEndpoint = $this->generateUrl($actionRoute, ['pageWidgetId' => $pageWidgetId]);

        $openButton = '' !== $appOrigin
            ? sprintf(
                '<div class="widget-actions"><a class="btn btn-sm btn-outline-secondary" href="%s" target="_blank" rel="noopener noreferrer" title="Ouvrir l\'application dans un nouvel onglet"><i class="fas fa-external-link-alt"></i></a></div>',
                htmlspecialchars($appOrigin, ENT_QUOTES)
            )
            : '';

        $wrapper = <<<'HTML'
<div class="ninegate-data-widget" data-data-widget-endpoint="%s" data-data-widget-action="%s">%s<div class="ninegate-data-widget-body">%s</div></div>
<script>
(function() {
    var root = document.currentScript.previousElementSibling;
    if (!root || root.dataset.ninegateDataInit) { return; }
    root.dataset.ninegateDataInit = '1';
    var endpoint = root.getAttribute('data-data-widget-endpoint');
    var actionEndpoint = root.getAttribute('data-data-widget-action');

    function activateScripts(container) {
        container.querySelectorAll('script').forEach(function(oldScript) {
            var s = document.createElement('script');
            for (var i = 0; i < oldScript.attributes.length; i++) {
                s.setAttribute(oldScript.attributes[i].name, oldScript.attributes[i].value);
            }
            s.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(s, oldScript);
        });
    }

    function reload() {
        return fetch(endpoint + '?partial=1', { credentials: 'same-origin' })
            .then(function(r) { return r.ok ? r.text() : Promise.reject(r); })
            .then(function(html) {
                var body = root.querySelector('.ninegate-data-widget-body');
                if (body) { body.innerHTML = html; activateScripts(body); }
                else { root.innerHTML = html; activateScripts(root); }
            });
    }

    root.addEventListener('click', function(e) {
        var navBtn = e.target.closest('.schedule-nav[data-month]');
        if (navBtn && !navBtn.disabled) {
            e.preventDefault();
            var month = navBtn.getAttribute('data-month');
            if (!month) { return; }
            navBtn.disabled = true;
            fetch(endpoint + '?partial=1&month=' + encodeURIComponent(month), { credentials: 'same-origin' })
                .then(function(r) { return r.ok ? r.text() : Promise.reject(r); })
                .then(function(html) {
                    var body = root.querySelector('.ninegate-data-widget-body');
                    if (body) { body.innerHTML = html; activateScripts(body); }
                    else { root.innerHTML = html; activateScripts(root); }
                })
                .catch(function() { navBtn.disabled = false; });
            return;
        }

        var actionBtn = e.target.closest('[data-widget-action]');
        if (actionBtn && !actionBtn.disabled) {
            e.preventDefault();
            var payload = { action: actionBtn.getAttribute('data-widget-action') };
            var cb = function(name) {
                var el = root.querySelector('[data-widget-field="' + name + '"]');
                return el ? !!el.checked : false;
            };
            payload.istelework = cb('istelework');
            payload.ispenaltypassive = cb('ispenaltypassive');
            payload.ispenaltyactive = cb('ispenaltyactive');
            actionBtn.disabled = true;
            fetch(actionEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            })
                .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
                .then(function(res) {
                    if (!res.ok) { throw res.data; }
                    return reload();
                })
                .catch(function(err) {
                    actionBtn.disabled = false;
                    var msg = (err && err.error) ? err.error : 'Action impossible.';
                    alert(msg);
                });
        }
    });
})();
</script>
HTML;

        return new Response(sprintf(
            $wrapper,
            htmlspecialchars($endpoint, ENT_QUOTES),
            htmlspecialchars($actionEndpoint, ENT_QUOTES),
            $openButton,
            $html
        ));
    }

    private function extractOrigin(string $url): string
    {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            return '';
        }

        $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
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
