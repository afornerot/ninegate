<?php

namespace App\Entity;

use App\Repository\VaultRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VaultRepository::class)]
#[ORM\Table(name: 'vault')]
class Vault
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $vaultOrder = 0;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $roles = null;

    #[ORM\ManyToMany(targetEntity: Group::class)]
    #[ORM\JoinTable(name: 'vault_group')]
    private Collection $groups;

    #[ORM\OneToMany(targetEntity: VaultEntry::class, mappedBy: 'vault', cascade: ['remove'], orphanRemoval: true)]
    private Collection $entries;

    #[ORM\OneToMany(targetEntity: VaultFolder::class, mappedBy: 'vault', cascade: ['remove'], orphanRemoval: true)]
    private Collection $folders;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $user = null;

    #[ORM\Column(type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->groups = new ArrayCollection();
        $this->entries = new ArrayCollection();
        $this->folders = new ArrayCollection();
        $this->createdAt = new \DateTime();
    }

    public function __toString(): string
    {
        return $this->title ?? '';
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getSlug(): ?string { return $this->slug; }
    public function setSlug(string $slug): static { $this->slug = $slug; return $this; }
    public function getVaultOrder(): int { return $this->vaultOrder; }
    public function setVaultOrder(int $vaultOrder): static { $this->vaultOrder = $vaultOrder; return $this; }
    public function getRoles(): ?array { return $this->roles; }
    public function setRoles(?array $roles): static { $this->roles = $roles; return $this; }
    public function getGroups(): Collection { return $this->groups; }
    public function addGroup(Group $group): static { if (!$this->groups->contains($group)) { $this->groups->add($group); } return $this; }
    public function removeGroup(Group $group): static { $this->groups->removeElement($group); return $this; }
    public function clearGroups(): static { $this->groups->clear(); return $this; }
    public function getEntries(): Collection { return $this->entries; }
    public function getFolders(): Collection { return $this->folders; }

    public function addFolder(VaultFolder $folder): static
    {
        if (!$this->folders->contains($folder)) {
            $this->folders->add($folder);
            $folder->setVault($this);
        }

        return $this;
    }

    public function removeFolder(VaultFolder $folder): static
    {
        if ($this->folders->removeElement($folder)) {
            if ($folder->getVault() === $this) {
                $folder->setVault(null);
            }
        }

        return $this;
    }
    public function addEntry(VaultEntry $entry): static
    {
        if (!$this->entries->contains($entry)) {
            $this->entries->add($entry);
            $entry->setVault($this);
        }

        return $this;
    }

    public function removeEntry(VaultEntry $entry): static
    {
        if ($this->entries->removeElement($entry)) {
            if ($entry->getVault() === $this) {
                $entry->setVault(null);
            }
        }

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; return $this; }
}
