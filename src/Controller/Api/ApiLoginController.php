<?php

namespace App\Controller\Api;

use App\Entity\Item;
use App\Repository\UserRepository;
use App\Service\ItemAccessService;
use Bnine\FilesBundle\Twig\BnineFileExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API REST identifiée par l'APP_SECRET de Ninegate.
 *
 * Le secret applicatif est présenté dans l'en-tête X-API-KEY. Le POST /api/login
 * identifie ensuite l'utilisateur par son username et renvoie les items
 * (raccourcis du Bureau) auxquels il a droit, groupés par catégorie.
 *
 * Si le champ username est omis (ou vide), seuls les items accessibles aux
 * visiteurs (ROLE_VISITOR) sont renvoyés.
 */
class ApiLoginController extends AbstractController
{
    private const DEFAULT_ICON = '**public**/medias/icon/icon_pin.png';

    public function __construct(
        private UserRepository $userRepository,
        private ItemAccessService $itemAccessService,
        private BnineFileExtension $bnineFileExtension,
        private ParameterBagInterface $parameterBag,
    ) {
    }

    #[Route('/api/login', name: 'app_api_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        if (!$this->isApiKeyValid($request)) {
            return new JsonResponse(['error' => 'Clé API invalide'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            $payload = $request->request->all();
        }

        $username = $payload['username'] ?? null;
        $user = null;

        if (is_string($username) && '' !== trim($username)) {
            $user = $this->userRepository->findOneBy(['username' => mb_strtolower(trim($username))]);
            if (null === $user) {
                return new JsonResponse(['error' => 'Utilisateur introuvable'], Response::HTTP_NOT_FOUND);
            }
        } elseif (null !== $username && !is_string($username)) {
            return new JsonResponse(['error' => 'Le champ username doit être une chaîne'], Response::HTTP_BAD_REQUEST);
        }

        $categories = $this->itemAccessService->findAccessibleByCategory($user);

        return new JsonResponse([
            'user' => null === $user ? null : [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'displayName' => $user->getDisplayName(),
                'email' => $user->getEmail(),
                'roles' => $user->getRoles(),
            ],
            'categories' => array_map(fn (array $entry): array => [
                'id' => $entry['category']->getId(),
                'title' => $entry['category']->getTitle(),
                'items' => array_map(
                    fn (Item $item): array => $this->serializeItem($item),
                    $entry['items']
                ),
            ], $categories),
        ]);
    }

    private function isApiKeyValid(Request $request): bool
    {
        $provided = $request->headers->get('X-API-KEY');
        $secret = (string) $this->parameterBag->get('appSecret');

        return is_string($provided) && '' !== $provided && '' !== $secret && hash_equals($secret, $provided);
    }

    private function serializeItem(Item $item): array
    {
        return [
            'id' => $item->getId(),
            'title' => $item->getTitle(),
            'summary' => $item->getSummary(),
            'description' => $item->getDescription(),
            'url' => $item->getUrl(),
            'newTab' => $item->isNewTab(),
            'bgcolor' => $item->getBgcolor(),
            'color' => $item->getColor(),
            'icon' => $this->bnineFileExtension->bninefile($item->getIcon()?->getRoute() ?? self::DEFAULT_ICON),
            'sortOrder' => $item->getSortOrder(),
        ];
    }
}
