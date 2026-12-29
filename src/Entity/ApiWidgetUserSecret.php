<?php

namespace App\Entity;

use App\Repository\ApiWidgetUserSecretRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;

#[ORM\Entity(repositoryClass: ApiWidgetUserSecretRepository::class)]
#[ORM\Table(name: 'api_widget_user_secret')]
#[ORM\UniqueConstraint(name: 'uniq_api_widget_user_secret', columns: ['api_widget_config_id', 'user_id'])]
class ApiWidgetUserSecret
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ApiWidgetConfig::class)]
    #[ORM\JoinColumn(name: 'api_widget_config_id', nullable: false, onDelete: 'CASCADE')]
    private ?ApiWidgetConfig $config = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(type: 'text')]
    #[Ignore]
    private string $secretEncrypted = '';

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $secretKeyVersion = null;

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

    public function getConfig(): ?ApiWidgetConfig
    {
        return $this->config;
    }

    public function setConfig(?ApiWidgetConfig $config): static
    {
        $this->config = $config;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    #[Ignore]
    public function getSecretEncrypted(): string
    {
        return $this->secretEncrypted;
    }

    public function setSecretEncrypted(string $secretEncrypted): static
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
}
