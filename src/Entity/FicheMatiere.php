<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Entity/ElementConstitutif.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/03/2023 22:08
 */

namespace App\Entity;

use App\DTO\Remplissage;
use App\Entity\Traits\HasBeenEditedTrait;
use App\Entity\Traits\LifeCycleTrait;
use App\Enums\ModaliteEnseignementEnum;
use App\Repository\FicheMatiereRepository;
use App\Service\McccCompletionCheckerInterface;
use App\Service\Offre\RemplissageSuspension;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Intl\Languages;
use Symfony\Component\Serializer\Attribute\Groups;
use Gedmo\Mapping\Annotation as Gedmo;

#[ORM\Entity(repositoryClass: FicheMatiereRepository::class)]
#[ORM\Index(columns: ['sigle'], name: 'sigle_fiche', flags: ['fulltext'])]
#[ORM\Index(columns: ['slug'], name: 'slug_fiche', flags: ['fulltext'])]
#[ORM\HasLifecycleCallbacks]
class FicheMatiere implements McccCompletionCheckerInterface
{
    use LifeCycleTrait;
    use HasBeenEditedTrait;

    public const TYPE_MATIERE_COURS = 'matiere';
    public const TYPE_MATIERE_SAE = 'sae';
    public const TYPE_MATIERE_RESSOURCE = 'ressource';
    const MATI = 'MATI';
    const MATM = 'MATM';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['fiche_matiere:read', 'DTO_json_versioning', 'fiche_matiere_versioning'])]
    private ?int $id = null;

    #[ORM\Column(length: 250)]
    #[Groups(['fiche_matiere:read', 'DTO_json_versioning', 'fiche_matiere_versioning'])]
    private ?string $libelle = null;

    #[ORM\Column(length: 250, nullable: true)]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?string $libelleAnglais = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?bool $enseignementMutualise = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?string $objectifs = null;

    #[Groups(['fiche_matiere_versioning', 'DTO_json_versioning'])]
    #[ORM\ManyToMany(targetEntity: Competence::class, inversedBy: 'ficheMatieres', cascade: ['persist'])]
    private Collection $competences;

    #[ORM\Column(length: 30, nullable: true, enumType: ModaliteEnseignementEnum::class)]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?ModaliteEnseignementEnum $modaliteEnseignement = ModaliteEnseignementEnum::NON_DEFINI;

    /** Canonical referential key (nullable until backfilled from the legacy column). */
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    #[ORM\Column(name: 'modaliteEnseignement_referentiel', length: 100, nullable: true)]
    private ?string $modaliteEnseignementReferentiel = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isCmPresentielMutualise = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isTdPresentielMutualise = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isTpPresentielMutualise = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isCmDistancielMutualise = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isTdDistancielMutualise = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isTpDistancielMutualise = null;

    #[ORM\ManyToOne]
    #[Groups(['fiche_matiere:read', 'fiche_matiere_versioning'])]
    private ?User $responsableFicheMatiere = null;

    /**
     * @var array<string|array<string, mixed>>
     */
    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(type: Types::JSON)]
    private array $langueDispense = [];

    /**
     * @var array<string|array<string, mixed>>
     */
    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(type: Types::JSON)]
    private array $langueSupport = [];

    #[ORM\Column]
    #[Groups(['fiche_matiere:read'])]
    private ?array $etatSteps = [];

    #[Groups('fiche_matiere_versioning_ec_parcours')]
    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: ElementConstitutif::class, cascade: ['persist', 'remove'])]
    private Collection $elementConstitutifs;

    #[Groups(['fiche_matiere_versioning', 'DTO_json_versioning'])]
    #[ORM\ManyToOne(cascade: ['persist'], fetch: 'EAGER', inversedBy: 'ficheMatieres')]
    private ?Parcours $parcours = null;

    #[Groups(['DTO_json_versioning', 'fiche_matiere_versioning'])]
    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: FicheMatiereMutualisable::class)]
    private Collection $ficheMatiereParcours;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['fiche_matiere:read', 'DTO_json_versioning', 'fiche_matiere_versioning'])]
    private ?string $sigle = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $typeMatiere = 'matiere';

    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: HistoriqueFicheMatiere::class)]
    private Collection $historiqueFicheMatieres;

    #[Groups(['DTO_json_versioning', 'fiche_matiere_versioning'])]
    #[ORM\Column(length: 255, unique: true)]
    #[Gedmo\Slug(fields: ['libelle'])]
    private ?string $slug = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeCmPresentiel;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeTdPresentiel;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeTpPresentiel;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeTe = null;

    #[Groups(['DTO_json_versioning', 'fiche_matiere_versioning'])]
    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: Mccc::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $mcccs;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $etatMccc = null;

    #[ORM\ManyToMany(targetEntity: ButApprentissageCritique::class, inversedBy: 'ficheMatieres')]
    private Collection $apprentissagesCritiques;

    #[ORM\Column(nullable: true)]
    private ?bool $sansNote = null;

    #[ORM\Column(nullable: true)]
    private ?bool $sansHeures = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeCmDistanciel = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeTdDistanciel = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $volumeTpDistanciel = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $typeMccc = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?bool $horsDiplome = null;

    #[ORM\ManyToOne(inversedBy: 'ficheMatieres')]
    private ?TypeDiplome $typeDiplome = null;

    #[ORM\Column(nullable: true)]
    private ?bool $volumesHorairesImpose = null;

    #[ORM\Column(nullable: true)]
    private ?bool $ectsImpose = null;

    #[ORM\Column(nullable: true)]
    private ?bool $mcccImpose = null;

    #[Groups(['fiche_matiere_versioning'])]
    #[ORM\Column(nullable: true)]
    private ?float $ects = null;

    #[Groups('DTO_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?bool $quitus = false;

    #[ORM\ManyToMany(targetEntity: Composante::class, inversedBy: 'ficheMatieres')]
    private Collection $composante;

    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: CommentaireFicheMatiere::class)]
    private Collection $commentaires;

    #[ORM\Column(nullable: true)]
    private ?array $etatFiche = [];

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $codeApogee = null;

    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: FicheMatiereVersioning::class)]
    private Collection $ficheMatiereVersionings;

    #[ORM\Column(nullable: true)]
    private ?array $remplissage = [];

    /** Non persisté : voir suspendreRecalculRemplissage(). */
    private bool $recalculRemplissageSuspendu = false;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $typeApogee = null;

    /** @var FicheMatiere $ficheMatiereOrigineCopie Référence la fiche matière d'origine, depuis la copie */
    #[ORM\OneToOne(targetEntity: self::class)]
    private ?self $ficheMatiereOrigineCopie = null;

    /** @var FicheMatiere $ficheMatiereCopieAnneeUniversitaire Accès à la fiche matière copiée, depuis celle d'origine */
    private ?self $ficheMatiereCopieAnneeUniversitaire = null;

    #[ORM\ManyToOne]
    private ?CampagneCollecte $campagneCollecte = null;

    #[Groups('DTO_json_versioning')]
    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $quitusText = null;

    #[ORM\OneToMany(mappedBy: 'ficheMatiere', targetEntity: FicheMatiereTabState::class, orphanRemoval: true)]
    private ?Collection $ficheMatiereTabStates = null;

    #[ORM\OneToOne(mappedBy: 'ficheMatiere', targetEntity: CoherenceAnalyse::class)]
    private ?CoherenceAnalyse $coherenceAnalyse = null;

    public function __construct()
    {
        $this->mcccs = new ArrayCollection();
        $this->competences = new ArrayCollection();
        $this->langueDispense = ['fr'];
        $this->langueSupport = ['fr'];

        for ($i = 1; $i <= 5; $i++) {
            $this->etatSteps[$i] = false;
        }
        $this->elementConstitutifs = new ArrayCollection();
        $this->ficheMatiereParcours = new ArrayCollection();
        $this->historiqueFicheMatieres = new ArrayCollection();
        $this->apprentissagesCritiques = new ArrayCollection();
        $this->composante = new ArrayCollection();
        $this->commentaires = new ArrayCollection();
        $this->ficheMatiereVersionings = new ArrayCollection();
        $this->ficheMatiereTabStates = new ArrayCollection();
    }

    public function getEtatStep(int $step): bool
    {
        if (array_key_exists($step, $this->getEtatSteps())) {
            return $this->getEtatSteps()[$step];
        }
        return false;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): self
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getLibelleAnglais(): ?string
    {
        return $this->libelleAnglais;
    }

    public function setLibelleAnglais(?string $libelleAnglais): self
    {
        $this->libelleAnglais = $libelleAnglais;

        return $this;
    }

    public function isEnseignementMutualise(): ?bool
    {
        return $this->enseignementMutualise;
    }

    public function setEnseignementMutualise(?bool $enseignementMutualise): self
    {
        $this->enseignementMutualise = $enseignementMutualise;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getObjectifs(): ?string
    {
        return $this->objectifs;
    }

    public function setObjectifs(?string $objectifs): self
    {
        $this->objectifs = $objectifs;

        return $this;
    }

    /**
     * @return Collection<int, Competence>
     */
    public function getCompetences(): Collection
    {
        return $this->competences;
    }

    public function addCompetence(Competence $competence): self
    {
        if (!$this->competences->contains($competence)) {
            $this->competences->add($competence);
        }

        return $this;
    }

    public function removeCompetence(Competence $competence): self
    {
        $this->competences->removeElement($competence);

        return $this;
    }

    public function getResponsableFicheMatiere(): ?User
    {
        return $this->responsableFicheMatiere;
    }

    public function setResponsableFicheMatiere(?User $responsableFicheMatiere): self
    {
        $this->responsableFicheMatiere = $responsableFicheMatiere;

        return $this;
    }

    public function remplissageBrut(): Remplissage
    {
        //calcul un remplissage de l'entité en fonction des champs obligatoires
        $remplissage = new Remplissage();

        if (count($this->langueDispense) > 0) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if (count($this->langueSupport) > 0) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if ($this->libelleAnglais !== null) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if ($this->libelle !== null) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if ($this->enseignementMutualise !== null) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if ($this->description !== null) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

        if ($this->objectifs !== null) {
            $remplissage->add();
        } else {
            $remplissage->add(0);
        }

//        if ($this->competences->isEmpty() === false) {
//            $remplissage->add();
//        } else {
//            $remplissage->add(0);
//        }
        //todo: ajouter MCCC et Apprentissages critiques pour le BUT

        return $remplissage;
    }

    public function getRemplissage(): Remplissage
    {
        $remplissage = new Remplissage();

        if (
            $this->remplissage !== null &&
            count($this->remplissage) > 0
            && array_key_exists('score', $this->remplissage)
            && array_key_exists('total', $this->remplissage)) {
            $remplissage->setScore($this->remplissage['score']);
            $remplissage->setTotal($this->remplissage['total']);
            $remplissage->pourcentage = $remplissage->calcul();
        }


        return $remplissage;
    }

    public function setRemplissage(?Remplissage $remplissage = null): static
    {
        if (null === $remplissage) {
            $remplissage = $this->remplissageBrut();
        }

        $this->remplissage = [
            'score' => $remplissage->score,
            'total' => $remplissage->total,
            'pourcentage' => $remplissage->calcul(),
        ];

        return $this;
    }

    public function suspendreRecalculRemplissage(): void
    {
        $this->recalculRemplissageSuspendu = true;
    }

    #[ORM\PreFlush]
    public function updateRemplissage(PreFlushEventArgs $args): void
    {
        if ($this->recalculRemplissageSuspendu || RemplissageSuspension::estSuspenduGlobalement()) {
            return;
        }

        $remplissage = $this->remplissageBrut();
        $this->setRemplissage($remplissage);
    }

    /**
     * @return string[]
     */
    public function getLangueDispense(): array
    {
        return empty($this->langueDispense) ? ['fr'] : $this->langueDispense;
    }

    /**
     * @param array<string|array<string, mixed>> $langueDispense
     */
    public function setLangueDispense(array $langueDispense): self
    {
        $this->langueDispense = self::normalizeLangueArray($langueDispense);

        return $this;
    }

    /**
     * @param string|array<string, mixed> $langueDispense
     */
    public function addLangueDispense(string|array $langueDispense): self
    {
        $code = self::normalizeLangueCode($langueDispense);
        if ($code !== null && !in_array($code, $this->langueDispense, true)) {
            $this->langueDispense[] = $code;
        }

        return $this;
    }

    /**
     * @param string|array<string, mixed> $langueDispense
     */
    public function removeLangueDispense(string|array $langueDispense): self
    {
        $code = self::normalizeLangueCode($langueDispense);
        if ($code !== null) {
            $this->langueDispense = array_values(array_diff($this->langueDispense, [$code]));
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public function getLangueSupport(): array
    {
        return empty($this->langueSupport) ? ['fr'] : $this->langueSupport;
    }

    /**
     * @param array<string|array<string, mixed>> $langueSupport
     */
    public function setLangueSupport(array $langueSupport): self
    {
        $this->langueSupport = self::normalizeLangueArray($langueSupport);

        return $this;
    }

    /**
     * @param string|array<string, mixed> $langueSupport
     */
    public function addLangueSupport(string|array $langueSupport): self
    {
        $code = self::normalizeLangueCode($langueSupport);
        if ($code !== null && !in_array($code, $this->langueSupport, true)) {
            $this->langueSupport[] = $code;
        }

        return $this;
    }

    /**
     * @param string|array<string, mixed> $langueSupport
     */
    public function removeLangueSupport(string|array $langueSupport): self
    {
        $code = self::normalizeLangueCode($langueSupport);
        if ($code !== null) {
            $this->langueSupport = array_values(array_diff($this->langueSupport, [$code]));
        }

        return $this;
    }

    /**
     * @param string|array<string, mixed> $langue
     */
    public static function normalizeLangueCode(string|array $langue): ?string
    {
        if (is_string($langue)) {
            $clean = strtolower(trim($langue));
            return $clean !== '' ? $clean : null;
        }

        if (isset($langue['codeIso']) && is_string($langue['codeIso']) && trim($langue['codeIso']) !== '') {
            $code = strtolower(trim($langue['codeIso']));
            return match ($code) {
                'ch' => 'zh',
                'fs' => 'fr',
                default => $code,
            };
        }

        if (isset($langue['libelle']) && is_string($langue['libelle'])) {
            $libelle = mb_strtolower(trim($langue['libelle']));
            return match ($libelle) {
                'anglais' => 'en',
                'espagnol' => 'es',
                'allemand' => 'de',
                'italien' => 'it',
                'portugais' => 'pt',
                'russe' => 'ru',
                'chinois' => 'zh',
                'néerlandais', 'neerlandais' => 'nl',
                'grec ancien' => 'el',
                'latin' => 'la',
                default => 'fr',
            };
        }

        return null;
    }

    /**
     * @param array<string|array<string, mixed>> $langues
     * @return string[]
     */
    public static function normalizeLangueArray(array $langues): array
    {
        $result = [];
        foreach ($langues as $langue) {
            $code = self::normalizeLangueCode($langue);
            if ($code !== null) {
                $result[] = $code;
            }
        }

        $filtered = array_values(array_unique(array_filter($result)));

        return empty($filtered) ? ['fr'] : $filtered;
    }

    public function getEtatSteps(): array
    {
        return $this->etatSteps ?? [];
    }

    public function setEtatSteps(array $etatSteps): self
    {
        $this->etatSteps = $etatSteps;

        return $this;
    }

    /**
     * @return Collection<int, ElementConstitutif>
     */
    public function getElementConstitutifs(): Collection
    {
        return $this->elementConstitutifs;
    }

    public function addElementConstitutif(ElementConstitutif $elementConstitutif): self
    {
        if (!$this->elementConstitutifs->contains($elementConstitutif)) {
            $this->elementConstitutifs->add($elementConstitutif);
            $elementConstitutif->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeElementConstitutif(ElementConstitutif $elementConstitutif): self
    {
        if ($this->elementConstitutifs->removeElement($elementConstitutif)) {
            // set the owning side to null (unless already changed)
            if ($elementConstitutif->getFicheMatiere() === $this) {
                $elementConstitutif->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getParcours(): ?Parcours
    {
        return $this->parcours;
    }

    public function setParcours(?Parcours $parcours): self
    {
        $this->parcours = $parcours;

        return $this;
    }

    /**
     * Stable persisted key, ready for configurable referential values.
     * The legacy enum accessor remains unchanged for existing consumers.
     */
    public function getModaliteEnseignementValue(): ?string
    {
        if ($this->modaliteEnseignementReferentiel !== null) {
            return $this->modaliteEnseignementReferentiel;
        }

        return $this->modaliteEnseignement === null
            ? null
            : \App\Referentiel\ModaliteEnseignement::key($this->modaliteEnseignement);
    }

    /**
     * Write a configurable key without losing the existing legacy column.
     * The legacy enum is only updated when the key has an exact enum match.
     */
    public function setModaliteEnseignementValue(?string $key): self
    {
        $this->modaliteEnseignementReferentiel = $key;
        $this->modaliteEnseignement = $key === null ? null : \App\Referentiel\ModaliteEnseignement::legacyCase($key);

        return $this;
    }

    /**
     * @deprecated Use getModaliteEnseignementValue() instead. Returns null for custom referential values.
     */
    public function getModaliteEnseignement(): ?ModaliteEnseignementEnum
    {
        if ($this->modaliteEnseignementReferentiel !== null) {
            return \App\Referentiel\ModaliteEnseignement::legacyCase($this->modaliteEnseignementReferentiel);
        }

        return $this->modaliteEnseignement ?? ModaliteEnseignementEnum::NON_DEFINI;
    }

    /**
     * @deprecated Use setModaliteEnseignementValue() instead.
     */
    public function setModaliteEnseignement(?ModaliteEnseignementEnum $modaliteEnseignement): self
    {
        $this->modaliteEnseignement = $modaliteEnseignement;
        if ($modaliteEnseignement !== null || \App\Referentiel\ModaliteEnseignement::legacyCase($this->modaliteEnseignementReferentiel) !== null) {
            $this->modaliteEnseignementReferentiel = $modaliteEnseignement === null ? null : (string) $modaliteEnseignement->value;
        }

        return $this;
    }

    public function isIsCmPresentielMutualise(): ?bool
    {
        return $this->isCmPresentielMutualise ?? false;
    }

    public function setIsCmPresentielMutualise(?bool $isCmPresentielMutualise): self
    {
        $this->isCmPresentielMutualise = $isCmPresentielMutualise;

        return $this;
    }

    public function isIsTdPresentielMutualise(): ?bool
    {
        return $this->isTdPresentielMutualise ?? false;
    }

    public function setIsTdPresentielMutualise(?bool $isTdPresentielMutualise): self
    {
        $this->isTdPresentielMutualise = $isTdPresentielMutualise;

        return $this;
    }

    public function isIsTpPresentielMutualise(): ?bool
    {
        return $this->isTpPresentielMutualise ?? false;
    }

    public function setIsTpPresentielMutualise(?bool $isTpPresentielMutualise): self
    {
        $this->isTpPresentielMutualise = $isTpPresentielMutualise;

        return $this;
    }

    public function isIsCmDistancielMutualise(): ?bool
    {
        return $this->isCmDistancielMutualise ?? false;
    }

    public function setIsCmDistancielMutualise(?bool $isCmDistancielMutualise): self
    {
        $this->isCmDistancielMutualise = $isCmDistancielMutualise;

        return $this;
    }

    public function isIsTdDistancielMutualise(): ?bool
    {
        return $this->isTdDistancielMutualise ?? false;
    }

    public function setIsTdDistancielMutualise(?bool $isTdDistancielMutualise): self
    {
        $this->isTdDistancielMutualise = $isTdDistancielMutualise;

        return $this;
    }

    public function isIsTpDistancielMutualise(): ?bool
    {
        return $this->isTpDistancielMutualise ?? false;
    }

    public function setIsTpDistancielMutualise(?bool $isTpDistancielMutualise): self
    {
        $this->isTpDistancielMutualise = $isTpDistancielMutualise;

        return $this;
    }

    /**
     * @return Collection<int, FicheMatiereMutualisable>
     */
    public function getFicheMatiereParcours(): Collection
    {
        return $this->ficheMatiereParcours;
    }

    public function addFicheMatiereParcour(FicheMatiereMutualisable $ficheMatiereParcour): self
    {
        if (!$this->ficheMatiereParcours->contains($ficheMatiereParcour)) {
            $this->ficheMatiereParcours->add($ficheMatiereParcour);
            $ficheMatiereParcour->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeFicheMatiereParcour(FicheMatiereMutualisable $ficheMatiereParcour): self
    {
        if ($this->ficheMatiereParcours->removeElement($ficheMatiereParcour)) {
            // set the owning side to null (unless already changed)
            if ($ficheMatiereParcour->getFicheMatiere() === $this) {
                $ficheMatiereParcour->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getSigle(): ?string
    {
        return $this->sigle;
    }

    public function setSigle(?string $sigle): self
    {
        $this->sigle = $sigle;

        return $this;
    }

    #[Groups(['fiche_matiere:read'])]
    public function getDisplay(): ?string
    {
        $texte = $this->getLibelle();
        if ($this->sigle !== null && trim($this->sigle) !== '') {
            $texte .= ' | ' . $this->sigle;
        }

        if ($this->getFicheMatiereParcours()->count() > 0) {
            $texte .= ' (mutualisée)';
        }

        if ($this->isHorsDiplome() === true) {
            $texte .= ' (hors diplôme)';
        }

        return $texte;
    }

    public function getTypeMatiere(): ?string
    {
        return $this->typeMatiere ?? self::TYPE_MATIERE_COURS;
    }

    public function setTypeMatiere(?string $typeMatiere): self
    {
        $this->typeMatiere = $typeMatiere;

        return $this;
    }

    /**
     * @return Collection<int, HistoriqueFicheMatiere>
     */
    public function getHistoriqueFicheMatieres(): Collection
    {
        return $this->historiqueFicheMatieres;
    }

    public function addHistoriqueFicheMatiere(HistoriqueFicheMatiere $historiqueFicheMatiere): static
    {
        if (!$this->historiqueFicheMatieres->contains($historiqueFicheMatiere)) {
            $this->historiqueFicheMatieres->add($historiqueFicheMatiere);
            $historiqueFicheMatiere->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeHistoriqueFicheMatiere(HistoriqueFicheMatiere $historiqueFicheMatiere): static
    {
        if ($this->historiqueFicheMatieres->removeElement($historiqueFicheMatiere)) {
            // set the owning side to null (unless already changed)
            if ($historiqueFicheMatiere->getFicheMatiere() === $this) {
                $historiqueFicheMatiere->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getVolumeCmPresentiel(): ?float
    {
        return $this->volumeCmPresentiel ?? 0;
    }

    public function setVolumeCmPresentiel(?float $volumeCmPresentiel = 0.0): self
    {
        $this->volumeCmPresentiel = $volumeCmPresentiel;

        return $this;
    }

    public function getVolumeTdPresentiel(): ?float
    {
        return $this->volumeTdPresentiel ?? 0;
    }

    public function setVolumeTdPresentiel(?float $volumeTdPresentiel = 0.0): self
    {
        $this->volumeTdPresentiel = $volumeTdPresentiel;

        return $this;
    }

    public function getVolumeTpPresentiel(): ?float
    {
        return $this->volumeTpPresentiel ?? 0;
    }

    public function setVolumeTpPresentiel(?float $volumeTpPresentiel = 0.0): self
    {
        $this->volumeTpPresentiel = $volumeTpPresentiel;

        return $this;
    }

    public function getVolumeTe(): ?float
    {
        return $this->volumeTe ?? 0;
    }

    public function setVolumeTe(?float $volumeTe = 0.0): self
    {
        $this->volumeTe = $volumeTe;

        return $this;
    }

    public function getEtatMccc(): ?string
    {
        return $this->etatMccc;
    }

    public function setEtatMccc(?string $etatMccc): static
    {
        $this->etatMccc = $etatMccc;

        return $this;
    }

    /**
     * @return Collection<int, Mccc>
     */
    public function getMcccs(): Collection
    {
        return $this->mcccs;
    }

    public function addMccc(Mccc $mccc): static
    {
        if (!$this->mcccs->contains($mccc)) {
            $this->mcccs->add($mccc);
            $mccc->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeMccc(Mccc $mccc): static
    {
        if ($this->mcccs->removeElement($mccc)) {
            // set the owning side to null (unless already changed)
            if ($mccc->getFicheMatiere() === $this) {
                $mccc->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function etatStructure(): string
    {
        $cmPresentiel = $this->volumeCmPresentiel ?? 0.0;
        $tdPresentiel = $this->volumeTdPresentiel ?? 0.0;
        $tpPresentiel = $this->volumeTpPresentiel ?? 0.0;
        $cmDistanciel = $this->volumeCmDistanciel ?? 0.0;
        $tdDistanciel = $this->volumeTdDistanciel ?? 0.0;
        $tpDistanciel = $this->volumeTpDistanciel ?? 0.0;
        $volumeTe = $this->volumeTe ?? 0.0;

        $nbHeures = $cmPresentiel + $tdPresentiel + $tpPresentiel + $volumeTe + $cmDistanciel + $tdDistanciel + $tpDistanciel;

        if ($nbHeures === 0.0 && $this->isSansHeures() === false) {
            return 'À compléter';
        }

        return 'Complet';
    }

    /**
     * @return Collection<int, ButApprentissageCritique>
     */
    public function getApprentissagesCritiques(): Collection
    {
        return $this->apprentissagesCritiques;
    }

    public function addApprentissagesCritique(ButApprentissageCritique $apprentissagesCritique): static
    {
        if (!$this->apprentissagesCritiques->contains($apprentissagesCritique)) {
            $this->apprentissagesCritiques->add($apprentissagesCritique);
        }

        return $this;
    }

    public function removeApprentissagesCritique(ButApprentissageCritique $apprentissagesCritique): static
    {
        $this->apprentissagesCritiques->removeElement($apprentissagesCritique);

        return $this;
    }

    public function getSemestre(): int
    {
        if ($this->getElementConstitutifs()->count() > 0) {
            return $this->getElementConstitutifs()->first()->getUe()?->getSemestre()?->getOrdre();
        }
        return 0;
    }

    public function getVolumeEtudiant(): float
    {
        return $this->getVolumeCmPresentiel() + $this->getVolumeTdPresentiel() + $this->getVolumeTpPresentiel() + $this->getVolumeTe();
    }

    public function isSansNote(): ?bool
    {
        return $this->sansNote;
    }

    public function setSansNote(?bool $sansNote): static
    {
        $this->sansNote = $sansNote;

        return $this;
    }

    public function isSansHeures(): ?bool
    {
        return $this->sansHeures ?? false;
    }

    public function setSansHeures(?bool $sansHeures): static
    {
        $this->sansHeures = $sansHeures;

        return $this;
    }

    public function getVolumeCmDistanciel(): ?float
    {
        return $this->volumeCmDistanciel ?? 0;
    }

    public function setVolumeCmDistanciel(?float $volumeCmDistanciel): static
    {
        $this->volumeCmDistanciel = $volumeCmDistanciel;

        return $this;
    }

    public function getVolumeTdDistanciel(): ?float
    {
        return $this->volumeTdDistanciel ?? 0;
    }

    public function setVolumeTdDistanciel(?float $volumeTdDistanciel): static
    {
        $this->volumeTdDistanciel = $volumeTdDistanciel;

        return $this;
    }

    public function getVolumeTpDistanciel(): ?float
    {
        return $this->volumeTpDistanciel ?? 0;
    }

    public function setVolumeTpDistanciel(?float $volumeTpDistanciel): static
    {
        $this->volumeTpDistanciel = $volumeTpDistanciel;

        return $this;
    }

    public function getTypeMccc(): ?string
    {
        return $this->typeMccc;
    }

    public function setTypeMccc(?string $typeMccc): static
    {
        $this->typeMccc = $typeMccc;

        return $this;
    }

    public function isHorsDiplome(): ?bool
    {
        return $this->horsDiplome ?? false;
    }

    public function setHorsDiplome(?bool $horsDiplome): static
    {
        $this->horsDiplome = $horsDiplome;

        return $this;
    }

    public function getTypeDiplome(): ?TypeDiplome
    {
        return $this->typeDiplome;
    }

    public function setTypeDiplome(?TypeDiplome $typeDiplome): static
    {
        $this->typeDiplome = $typeDiplome;

        return $this;
    }

    public function isVolumesHorairesImpose(): ?bool
    {
        return $this->volumesHorairesImpose ?? false;
    }

    public function setVolumesHorairesImpose(?bool $volumesHorairesImpose): static
    {
        $this->volumesHorairesImpose = $volumesHorairesImpose;

        return $this;
    }

    public function isEctsImpose(): ?bool
    {
        return $this->ectsImpose ?? false;
    }

    public function setEctsImpose(?bool $ectsImpose): static
    {
        $this->ectsImpose = $ectsImpose;

        return $this;
    }

    public function isMcccImpose(): ?bool
    {
        return $this->mcccImpose ?? false;
    }

    public function setMcccImpose(?bool $mcccImpose): static
    {
        $this->mcccImpose = $mcccImpose;

        return $this;
    }

    public function getEcts(): ?float
    {
        return $this->ects;
    }

    public function setEcts(?float $ects): static
    {
        $this->ects = $ects;

        return $this;
    }

    /**
     * @return Collection<int, Composante>
     */
    public function getComposante(): Collection
    {
        return $this->composante;
    }

    public function addComposante(Composante $composante): static
    {
        if (!$this->composante->contains($composante)) {
            $this->composante->add($composante);
        }

        return $this;
    }

    public function removeComposante(Composante $composante): static
    {
        $this->composante->removeElement($composante);

        return $this;
    }

    /**
     * @return Collection<int, CommentaireFicheMatiere>
     */
    public function getCommentaires(): Collection
    {
        return $this->commentaires;
    }

    public function addCommentaire(CommentaireFicheMatiere $commentaireFicheMatiere): static
    {
        if (!$this->commentaires->contains($commentaireFicheMatiere)) {
            $this->commentaires->add($commentaireFicheMatiere);
            $commentaireFicheMatiere->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeCommentaire(CommentaireFicheMatiere $commentaireFicheMatiere): static
    {
        if ($this->commentaires->removeElement($commentaireFicheMatiere)) {
            // set the owning side to null (unless already changed)
            if ($commentaireFicheMatiere->getFicheMatiere() === $this) {
                $commentaireFicheMatiere->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getEtatFiche(): ?array
    {
        return $this->etatFiche ?? [];
    }

    public function setEtatFiche(?array $etatFiche): static
    {
        $this->etatFiche = $etatFiche;

        return $this;
    }

    public function isModifiable(): bool
    {
        if ($this->etatFiche === null || $this->etatFiche === []) {
            return true;
        }

        return array_key_exists('en_cours_redaction', $this->etatFiche)
            || in_array('en_cours_redaction', $this->etatFiche, true);
    }

    public function isOuverte(): bool
    {
        return $this->isModifiable();
    }

    /**
     * @return string[]
     */
    public function getLanguesSupportsArray(string $locale = 'fr'): array
    {
        return array_map(
            static fn(string $code): string => Languages::exists($code) ? Languages::getName($code, $locale) : $code,
            $this->langueSupport
        );
    }

    /**
     * @return string[]
     */
    public function getLanguesDispenseArray(string $locale = 'fr'): array
    {
        return array_map(
            static fn(string $code): string => Languages::exists($code) ? Languages::getName($code, $locale) : $code,
            $this->langueDispense
        );
    }

    public function getCodeApogee(): ?string
    {
        return $this->codeApogee;
    }

    public function setCodeApogee(?string $codeApogee): static
    {
        $this->codeApogee = $codeApogee;

        return $this;
    }

    /**
     * @return Collection<int, FicheMatiereVersioning>
     */
    public function getFicheMatiereVersionings(): Collection
    {
        return $this->ficheMatiereVersionings;
    }

    public function addFicheMatiereVersioning(FicheMatiereVersioning $ficheMatiereVersioning): static
    {
        if (!$this->ficheMatiereVersionings->contains($ficheMatiereVersioning)) {
            $this->ficheMatiereVersionings->add($ficheMatiereVersioning);
            $ficheMatiereVersioning->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeFicheMatiereVersioning(FicheMatiereVersioning $ficheMatiereVersioning): static
    {
        if ($this->ficheMatiereVersionings->removeElement($ficheMatiereVersioning)) {
            // set the owning side to null (unless already changed)
            if ($ficheMatiereVersioning->getFicheMatiere() === $this) {
                $ficheMatiereVersioning->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getTypeApogee(): ?string
    {
        return $this->typeApogee ?? self::MATI;
    }

    public function setTypeApogee(?string $typeApogee): static
    {
        $this->typeApogee = $typeApogee ?? self::MATI;

        return $this;
    }

    public function getEtatValidation(): ?array
    {
        return $this->getEtatFiche();
    }

    public function isQuitus(): ?bool
    {
        return $this->quitus ?? false;
    }

    public function setQuitus(?bool $quitus): self
    {
        $this->quitus = $quitus;

        return $this;
    }

    public function getFicheMatiereOrigineCopie(): ?self
    {
        return $this->ficheMatiereOrigineCopie;
    }

    public function setFicheMatiereOrigineCopie(?self $ficheMatiereOrigineCopie): static
    {
        $this->ficheMatiereOrigineCopie = $ficheMatiereOrigineCopie;

        return $this;
    }

    public function getFicheMatiereCopieAnneeUniversitaire(): ?self
    {
        return $this->ficheMatiereCopieAnneeUniversitaire;
    }

    public function setFicheMatiereCopieAnneeUniversitaire(?self $ficheMatiereCopieAnneeUniversitaire): static
    {
        // unset the owning side of the relation if necessary
        if ($ficheMatiereCopieAnneeUniversitaire === null && $this->ficheMatiereCopieAnneeUniversitaire !== null) {
            $this->ficheMatiereCopieAnneeUniversitaire->setFicheMatiereOrigineCopie(null);
        }

        // set the owning side of the relation if necessary
        if ($ficheMatiereCopieAnneeUniversitaire !== null && $ficheMatiereCopieAnneeUniversitaire->getFicheMatiereOrigineCopie() !== $this) {
            $ficheMatiereCopieAnneeUniversitaire->setFicheMatiereOrigineCopie($this);
        }

        $this->ficheMatiereCopieAnneeUniversitaire = $ficheMatiereCopieAnneeUniversitaire;

        return $this;
    }

    public function getCampagneCollecte(): ?CampagneCollecte
    {
        return $this->campagneCollecte;
    }

    public function setCampagneCollecte(?CampagneCollecte $campagneCollecte): static
    {
        $this->campagneCollecte = $campagneCollecte;

        return $this;
    }

    /**
     * Méthode appelée lors de la duplication de l'année universitaire
     */
    public function prepareCloneForNewAnnee() : void {
        // On initialise à vide, pour remplir selon le besoin
        $this->competences = new ArrayCollection();
        $this->apprentissagesCritiques = new ArrayCollection();
    }

    public function getTotalHeures() : float
    {
        return $this->getVolumeCmPresentiel() + $this->getVolumeTdPresentiel() + $this->getVolumeTpPresentiel() + $this->getVolumeTe() + $this->getVolumeCmDistanciel() + $this->getVolumeTpDistanciel() + $this->getVolumeTpDistanciel();
    }

    public function getQuitusText(): ?string
    {
        return $this->quitusText;
    }

    public function setQuitusText(?string $quitusText): static
    {
        $this->quitusText = $quitusText;

        return $this;
    }

    public function isCmPresentielMutualise(): ?bool
    {
        return $this->isCmPresentielMutualise;
    }

    public function isTdPresentielMutualise(): ?bool
    {
        return $this->isTdPresentielMutualise;
    }

    public function isTpPresentielMutualise(): ?bool
    {
        return $this->isTpPresentielMutualise;
    }

    public function isCmDistancielMutualise(): ?bool
    {
        return $this->isCmDistancielMutualise;
    }

    public function isTdDistancielMutualise(): ?bool
    {
        return $this->isTdDistancielMutualise;
    }

    public function isTpDistancielMutualise(): ?bool
    {
        return $this->isTpDistancielMutualise;
    }

    /**
     * @return Collection<int, FicheMatiere>
     */
    public function getFicheMatiereTabStates(): Collection
    {
        return $this->ficheMatiereTabStates;
    }

    public function addFicheMatiereTabState(FicheMatiereTabState $ficheMatiereTabState): static
    {
        if (!$this->ficheMatiereTabStates->contains($ficheMatiereTabState)) {
            $this->ficheMatiereTabStates->add($ficheMatiereTabState);
            $ficheMatiereTabState->setFicheMatiere($this);
        }

        return $this;
    }

    public function removeFicheMatiereTabState(FicheMatiereTabState $ficheMatiereTabState): static
    {
        if ($this->ficheMatiereTabStates->removeElement($ficheMatiereTabState)) {
            // set the owning side to null (unless already changed)
            if ($ficheMatiereTabState->getFicheMatiere() === $this) {
                $ficheMatiereTabState->setFicheMatiere(null);
            }
        }

        return $this;
    }

    public function getCoherenceAnalyse(): ?CoherenceAnalyse
    {
        return $this->coherenceAnalyse;
    }

    public function setCoherenceAnalyse(?CoherenceAnalyse $coherenceAnalyse): static
    {
        if ($coherenceAnalyse === null && $this->coherenceAnalyse !== null) {
            $this->coherenceAnalyse->setFicheMatiere(null);
        }

        if ($coherenceAnalyse !== null && $coherenceAnalyse->getFicheMatiere() !== $this) {
            $coherenceAnalyse->setFicheMatiere($this);
        }

        $this->coherenceAnalyse = $coherenceAnalyse;

        return $this;
    }
}
