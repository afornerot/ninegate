<?php

namespace App\Entity;

use App\Repository\VaultEntryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VaultEntryRepository::class)]
#[ORM\Table(name: 'vault_entry')]
class VaultEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $login = null;

    #[ORM\Column(name: 'password_cipher', type: 'text', nullable: true)]
    private ?string $passwordCipher = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: Vault::class, inversedBy: 'entries')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Vault $vault = null;

    #[ORM\ManyToOne(targetEntity: VaultFolder::class, inversedBy: 'entries')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?VaultFolder $folder = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        return $this->title ?? '';
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getLogin(): ?string { return $this->login; }
    public function setLogin(?string $login): static { $this->login = $login; return $this; }
    public function getPasswordCipher(): ?string { return $this->passwordCipher; }
    public function setPasswordCipher(?string $passwordCipher): static { $this->passwordCipher = $passwordCipher; return $this; }
    public function getUrl(): ?string { return $this->url; }
    public function setUrl(?string $url): static { $this->url = $url; return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): static { $this->notes = $notes; return $this; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
    public function getUpdatedAt(): ?\DateTimeInterface { return $this->updatedAt; }
    public function setUpdatedAt(?\DateTimeInterface $updatedAt): static { $this->updatedAt = $updatedAt; return $this; }
    public function getVault(): ?Vault { return $this->vault; }
    public function setVault(?Vault $vault): static { $this->vault = $vault; return $this; }
    public function getFolder(): ?VaultFolder { return $this->folder; }
    public function setFolder(?VaultFolder $folder): static { $this->folder = $folder; return $this; }
}
