<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CoherenceToleranceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CoherenceToleranceRepository::class)]
#[ORM\Table(name: 'coherence_tolerance')]
#[ORM\Index(name: 'IDX_COHERENCE_TOL_ENTITY', columns: ['entity_type', 'entity_id'])]
#[ORM\Index(name: 'IDX_COHERENCE_TOL_SCOPE', columns: ['scope'])]
class CoherenceTolerance
{
    public const SCOPE_ISSUE = 'issue';
    public const SCOPE_ENTITY = 'entity';

    /**
     * Motifs par défaut proposés dans l'interface lors de l'enregistrement d'une tolérance.
     *
     * @var list<string>
     */
    public const DEFAULT_REASONS = [
        'Faux positif de l\'analyse',
        'Spécificité du parcours ou du diplôme',
        'Contenu succinct assumé',
        'Modalité gérée hors de ce champ',
        'Vérifié et accepté pour cette campagne',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'entity_type', length: 32)]
    private string $entityType = CoherenceAnalyse::TYPE_PARCOURS;

    #[ORM\Column(name: 'entity_id')]
    private int $entityId = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'parcours_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Parcours $parcours = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'fiche_matiere_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?FicheMatiere $ficheMatiere = null;

    #[ORM\Column(length: 16)]
    private string $scope = self::SCOPE_ISSUE;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $field = null;

    #[ORM\Column(name: 'field_label', length: 160, nullable: true)]
    private ?string $fieldLabel = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $category = null;

    #[ORM\Column(name: 'content_hash', length: 64)]
    private string $contentHash = '';

    #[ORM\Column(name: 'original_message', type: Types::TEXT, nullable: true)]
    private ?string $originalMessage = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function setEntityType(string $entityType): static
    {
        $this->entityType = $entityType;

        return $this;
    }

    public function getEntityId(): int
    {
        return $this->entityId;
    }

    public function setEntityId(int $entityId): static
    {
        $this->entityId = $entityId;

        return $this;
    }

    public function getParcours(): ?Parcours
    {
        return $this->parcours;
    }

    public function setParcours(?Parcours $parcours): static
    {
        $this->parcours = $parcours;
        if ($parcours !== null) {
            $this->entityType = CoherenceAnalyse::TYPE_PARCOURS;
            $this->entityId = (int)$parcours->getId();
        }

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFicheMatiere(): ?FicheMatiere
    {
        return $this->ficheMatiere;
    }

    public function setFicheMatiere(?FicheMatiere $ficheMatiere): static
    {
        $this->ficheMatiere = $ficheMatiere;
        if ($ficheMatiere !== null) {
            $this->entityType = CoherenceAnalyse::TYPE_FICHE_MATIERE;
            $this->entityId = (int)$ficheMatiere->getId();
        }

        return $this;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    public function setScope(string $scope): static
    {
        $this->scope = $scope;

        return $this;
    }

    public function isEntityScope(): bool
    {
        return $this->scope === self::SCOPE_ENTITY;
    }

    public function isIssueScope(): bool
    {
        return $this->scope === self::SCOPE_ISSUE;
    }

    public function getField(): ?string
    {
        return $this->field;
    }

    public function setField(?string $field): static
    {
        $this->field = $field;

        return $this;
    }

    public function getFieldLabel(): ?string
    {
        return $this->fieldLabel;
    }

    public function setFieldLabel(?string $fieldLabel): static
    {
        $this->fieldLabel = $fieldLabel;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getContentHash(): string
    {
        return $this->contentHash;
    }

    public function setContentHash(string $contentHash): static
    {
        $this->contentHash = $contentHash;

        return $this;
    }

    public function getOriginalMessage(): ?string
    {
        return $this->originalMessage;
    }

    public function setOriginalMessage(?string $originalMessage): static
    {
        $this->originalMessage = $originalMessage;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $trimmed = $reason !== null ? trim($reason) : null;
        $this->reason = ($trimmed !== null && $trimmed !== '') ? mb_substr($trimmed, 0, 255) : null;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedByLabel(): ?string
    {
        if ($this->createdBy === null) {
            return null;
        }

        $display = trim($this->createdBy->getDisplay());

        return $display !== '' ? $display : $this->createdBy->getUsername();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
