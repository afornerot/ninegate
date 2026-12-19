<?php

namespace App\Entity;

use App\Repository\VaultFolderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VaultFolderRepository::class)]
#[ORM\Table(name: 'vault_folder')]
class VaultFolder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $sortOrder = 0;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?self $parent = null;

    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent')]
    private Collection $children;

    #[ORM\ManyToOne(targetEntity: Vault::class, inversedBy: 'folders')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Vault $vault = null;

    #[ORM\OneToMany(targetEntity: VaultEntry::class, mappedBy: 'folder')]
    private Collection $entries;

    #[ORM\Column(type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->children = new ArrayCollection();
        $this->entries = new ArrayCollection();
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        return $this->title ?? '';
    }

    public function getFullPath(): string
    {
        $parts = [$this->title ?? ''];
        $parent = $this->parent;
        $seen = [];
        while (null !== $parent && !in_array($parent->getId(), $seen, true)) {
            $seen[] = $parent->getId();
            array_unshift($parts, $parent->getTitle() ?? '');
            $parent = $parent->getParent();
        }

        return implode(' / ', $parts);
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getSortOrder(): int { return $this->sortOrder; }
    public function setSortOrder(int $sortOrder): static { $this->sortOrder = $sortOrder; return $this; }
    public function getParent(): ?self { return $this->parent; }
    public function setParent(?self $parent): static { $this->parent = $parent; return $this; }
    public function getChildren(): Collection { return $this->children; }
    public function getVault(): ?Vault { return $this->vault; }
    public function setVault(?Vault $vault): static { $this->vault = $vault; return $this; }
    public function getEntries(): Collection { return $this->entries; }
    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
