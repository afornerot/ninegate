<?php

namespace App\Tests\Controller\Api;

use App\Controller\Api\ApiLoginController;
use App\Entity\Item;
use App\Entity\ItemCategory;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\ItemAccessService;
use Bnine\FilesBundle\Twig\BnineFileExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;

class ApiLoginControllerTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(ItemCategory::class)) {
            $this->markTestSkipped('Entity classes not available');
        }
    }

    private function makeController(?User $user, array $categories = []): ApiLoginController
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findOneBy')->willReturn($user);

        $itemAccessService = $this->createMock(ItemAccessService::class);
        $itemAccessService->method('findAccessibleByCategory')->willReturn($categories);

        $fileExtension = $this->createMock(BnineFileExtension::class);
        $fileExtension->method('bninefile')->willReturn('/icon.png');

        return new ApiLoginController(
            $userRepository,
            $itemAccessService,
            $fileExtension,
            new ParameterBag(['appSecret' => 's3cr3t'])
        );
    }

    private function makeRequest(string $body, ?string $apiKey = 's3cr3t'): Request
    {
        $request = Request::create(
            '/api/login',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body
        );
        if (null !== $apiKey) {
            $request->headers->set('X-API-KEY', $apiKey);
        }

        return $request;
    }

    public function testRejectsMissingApiKey(): void
    {
        $response = $this->makeController(null)->login($this->makeRequest('{"username":"alice"}', null));

        $this->assertSame(401, $response->getStatusCode());
    }

    public function testRejectsWrongApiKey(): void
    {
        $response = $this->makeController(null)->login($this->makeRequest('{"username":"alice"}', 'wrong'));

        $this->assertSame(401, $response->getStatusCode());
    }

    public function testReturnsVisitorItemsWithoutUsername(): void
    {
        $category = new ItemCategory();
        $category->setTitle('Public');

        $item = new Item();
        $item->setTitle('Accueil');
        $item->setUrl('https://example.com');
        $item->setCategory($category);

        $response = $this->makeController(null, [
            ['category' => $category, 'items' => [$item]],
        ])->login($this->makeRequest('{}'));

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertNull($data['user']);
        $this->assertCount(1, $data['categories']);
        $this->assertSame('Accueil', $data['categories'][0]['items'][0]['title']);
    }

    public function testRejectsNonStringUsername(): void
    {
        $response = $this->makeController(null)->login($this->makeRequest('{"username":123}'));

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testReturnsNotFoundForUnknownUser(): void
    {
        $response = $this->makeController(null)->login($this->makeRequest('{"username":"ghost"}'));

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testReturnsItemsGroupedByCategory(): void
    {
        $user = new User();
        $user->setUsername('alice');
        $user->setEmail('alice@example.com');
        $user->setRoles(['ROLE_USER']);

        $category = new ItemCategory();
        $category->setTitle('Outils');

        $item = new Item();
        $item->setTitle('Wiki');
        $item->setUrl('https://wiki.example.com');
        $item->setCategory($category);

        $response = $this->makeController($user, [
            ['category' => $category, 'items' => [$item]],
        ])->login($this->makeRequest('{"username":"ALICE"}'));

        $this->assertSame(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertSame('alice', $data['user']['username']);
        $this->assertCount(1, $data['categories']);
        $this->assertSame('Outils', $data['categories'][0]['title']);
        $this->assertSame('Wiki', $data['categories'][0]['items'][0]['title']);
        $this->assertSame('https://wiki.example.com', $data['categories'][0]['items'][0]['url']);
        $this->assertSame('/icon.png', $data['categories'][0]['items'][0]['icon']);
    }
}
