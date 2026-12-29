<?php

namespace App\Entity;

use App\Repository\ApiWidgetConfigRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;

#[ORM\Entity(repositoryClass: ApiWidgetConfigRepository::class)]
#[ORM\Table(name: 'api_widget_config')]
class ApiWidgetConfig
{
    public const METHODS = ['GET', 'POST'];
    public const AUTH_TYPES = ['none', 'bearer', 'api_key_header', 'api_key_query', 'basic'];
    public const RENDER_KINDS = ['chart', 'table', 'card'];
    public const SECRET_MODES = ['shared', 'user'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Widget::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private ?Widget $widget = null;

    #[ORM\Column(length: 2048)]
    private string $url = '';

    #[ORM\Column(length: 10)]
    private string $method = 'GET';

    #[ORM\Column(length: 20)]
    private string $authType = 'none';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $authName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $authUsername = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Ignore]
    private ?string $secretEncrypted = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $secretKeyVersion = null;

    #[ORM\Column(length: 10, options: ['default' => 'shared'])]
    private string $secretMode = 'shared';

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $headersTemplate = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $paramsTemplate = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $bodyTemplate = null;

    #[ORM\Column(length: 10)]
    private string $bodyFormat = 'json';

    #[ORM\Column(length: 10)]
    private string $renderKind = 'card';

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $mapping = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $override = null;

    #[ORM\Column(length: 10)]
    private string $mappingSource = 'heuristic';

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWidget(): ?Widget
    {
        return $this->widget;
    }

    public function setWidget(?Widget $widget): static
    {
        $this->widget = $widget;

        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function setMethod(string $method): static
    {
        $this->method = strtoupper($method);

        return $this;
    }

    public function getAuthType(): string
    {
        return $this->authType;
    }

    public function setAuthType(string $authType): static
    {
        $this->authType = $authType;

        return $this;
    }

    public function getAuthName(): ?string
    {
        return $this->authName;
    }

    public function setAuthName(?string $authName): static
    {
        $this->authName = $authName;

        return $this;
    }

    public function getAuthUsername(): ?string
    {
        return $this->authUsername;
    }

    public function setAuthUsername(?string $authUsername): static
    {
        $this->authUsername = $authUsername;

        return $this;
    }

    #[Ignore]
    public function getSecretEncrypted(): ?string
    {
        return $this->secretEncrypted;
    }

    public function setSecretEncrypted(?string $secretEncrypted): static
    {
        $this->secretEncrypted = $secretEncrypted;

        return $this;
    }

    public function getSecretKeyVersion(): ?string
    {
        return $this->secretKeyVersion;
    }

    public function setSecretKeyVersion(?string $secretKeyVersion): static
    {
        $this->secretKeyVersion = $secretKeyVersion;

        return $this;
    }

    public function hasSecret(): bool
    {
        return null !== $this->secretEncrypted && '' !== $this->secretEncrypted;
    }

    public function getSecretMode(): string
    {
        return in_array($this->secretMode, self::SECRET_MODES, true) ? $this->secretMode : 'shared';
    }

    public function setSecretMode(string $secretMode): static
    {
        $this->secretMode = in_array($secretMode, self::SECRET_MODES, true) ? $secretMode : 'shared';

        return $this;
    }

    public function usesSharedSecret(): bool
    {
        return 'shared' === $this->getSecretMode();
    }

    /** @return array<string, mixed>|null */
    public function getHeadersTemplate(): ?array
    {
        return $this->headersTemplate;
    }

    /** @param array<string, mixed>|null $headersTemplate */
    public function setHeadersTemplate(?array $headersTemplate): static
    {
        $this->headersTemplate = $headersTemplate;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getParamsTemplate(): ?array
    {
        return $this->paramsTemplate;
    }

    /** @param array<string, mixed>|null $paramsTemplate */
    public function setParamsTemplate(?array $paramsTemplate): static
    {
        $this->paramsTemplate = $paramsTemplate;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getBodyTemplate(): ?array
    {
        return $this->bodyTemplate;
    }

    /** @param array<string, mixed>|null $bodyTemplate */
    public function setBodyTemplate(?array $bodyTemplate): static
    {
        $this->bodyTemplate = $bodyTemplate;

        return $this;
    }

    public function getBodyFormat(): string
    {
        return $this->bodyFormat;
    }

    public function setBodyFormat(string $bodyFormat): static
    {
        $this->bodyFormat = $bodyFormat;

        return $this;
    }

    public function getRenderKind(): string
    {
        return $this->renderKind;
    }

    public function setRenderKind(string $renderKind): static
    {
        $this->renderKind = $renderKind;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getMapping(): ?array
    {
        return $this->mapping;
    }

    /** @param array<string, mixed>|null $mapping */
    public function setMapping(?array $mapping): static
    {
        $this->mapping = $mapping;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getOverride(): ?array
    {
        return $this->override;
    }

    /** @param array<string, mixed>|null $override */
    public function setOverride(?array $override): static
    {
        $this->override = $override;

        return $this;
    }

    public function getMappingSource(): string
    {
        return $this->mappingSource;
    }

    public function setMappingSource(string $mappingSource): static
    {
        $this->mappingSource = $mappingSource;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function touch(): static
    {
        $this->updatedAt = new \DateTime();

        return $this;
    }

    /**
     * Représentation sûre pour le front : jamais de secret ni de chiffré.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'method' => $this->method,
            'authType' => $this->authType,
            'authName' => $this->authName,
            'hasSecret' => $this->hasSecret(),
            'secretMode' => $this->getSecretMode(),
            'renderKind' => $this->renderKind,
            'mappingSource' => $this->mappingSource,
        ];
    }
}
