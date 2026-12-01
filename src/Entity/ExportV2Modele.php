<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ExportV2ModeleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ExportV2ModeleRepository::class)]
#[ORM\Table(name: 'export_v2_modele')]
#[ORM\Index(name: 'IDX_EXPORT_V2_MODELE_PARTAGE', columns: ['partage'])]
#[ORM\HasLifecycleCallbacks]
class ExportV2Modele
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $libelle = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(name: 'column_keys', type: Types::JSON)]
    private array $columnKeys = [];

    #[ORM\Column(name: 'default_alternance_only')]
    private bool $defaultAlternanceOnly = false;

    #[ORM\Column]
    private bool $partage = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'auteur_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $auteur = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getColumnKeys(): array
    {
        return $this->columnKeys;
    }

    /**
     * @param list<string> $columnKeys
     */
    public function setColumnKeys(array $columnKeys): static
    {
        $this->columnKeys = array_values(array_unique(array_filter(
            array_map('strval', $columnKeys),
            static fn(string $key): bool => $key !== '',
        )));

        return $this;
    }

    public function isDefaultAlternanceOnly(): bool
    {
        return $this->defaultAlternanceOnly;
    }

    public function setDefaultAlternanceOnly(bool $defaultAlternanceOnly): static
    {
        $this->defaultAlternanceOnly = $defaultAlternanceOnly;

        return $this;
    }

    public function isPartage(): bool
    {
        return $this->partage;
    }

    public function setPartage(bool $partage): static
    {
        $this->partage = $partage;

        return $this;
    }

    public function getAuteur(): ?User
    {
        return $this->auteur;
    }

    public function setAuteur(?User $auteur): static
    {
        $this->auteur = $auteur;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
