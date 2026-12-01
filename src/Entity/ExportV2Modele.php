<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ExportV2ModeleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ExportV2ModeleRepository::class)]
#[ORM\Table(name: 'export_v2_modele')]
#[ORM\Index(name: 'IDX_EXPORT_V2_MODELE_VISIBILITE', columns: ['visibilite'])]
#[ORM\Index(name: 'IDX_EXPORT_V2_MODELE_COMPOSANTE', columns: ['composante_id'])]
#[ORM\UniqueConstraint(name: 'UNIQ_EXPORT_V2_MODELE_CODE', columns: ['code'])]
#[ORM\HasLifecycleCallbacks]
class ExportV2Modele
{
    public const VISIBILITE_PERSONNEL = 'personnel';
    public const VISIBILITE_COMPOSANTE = 'composante';
    public const VISIBILITE_ETABLISSEMENT = 'etablissement';
    public const VISIBILITE_ADMIN_SES = 'admin_ses';

    public const VISIBILITES = [
        self::VISIBILITE_PERSONNEL,
        self::VISIBILITE_COMPOSANTE,
        self::VISIBILITE_ETABLISSEMENT,
        self::VISIBILITE_ADMIN_SES,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $code = null;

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

    #[ORM\Column(length: 24)]
    private string $visibilite = self::VISIBILITE_PERSONNEL;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'composante_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Composante $composante = null;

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

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): static
    {
        $trimmed = $code !== null ? trim($code) : null;
        $this->code = $trimmed !== '' ? $trimmed : null;

        return $this;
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

    public function getVisibilite(): string
    {
        return $this->visibilite;
    }

    public function setVisibilite(string $visibilite): static
    {
        $this->visibilite = in_array($visibilite, self::VISIBILITES, true)
            ? $visibilite
            : self::VISIBILITE_PERSONNEL;

        return $this;
    }

    public function getComposante(): ?Composante
    {
        return $this->composante;
    }

    public function setComposante(?Composante $composante): static
    {
        $this->composante = $composante;

        return $this;
    }

    public function isPartage(): bool
    {
        return $this->visibilite !== self::VISIBILITE_PERSONNEL;
    }

    public function setPartage(bool $partage): static
    {
        if ($partage) {
            if ($this->visibilite === self::VISIBILITE_PERSONNEL) {
                $this->visibilite = $this->composante instanceof Composante
                    ? self::VISIBILITE_COMPOSANTE
                    : self::VISIBILITE_ETABLISSEMENT;
            }
        } else {
            $this->visibilite = self::VISIBILITE_PERSONNEL;
        }

        return $this;
    }

    public function isPersonnel(): bool
    {
        return $this->visibilite === self::VISIBILITE_PERSONNEL;
    }

    public function isComposanteScoped(): bool
    {
        return $this->visibilite === self::VISIBILITE_COMPOSANTE;
    }

    public function isEtablissement(): bool
    {
        return $this->visibilite === self::VISIBILITE_ETABLISSEMENT;
    }

    public function isAdminSesOnly(): bool
    {
        return $this->visibilite === self::VISIBILITE_ADMIN_SES;
    }

    public function getVisibiliteLabel(): string
    {
        return match ($this->visibilite) {
            self::VISIBILITE_ETABLISSEMENT => 'Établissement (tous)',
            self::VISIBILITE_ADMIN_SES => 'Réservé SES / Admin',
            self::VISIBILITE_COMPOSANTE => 'Composante' . ($this->composante !== null ? ' : ' . ($this->composante->getSigle() ?: $this->composante->getLibelle()) : ''),
            default => 'Personnel',
        };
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
