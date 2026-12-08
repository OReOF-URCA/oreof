<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Entity/Parcours.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/03/2023 22:08
 */

namespace App\Entity;

use App\Classes\verif\ParcoursValide;
use App\DTO\Remplissage;
use App\DTO\StatsFichesMatieresParcours;
use App\Entity\Traits\LifeCycleTrait;
use App\Enums\ModaliteEnseignementEnum;
use App\Enums\NiveauLangueEnum;
use App\Enums\RegimeInscriptionEnum;
use App\Enums\TypeModificationDpeEnum;
use App\Enums\TypeParcoursEnum;
use App\Enums\DureeParcoursUniteEnum;
use App\Repository\ParcoursRepository;
use App\Service\Offre\RemplissageSuspension;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: ParcoursRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Parcours
{
    use LifeCycleTrait;

    public const PARCOURS_DEFAUT = 'Parcours par défaut';

    #[Groups(['fiche_matiere_versioning_ec_parcours', 'DTO_json_versioning'])]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Groups(['parcours_json_versioning', 'fiche_matiere_versioning', 'fiche_matiere_versioning_ec_parcours'])]
    #[ORM\Column(length: 255)]
    private ?string $libelle = null;

    #[Groups(['parcours_json_versioning', 'fiche_matiere_versioning'])]
    #[ORM\ManyToOne(targetEntity: Formation::class, cascade: ['persist'], fetch: 'EAGER', inversedBy: 'parcours')]
    private ?Formation $formation;

    #[Groups('parcours_json_versioning')]
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: BlocCompetence::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['ordre' => 'ASC'])]
    private Collection $blocCompetences;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $contenuFormation = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $objectifsParcours = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resultatsAttendus = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rythmeFormationTexte = null;

    #[ORM\ManyToOne]
    private ?Ville $ville = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?bool $hasStage = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $stageText = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?float $nbHeuresStages;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?bool $hasProjet = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $projetText = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?float $nbHeuresProjet;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?bool $hasMemoire = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $memoireText = null;

    #[Groups(['parcours_json_versioning', 'DTO_json_versioning'])]
    #[ORM\Column(type: Types::INTEGER, nullable: true, enumType: ModaliteEnseignementEnum::class)]
    private ?ModaliteEnseignementEnum $modalitesEnseignement = ModaliteEnseignementEnum::NON_DEFINI;

    /** Canonical referential key (nullable until backfilled from the legacy column). */
    #[Groups(['parcours_json_versioning', 'DTO_json_versioning'])]
    #[ORM\Column(name: 'modalitesEnseignement_referentiel', length: 100, nullable: true)]
    private ?string $modalitesEnseignementReferentiel = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $prerequis = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $poursuitesEtudes = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $debouches = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?array $codesRome = [];

    #[Groups('parcours_json_versioning')]
    #[ORM\ManyToOne]
    private ?RythmeFormation $rythmeFormation = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: SemestreParcours::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['ordre' => 'ASC'])]
    private Collection $semestreParcours;

    #[Groups('parcours_json_versioning')]
    #[ORM\ManyToOne]
    private ?Composante $composanteInscription = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    /** @deprecated Conservé pour la transition (campagnes précédentes). La donnée officielle est désormais portée par Annee. */
    private ?array $regimeInscription = [];

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $modalitesAlternance = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\ManyToOne]
    private ?User $respParcours = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    /** @deprecated */
    private ?string $coordSecretariat = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?bool $hasSituationPro = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $situationProText = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(nullable: true)]
    private ?float $nbHeuresSituationPro = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\ManyToOne]
    private ?Ville $localisation = null;

    #[ORM\Column(length: 15, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $sigle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $maquettePdf = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $maquettePdfNomOriginal = null;

    #[ORM\Column]
    private ?array $etatSteps = [];

    #[ORM\Column(nullable: true)]
    private ?array $etatParcours = [];

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: FicheMatiere::class)]
    private Collection $ficheMatieres;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: FicheMatiereMutualisable::class)]
    private Collection $ficheMatiereParcours;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: SemestreMutualisable::class)]
    private Collection $semestreMutualisables;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: UeMutualisable::class)]
    private Collection $ueMutualisables;

    #[Groups('parcours_json_versioning')]
    #[ORM\ManyToOne(inversedBy: 'coParcours')]
    private ?User $coResponsable = null;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'parcoursEnfants')]
    private ?self $parcoursParent = null;

    #[ORM\OneToMany(mappedBy: 'parcoursParent', targetEntity: self::class)]
    private Collection $parcoursEnfants;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: HistoriqueParcours::class)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    private Collection $historiqueParcours;

    #[ORM\Column(nullable: true)]
    private ?array $remplissage = [];

    /** Non persisté : voir suspendreRecalculRemplissage(). */
    private bool $recalculRemplissageSuspendu = false;

    #[ORM\Column(nullable: true)]
    private ?array $etatsFichesMatieres = [];

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: ElementConstitutif::class, cascade: ['persist'])]
    private Collection $elementConstitutifs;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: CommentaireParcours::class)]
    private Collection $commentaires;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: ParcoursVersioning::class)]
    private Collection $parcoursVersionings;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    /** @deprecated */
    #[Groups('parcours_json_versioning')]
    private ?string $modalitesAdmission = null;

    #[ORM\Column(length: 1, nullable: true)]
    private ?string $codeApogee = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $descriptifHautPageAutomatique = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $descriptifHautPage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $descriptifBasPage = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $codeRNCP = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups('parcours_json_versioning')]
    private ?string $lienCourt = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(length: 20, nullable: true, enumType: TypeParcoursEnum::class)]
    private ?TypeParcoursEnum $typeParcours = null;

    #[Groups('parcours_json_versioning')]
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: Contact::class, cascade: ['persist'])]
    private Collection $contacts;

    #[ORM\Column(length: 1, nullable: true)]
    private ?string $codeApogeeNumeroVersion = "1";

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: DpeParcours::class, cascade: ['persist'])]
    #[ORM\OrderBy(['created' => 'DESC'])]
    private Collection $dpeParcours;

    #[ORM\ManyToOne(targetEntity: self::class)]
    private ?self $parcoursOrigine = null; //ne devrait pas changer mais plus cohérent de le mettre ici

    #[ORM\Column(length: 1, nullable: true)]
    private ?string $codeMentionApogee = null;

    #[ORM\Column(type: Types::STRING, length: 5, enumType: NiveauLangueEnum::class)]
    #[Groups('parcours_json_versioning')]
    private ?NiveauLangueEnum $niveauFrancais;

    #[ORM\Column(name: 'niveau_francais_referentiel', length: 20, nullable: true)]
    #[Groups(['parcours_json_versioning', 'DTO_json_versioning'])]
    private ?string $niveauFrancaisReferentiel = null;

    /** @var Parcours $parcoursOrigineCopie Référence le parcours d'origine, depuis la copie */
    #[ORM\OneToOne(targetEntity: self::class, cascade: ['persist'])]
    private ?self $parcoursOrigineCopie = null;

    /** @var Parcours $parcoursCopieAnneeUniversitaire Référence l'élément copié, depuis le parcours d'origine */
    private ?self $parcoursCopieAnneeUniversitaire = null;

    /**
     * @var Collection<int, UserProfil>
     */
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: UserProfil::class)]
    private Collection $userProfils;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: DpeDemande::class, cascade: ['persist'])]
    private Collection $dpeDemandes;

    #[Groups('parcours_json_versioning')]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $motsCles = null;

    /**
     * @var Collection<int, Annee>
     */
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: Annee::class)]
    #[ORM\OrderBy(['ordre' => 'ASC'])]
    private Collection $annees;

    #[ORM\Column(nullable: true)]
    private ?float $dureeParcours = null;

    #[ORM\Column(length: 20, nullable: true, enumType: DureeParcoursUniteEnum::class)]
    private ?DureeParcoursUniteEnum $dureeParcoursUnite = null;

    #[ORM\Column(name: 'duree_parcours_unite_referentiel', length: 50, nullable: true)]
    #[Groups(['parcours_json_versioning', 'DTO_json_versioning'])]
    private ?string $dureeParcoursUniteReferentiel = null;

    /**
     * @var Collection<int, ChangeParcours>
     */
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: ChangeParcours::class)]
    private Collection $changeParcours;

    /**
     * @var Collection<int, ParcoursTabState>
     */
    #[ORM\OneToMany(mappedBy: 'parcours', targetEntity: ParcoursTabState::class)]
    private Collection $parcoursTabStates;

    #[ORM\Column(nullable: true)]
    private ?int $semestreDebut = null;

    #[ORM\Column(nullable: true)]
    private ?int $semestreFin = null;

    #[ORM\Column(nullable: true)]
    private ?array $logo = [];

    /**
     * @var Collection<int, ParcoursRamification>
     */
    #[ORM\OneToMany(mappedBy: 'parcoursCible', targetEntity: ParcoursRamification::class)]
    private Collection $parcoursCibleRamifications;

    #[ORM\OneToOne(mappedBy: 'parcours', targetEntity: CoherenceAnalyse::class)]
    private ?CoherenceAnalyse $coherenceAnalyse = null;

    public function __construct(?Formation $formation = null)
    {
        $this->formation = $formation;
        $this->blocCompetences = new ArrayCollection();
        $this->semestreParcours = new ArrayCollection();
        $this->dpeDemandes = new ArrayCollection();

        for ($i = 1; $i <= 6; $i++) {
            $this->etatSteps[$i] = false;
        }
        $this->ficheMatieres = new ArrayCollection();
        $this->ficheMatiereParcours = new ArrayCollection();
        $this->semestreMutualisables = new ArrayCollection();
        $this->ueMutualisables = new ArrayCollection();
        $this->parcoursEnfants = new ArrayCollection();
        $this->historiqueParcours = new ArrayCollection();
        $this->elementConstitutifs = new ArrayCollection();
        $this->commentaires = new ArrayCollection();
        $this->parcoursVersionings = new ArrayCollection();
        $this->contacts = new ArrayCollection();
        $this->dpeParcours = new ArrayCollection();
        $this->niveauFrancais = NiveauLangueEnum::B2;
        $this->niveauFrancaisReferentiel = 'B2';
        $this->userProfils = new ArrayCollection();
        $this->annees = new ArrayCollection();
        $this->changeParcours = new ArrayCollection();
        $this->parcoursTabStates = new ArrayCollection();
        $this->parcoursCibleRamifications = new ArrayCollection();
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

    public function getFormation(): ?Formation
    {
        return $this->formation;
    }

    public function setFormation(?Formation $formation): self
    {
        $this->formation = $formation;

        return $this;
    }

    /**
     * @return Collection<int, BlocCompetence>
     */
    public function getBlocCompetences(): Collection
    {
        return $this->blocCompetences;
    }

    public function addBlocCompetence(BlocCompetence $blocCompetence): self
    {
        if (!$this->blocCompetences->contains($blocCompetence)) {
            $this->blocCompetences->add($blocCompetence);
            $blocCompetence->setParcours($this);
        }

        return $this;
    }

    public function removeBlocCompetence(BlocCompetence $blocCompetence): self
    {
        // set the owning side to null (unless already changed)
        if ($this->blocCompetences->removeElement($blocCompetence) && $blocCompetence->getParcours() === $this) {
            $blocCompetence->setParcours(null);
        }

        return $this;
    }

    public function getVille(): ?Ville
    {
        return $this->ville;
    }

    public function setVille(?Ville $ville): self
    {
        $this->ville = $ville;

        return $this;
    }

    public function getContenuFormation(): ?string
    {
        return $this->contenuFormation;
    }

    public function setContenuFormation(?string $contenuFormation): self
    {
        $this->contenuFormation = $contenuFormation;

        return $this;
    }

    public function getResultatsAttendus(): ?string
    {
        return $this->resultatsAttendus;
    }

    public function setResultatsAttendus(?string $resultatsAttendus): self
    {
        $this->resultatsAttendus = $resultatsAttendus;

        return $this;
    }

    public function getRythmeFormationTexte(): ?string
    {
        return $this->rythmeFormationTexte;
    }

    public function setRythmeFormationTexte(?string $rythmeFormationTexte): self
    {
        $this->rythmeFormationTexte = $rythmeFormationTexte;

        return $this;
    }

    public function isHasStage(): ?bool
    {
        return $this->hasStage;
    }

    public function setHasStage(?bool $hasStage): self
    {
        $this->hasStage = $hasStage;

        return $this;
    }

    public function getStageText(): ?string
    {
        return $this->stageText;
    }

    public function setStageText(?string $stageText): self
    {
        $this->stageText = $stageText;

        return $this;
    }

    public function getNbHeuresStages(): ?float
    {
        return $this->nbHeuresStages ?? null;
    }

    public function setNbHeuresStages(?float $nbHeuresStages): self
    {
        $this->nbHeuresStages = $nbHeuresStages;

        return $this;
    }

    public function isHasProjet(): ?bool
    {
        return $this->hasProjet;
    }

    public function setHasProjet(?bool $hasProjet): self
    {
        $this->hasProjet = $hasProjet;

        return $this;
    }

    public function getProjetText(): ?string
    {
        return $this->projetText;
    }

    public function setProjetText(?string $projetText): self
    {
        $this->projetText = $projetText;

        return $this;
    }

    public function getNbHeuresProjet(): ?float
    {
        return $this->nbHeuresProjet ?? null;
    }

    public function setNbHeuresProjet(?float $nbHeuresProjet): self
    {
        $this->nbHeuresProjet = $nbHeuresProjet;

        return $this;
    }

    public function isHasMemoire(): ?bool
    {
        return $this->hasMemoire;
    }

    public function setHasMemoire(?bool $hasMemoire): self
    {
        $this->hasMemoire = $hasMemoire;

        return $this;
    }

    public function getMemoireText(): ?string
    {
        return $this->memoireText;
    }

    public function setMemoireText(?string $memoireText): self
    {
        $this->memoireText = $memoireText;

        return $this;
    }

    /**
     * Stable persisted key, ready for configurable referential values.
     * The legacy enum accessor remains unchanged for existing consumers.
     */
    public function getModalitesEnseignementValue(): ?string
    {
        if ($this->modalitesEnseignementReferentiel !== null) {
            return $this->modalitesEnseignementReferentiel;
        }

        return $this->modalitesEnseignement === null
            ? null
            : \App\Referentiel\ModaliteEnseignement::key($this->modalitesEnseignement);
    }

    /**
     * Write a configurable key without losing the existing legacy column.
     * The legacy enum is only updated when the key has an exact enum match.
     */
    public function setModalitesEnseignementValue(?string $key): self
    {
        $this->modalitesEnseignementReferentiel = $key;
        $this->modalitesEnseignement = $key === null ? null : \App\Referentiel\ModaliteEnseignement::legacyCase($key);

        return $this;
    }

    /**
     * @deprecated Use getModalitesEnseignementValue() instead. Returns null for custom referential values.
     */
    public function getModalitesEnseignement(): ?ModaliteEnseignementEnum
    {
        if ($this->modalitesEnseignementReferentiel !== null) {
            return \App\Referentiel\ModaliteEnseignement::legacyCase($this->modalitesEnseignementReferentiel);
        }

        return $this->modalitesEnseignement;
    }

    /**
     * @deprecated Use setModalitesEnseignementValue() instead.
     */
    public function setModalitesEnseignement(?ModaliteEnseignementEnum $modalitesEnseignement): self
    {
        $this->modalitesEnseignement = $modalitesEnseignement;
        if ($modalitesEnseignement !== null || \App\Referentiel\ModaliteEnseignement::legacyCase($this->modalitesEnseignementReferentiel) !== null) {
            $this->modalitesEnseignementReferentiel = $modalitesEnseignement === null ? null : (string) $modalitesEnseignement->value;
        }

        return $this;
    }

    public function getPrerequis(): ?string
    {
        return $this->prerequis;
    }

    public function setPrerequis(?string $prerequis): self
    {
        $this->prerequis = $prerequis;

        return $this;
    }

    public function getPoursuitesEtudes(): ?string
    {
        return $this->poursuitesEtudes;
    }

    public function setPoursuitesEtudes(?string $poursuitesEtudes): self
    {
        $this->poursuitesEtudes = $poursuitesEtudes;

        return $this;
    }

    public function getDebouches(): ?string
    {
        return $this->debouches;
    }

    public function setDebouches(?string $debouches): self
    {
        $this->debouches = $debouches;

        return $this;
    }

    public function getCodesRome(): array
    {
        return $this->codesRome ?? [];
    }

    public function setCodesRome(?array $codesRome): self
    {
        $this->codesRome = $codesRome;

        return $this;
    }

    /**
     * @return string[]
     */
    public function getCodesRomeNormalized(): array
    {
        $codes = [];
        foreach ($this->getCodesRome() as $item) {
            $value = is_array($item) ? ($item['code'] ?? '') : (string)$item;
            if (is_string($value) && preg_match_all('/\\t/m', $value)) {
                $value = (string)preg_replace('/\\t/m', '', $value);
            }
            if (is_string($value) && preg_match('/([A-Za-z][0-9]{4})/', $value, $matches) === 1) {
                $codes[] = strtoupper($matches[1]);
            }
        }

        return array_values(array_unique($codes));
    }

    public function remplissageBrut(): Remplissage
    {
        if (null !== $this->getFormation()) {
            $verification = new ParcoursValide($this, $this->getFormation()->getTypeDiplome());
            $verification->valideParcours();

            return $verification->calcul();
        }
        return new Remplissage();
    }

    public function getRythmeFormation(): ?RythmeFormation
    {
        return $this->rythmeFormation;
    }

    public function setRythmeFormation(?RythmeFormation $rythmeFormation): self
    {
        $this->rythmeFormation = $rythmeFormation;

        return $this;
    }

    /**
     * @return Collection<int, SemestreParcours>
     */
    public function getSemestreParcours(): Collection
    {
        return $this->semestreParcours;
    }

    public function addSemestreParcour(SemestreParcours $semestreParcour): self
    {
        if (!$this->semestreParcours->contains($semestreParcour)) {
            $this->semestreParcours->add($semestreParcour);
            $semestreParcour->setParcours($this);
        }

        return $this;
    }

    public function removeSemestreParcour(SemestreParcours $semestreParcour): self
    {
        // set the owning side to null (unless already changed)
        if ($this->semestreParcours->removeElement($semestreParcour) && $semestreParcour->getParcours() === $this) {
            $semestreParcour->setParcours(null);
        }

        return $this;
    }

    public function getComposanteInscription(): ?Composante
    {
        if ($this->isParcoursDefaut() === true) {
            return $this->composanteInscription ?? $this->getFormation()?->getComposantesInscription()?->first();
        }
        return $this->composanteInscription;
    }

    public function setComposanteInscription(?Composante $composanteInscription): self
    {
        $this->composanteInscription = $composanteInscription;

        return $this;
    }

    public function getModalitesAlternance(): ?string
    {
        return $this->modalitesAlternance;
    }

    public function setModalitesAlternance(?string $modalitesAlternance): self
    {
        $this->modalitesAlternance = $modalitesAlternance;

        return $this;
    }

    /**
     * Retourne uniquement les régimes directement enregistrés en BDD sur ce parcours (valeur de transition).
     *
     * @return list<string>
     * @deprecated Méthode de transition interne. Utiliser getRegimeInscriptionValues() qui reconstruit dynamiquement depuis les années.
     */
    public function getDirectRegimeInscriptionValues(): array
    {
        return \App\Referentiel\RegimeInscription::normalize($this->regimeInscription ?? []);
    }

    /**
     * @deprecated Returns only legacy enum cases and drops custom referential values.
     *             Use getRegimeInscriptionValues() for all new consumers.
     * @return list<\App\Enums\RegimeInscriptionEnum>
     */
    public function getRegimeInscription(): array
    {
        return \App\Referentiel\RegimeInscription::legacyCases($this->getRegimeInscriptionValues());
    }

    /** @return list<string> */
    public function getRegimeInscriptionValues(): array
    {
        // 1. Reconstruire depuis les années si elles sont renseignées (seule donnée officielle)
        $regimesFromAnnees = [];
        foreach ($this->getAnnees() as $annee) {
            foreach ($annee->getDirectRegimeInscriptionValues() as $val) {
                $regimesFromAnnees[] = $val;
            }
        }

        if ($regimesFromAnnees !== []) {
            return \App\Referentiel\RegimeInscription::normalize($regimesFromAnnees);
        }

        // 2. Fallback transition : valeurs en BDD du parcours si existantes (campagnes précédentes non complétées)
        $direct = $this->getDirectRegimeInscriptionValues();
        if ($direct !== []) {
            return $direct;
        }

        // 3. Fallback transition : valeurs en BDD de la formation parente si existantes
        return $this->getFormation()?->getDirectRegimeInscriptionValues() ?? [];
    }

    public function hasRegimeInscription(string|RegimeInscriptionEnum $regime): bool
    {
        $val = $regime instanceof RegimeInscriptionEnum ? $regime->value : $regime;
        return in_array($val, $this->getRegimeInscriptionValues(), true);
    }

    /**
     * @deprecated Le régime d'inscription doit désormais être configuré sur chaque Annee (source officielle).
     */
    public function setRegimeInscription(?array $regimeInscription): self
    {
        $this->regimeInscription = $regimeInscription === null ? [] : \App\Referentiel\RegimeInscription::normalize($regimeInscription);

        return $this;
    }

    public function getRespParcours(): ?User
    {
        return $this->respParcours;
    }

    public function setRespParcours(?User $respParcours): self
    {
        $this->respParcours = $respParcours;

        return $this;
    }

    /** @deprecated */
    public function getCoordSecretariat(): ?string
    {
        return $this->coordSecretariat;
    }

    /** @deprecated */
    public function setCoordSecretariat(?string $coordSecretariat): self
    {
        $this->coordSecretariat = $coordSecretariat;

        return $this;
    }

    public function getNbHeuresSituationPro(): ?float
    {
        return $this->nbHeuresSituationPro;
    }

    public function setNbHeuresSituationPro(?float $nbHeuresSituationPro): self
    {
        $this->nbHeuresSituationPro = $nbHeuresSituationPro;

        return $this;
    }

    public function getLocalisation(): ?Ville
    {
        return $this->localisation;
    }

    public function setLocalisation(?Ville $localisation): self
    {
        $this->localisation = $localisation;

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

    public function getMaquettePdf(): ?string
    {
        return $this->maquettePdf;
    }

    public function setMaquettePdf(?string $maquettePdf): self
    {
        $this->maquettePdf = $maquettePdf;

        return $this;
    }

    public function getMaquettePdfNomOriginal(): ?string
    {
        return $this->maquettePdfNomOriginal;
    }

    public function setMaquettePdfNomOriginal(?string $maquettePdfNomOriginal): self
    {
        $this->maquettePdfNomOriginal = $maquettePdfNomOriginal;

        return $this;
    }

    public function getEtatStep(int $step): bool
    {
        if (array_key_exists($step, $this->getEtatSteps())) {
            return $this->getEtatSteps()[$step];
        }

        return false;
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

    public function getObjectifsParcours(): ?string
    {
        return $this->objectifsParcours;
    }

    public function setObjectifsParcours(?string $objectifsParcours): self
    {
        $this->objectifsParcours = $objectifsParcours;

        return $this;
    }

    public function isHasSituationPro(): ?bool
    {
        return $this->hasSituationPro;
    }

    public function setHasSituationPro(?bool $hasSituationPro): self
    {
        $this->hasSituationPro = $hasSituationPro;

        return $this;
    }

    public function getSituationProText(): ?string
    {
        return $this->situationProText;
    }

    public function setSituationProText(?string $situationProText): self
    {
        $this->situationProText = $situationProText;

        return $this;
    }

    public function getEtatParcours(): array
    {
        return $this->etatParcours ?? [];
    }

    public function setEtatParcours(?array $etatParcours): self
    {
        $this->etatParcours = $etatParcours;

        return $this;
    }

    public function isParcoursDefaut(): bool
    {
        return $this->libelle === self::PARCOURS_DEFAUT;
    }

    public function getTypeDiplome(): ?TypeDiplome
    {
        return $this->getFormation()?->getTypeDiplome();
    }

    /**
     * @return Collection<int, FicheMatiere>
     */
    public function getFicheMatieres(): Collection
    {
        return $this->ficheMatieres;
    }

    public function addFicheMatiere(FicheMatiere $ficheMatiere): self
    {
        if (!$this->ficheMatieres->contains($ficheMatiere)) {
            $this->ficheMatieres->add($ficheMatiere);
            $ficheMatiere->setParcours($this);
        }

        return $this;
    }

    public function removeFicheMatiere(FicheMatiere $ficheMatiere): self
    {
        if ($this->ficheMatieres->removeElement($ficheMatiere)) {
            // set the owning side to null (unless already changed)
            if ($ficheMatiere->getParcours() === $this) {
                $ficheMatiere->setParcours(null);
            }
        }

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
            $ficheMatiereParcour->setParcours($this);
        }

        return $this;
    }

    public function removeFicheMatiereParcour(FicheMatiereMutualisable $ficheMatiereParcour): self
    {
        if ($this->ficheMatiereParcours->removeElement($ficheMatiereParcour)) {
            // set the owning side to null (unless already changed)
            if ($ficheMatiereParcour->getParcours() === $this) {
                $ficheMatiereParcour->setParcours(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SemestreMutualisable>
     */
    public function getSemestreMutualisables(): Collection
    {
        return $this->semestreMutualisables;
    }

    public function addSemestreMutualisable(SemestreMutualisable $semestreMutualisable): self
    {
        if (!$this->semestreMutualisables->contains($semestreMutualisable)) {
            $this->semestreMutualisables->add($semestreMutualisable);
            $semestreMutualisable->setParcours($this);
        }

        return $this;
    }

    public function removeSemestreMutualisable(SemestreMutualisable $semestreMutualisable): self
    {
        if ($this->semestreMutualisables->removeElement($semestreMutualisable)) {
            // set the owning side to null (unless already changed)
            if ($semestreMutualisable->getParcours() === $this) {
                $semestreMutualisable->setParcours(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UeMutualisable>
     */
    public function getUeMutualisables(): Collection
    {
        return $this->ueMutualisables;
    }

    public function addUeMutualisable(UeMutualisable $ueMutualisable): self
    {
        if (!$this->ueMutualisables->contains($ueMutualisable)) {
            $this->ueMutualisables->add($ueMutualisable);
            $ueMutualisable->setParcours($this);
        }

        return $this;
    }

    public function removeUeMutualisable(UeMutualisable $ueMutualisable): self
    {
        if ($this->ueMutualisables->removeElement($ueMutualisable)) {
            // set the owning side to null (unless already changed)
            if ($ueMutualisable->getParcours() === $this) {
                $ueMutualisable->setParcours(null);
            }
        }

        return $this;
    }

    public function getCoResponsable(): ?User
    {
        return $this->coResponsable;
    }

    public function setCoResponsable(?User $coResponsable): self
    {
        $this->coResponsable = $coResponsable;

        return $this;
    }

    public function getParcoursParent(): ?self
    {
        return $this->parcoursParent;
    }

    public function setParcoursParent(?self $parcoursParent): self
    {
        $this->parcoursParent = $parcoursParent;

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getParcoursEnfants(): Collection
    {
        return $this->parcoursEnfants;
    }

    public function addParcoursEnfant(self $parcoursEnfant): self
    {
        if (!$this->parcoursEnfants->contains($parcoursEnfant)) {
            $this->parcoursEnfants->add($parcoursEnfant);
            $parcoursEnfant->setParcoursParent($this);
        }

        return $this;
    }

    public function removeParcoursEnfant(self $parcoursEnfant): self
    {
        if ($this->parcoursEnfants->removeElement($parcoursEnfant)) {
            // set the owning side to null (unless already changed)
            if ($parcoursEnfant->getParcoursParent() === $this) {
                $parcoursEnfant->setParcoursParent(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, HistoriqueParcours>
     */
    public function getHistoriqueParcours(): Collection
    {
        return $this->historiqueParcours;
    }

    public function addHistoriqueParcour(HistoriqueParcours $historiqueParcour): static
    {
        if (!$this->historiqueParcours->contains($historiqueParcour)) {
            $this->historiqueParcours->add($historiqueParcour);
            $historiqueParcour->setParcours($this);
        }

        return $this;
    }

    public function removeHistoriqueParcour(HistoriqueParcours $historiqueParcour): static
    {
        if ($this->historiqueParcours->removeElement($historiqueParcour)) {
            // set the owning side to null (unless already changed)
            if ($historiqueParcour->getParcours() === $this) {
                $historiqueParcour->setParcours(null);
            }
        }

        return $this;
    }

    public function getValide(): bool
    {
        return $this->getEtatParcours()['valide'] ?? false;
    }

    public function getRemplissage(): Remplissage
    {
        $remplissage = new Remplissage();

        if ($this->remplissage !== null &&
            count($this->remplissage) > 0
            && array_key_exists('score', $this->remplissage)
            && array_key_exists('total', $this->remplissage)) {
            $remplissage->setScore($this->remplissage['score']);
            $remplissage->setTotal($this->remplissage['total']);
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
        ];

        return $this;
    }


    /**
     * Évite le recalcul du remplissage (parcours complet de la maquette) aux flush() de la requête en cours,
     * quand seules des données sans effet sur le remplissage sont modifiées (capacités, ouverture des années…).
     */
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

    public function getEtatsFichesMatieres(): StatsFichesMatieresParcours
    {
        $etatsFichesMatieres = new StatsFichesMatieresParcours($this);

        if ($this->etatsFichesMatieres !== null &&
            count($this->etatsFichesMatieres) > 0
            && array_key_exists('nbFiches', $this->etatsFichesMatieres)
            && array_key_exists('nbFichesValidees', $this->etatsFichesMatieres)
            && array_key_exists('nbFichesNonValideesSes', $this->etatsFichesMatieres)
            && array_key_exists('nbFichesCompletes', $this->etatsFichesMatieres)
            && array_key_exists('nbFichesPubliees', $this->etatsFichesMatieres)
            && array_key_exists('nbFichesNonValidees', $this->etatsFichesMatieres)) {

            $etatsFichesMatieres->nbFiches = $this->etatsFichesMatieres['nbFiches'];
            $etatsFichesMatieres->nbFichesValidees = $this->etatsFichesMatieres['nbFichesValidees'];
            $etatsFichesMatieres->nbFichesNonValideesSes = $this->etatsFichesMatieres['nbFichesNonValideesSes'];
            $etatsFichesMatieres->nbFichesCompletes = $this->etatsFichesMatieres['nbFichesCompletes'];
            $etatsFichesMatieres->nbFichesNonValidees = $this->etatsFichesMatieres['nbFichesNonValidees'];
            $etatsFichesMatieres->nbFichesPubliees = $this->etatsFichesMatieres['nbFichesPubliees'];

        }

        return $etatsFichesMatieres;
    }

    public function setEtatsFichesMatieres(?StatsFichesMatieresParcours $etatsFichesMatieres = null): static
    {
        if (null === $etatsFichesMatieres) {
           return $this;
        }

        $this->etatsFichesMatieres = [
            'nbFiches' => $etatsFichesMatieres->nbFiches,
            'nbFichesValidees' => $etatsFichesMatieres->nbFichesValidees,
            'nbFichesNonValideesSes' => $etatsFichesMatieres->nbFichesNonValideesSes,
            'nbFichesCompletes' => $etatsFichesMatieres->nbFichesCompletes,
            'nbFichesNonValidees' => $etatsFichesMatieres->nbFichesNonValidees,
            'nbFichesPubliees' => $etatsFichesMatieres->nbFichesPubliees,
        ];

        return $this;
    }

    /**
     * @return Collection<int, ElementConstitutif>
     */
    public function getElementConstitutifs(): Collection
    {
        return $this->elementConstitutifs;
    }

    public function addElementConstitutif(ElementConstitutif $elementConstitutif): static
    {
        if (!$this->elementConstitutifs->contains($elementConstitutif)) {
            $this->elementConstitutifs->add($elementConstitutif);
            $elementConstitutif->setParcours($this);
        }

        return $this;
    }

    public function removeElementConstitutif(ElementConstitutif $elementConstitutif): static
    {
        if ($this->elementConstitutifs->removeElement($elementConstitutif)) {
            // set the owning side to null (unless already changed)
            if ($elementConstitutif->getParcours() === $this) {
                $elementConstitutif->setParcours(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, CommentaireParcours>
     */
    public function getCommentaires(): Collection
    {
        return $this->commentaires;
    }

    public function addCommentaire(CommentaireParcours $commentaireParcour): static
    {
        if (!$this->commentaires->contains($commentaireParcour)) {
            $this->commentaires->add($commentaireParcour);
            $commentaireParcour->setParcours($this);
        }

        return $this;
    }

    public function removeCommentaire(CommentaireParcours $commentaireParcour): static
    {
        if ($this->commentaires->removeElement($commentaireParcour)) {
            // set the owning side to null (unless already changed)
            if ($commentaireParcour->getParcours() === $this) {
                $commentaireParcour->setParcours(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ParcoursVersioning>
     */
    public function getParcoursVersionings(): Collection
    {
        return $this->parcoursVersionings;
    }

    public function addParcoursVersioning(ParcoursVersioning $parcoursVersioning): static
    {
        if (!$this->parcoursVersionings->contains($parcoursVersioning)) {
            $this->parcoursVersionings->add($parcoursVersioning);
            $parcoursVersioning->setParcours($this);
        }

        return $this;
    }

    public function removeParcoursVersioning(ParcoursVersioning $parcoursVersioning): static
    {
        if ($this->parcoursVersionings->removeElement($parcoursVersioning)) {
            // set the owning side to null (unless already changed)
            if ($parcoursVersioning->getParcours() === $this) {
                $parcoursVersioning->setParcours(null);
            }
        }

        return $this;
    }

    public function isAlternance(): bool
    {
        foreach ($this->getRegimeInscriptionValues() as $val) {
            if (\App\Referentiel\RegimeInscription::isAlternance($val)) {
                return true;
            }
        }

        return in_array(RegimeInscriptionEnum::FI_APPRENTISSAGE, $this->getRegimeInscription(), true) ||
            in_array(RegimeInscriptionEnum::FC_CONTRAT_PRO, $this->getRegimeInscription(), true);
    }

    /**
     * @return list<Annee>
     */
    public function getAnneesAlternance(): array
    {
        $annees = [];
        foreach ($this->getAnnees() as $annee) {
            if ($annee->isAlternance()) {
                $annees[] = $annee;
            }
        }

        usort($annees, static fn(Annee $a, Annee $b) => ($a->getOrdre() ?? 0) <=> ($b->getOrdre() ?? 0));

        return $annees;
    }

    /**
     * Phrase indiquant par défaut les années proposées en alternance.
     * Ex : "L'alternance est proposée en 2e et 3e année."
     */
    public function getPhraseAnneesAlternance(): ?string
    {
        if (!$this->isAlternance()) {
            return null;
        }

        $anneesAlt = $this->getAnneesAlternance();
        if ($anneesAlt === []) {
            return "L'alternance est proposée pour ce parcours.";
        }

        $ordresLabels = [];
        foreach ($anneesAlt as $annee) {
            $ordre = $annee->getOrdre();
            $ordresLabels[] = match ($ordre) {
                1 => '1re',
                default => $ordre . 'e',
            };
        }

        if (count($ordresLabels) === 1) {
            return sprintf("L'alternance est proposée en %s année.", $ordresLabels[0]);
        }

        $dernier = array_pop($ordresLabels);
        return sprintf("L'alternance est proposée en %s et %s année.", implode(', ', $ordresLabels), $dernier);
    }

    /**
     * Retourne la phrase par défaut des années en alternance complétée par le texte libre saisi par les collègues.
     */
    public function getDisplayModalitesAlternance(): ?string
    {
        if (!$this->isAlternance()) {
            return null;
        }

        $phrase = $this->getPhraseAnneesAlternance();
        $texte = $this->modalitesAlternance !== null ? trim($this->modalitesAlternance) : '';

        if ($phrase === null && $texte === '') {
            return null;
        }

        if ($texte === '') {
            return $phrase !== null ? '<p>' . htmlspecialchars($phrase, ENT_NOQUOTES, 'UTF-8') . '</p>' : null;
        }

        if ($phrase === null) {
            return $texte;
        }

        if (str_contains($texte, $phrase)) {
            return $texte;
        }

        return '<p>' . htmlspecialchars($phrase, ENT_NOQUOTES, 'UTF-8') . '</p>' . $texte;
    }

    public function getDisplay(): string
    {
        $str = $this->getLibelle();
        if ($this->typeParcours !== null && $this->typeParcours !== TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE) {
            $str .= ' - ' . $this->typeParcours->getLabel();
        }

        return $str;
    }

    public function getDisplayCourt(): string
    {
        return $this->getFormation()?->getTypeDiplome()?->getLibelleCourt() . ' ' . $this->getSigle();
    }

    public function displayRegimeInscription(): string
    {
        $texte = '';
        foreach ($this->getRegimeInscription() as $regime) {
            $texte .= $regime->value . ', ';
        }

        return substr($texte, 0, -2);
    }

    /** @deprecated */
    public function getModalitesAdmission(): ?string
    {
        return $this->modalitesAdmission;
    }

    /** @deprecated */
    public function setModalitesAdmission(?string $modalitesAdmission): static
    {
        $this->modalitesAdmission = $modalitesAdmission;

        return $this;
    }

    public function getCodeApogee(): ?string
    {
        if ($this->isParcoursDefaut()) {
            return 'X';
        }

        return $this->codeApogee;
    }

    public function setCodeApogee(?string $codeApogee): static
    {
        $this->codeApogee = $codeApogee;

        return $this;
    }

    public function getCodeRegimeInscription(): int
    {
        $t = [];
        foreach ($this->getRegimeInscription() as $regime) {
            $t[] = $regime;
        }

        if ((count($t) === 1 || count($t) === 4) && in_array(RegimeInscriptionEnum::FI, $t, true)) {
            return 1;
        }

        if (count($t) >= 3 && !in_array(RegimeInscriptionEnum::FI, $t, true)) {
            return 3;
        }

        if (count($t) === 1 && in_array(RegimeInscriptionEnum::FC, $t, true)) {
            return 2;
        }

        if (in_array(RegimeInscriptionEnum::FI_APPRENTISSAGE, $t, true) || in_array(RegimeInscriptionEnum::FC_CONTRAT_PRO, $t, true)) {

            return 3;
        }

        return 1;
    }

    public function getDescriptifHautPageAutomatique(): ?string
    {
        return $this->descriptifHautPageAutomatique;
    }

    public function getDescriptifHautPage(): ?string
    {
        return $this->descriptifHautPage;
    }

    public function getDescriptifHautPageAffichage(): ?string
    {
        if ($this->descriptifHautPageAutomatique === null && $this->descriptifHautPage=== null) {
            return $this->getFormation()?->getComposantePorteuse()?->getEtablissement()?->getEtablissementInformation()?->getDescriptifHautPage();
        }

        if ($this->descriptifHautPageAutomatique !== null && $this->descriptifHautPage !== null) {
            return $this->descriptifHautPageAutomatique. '<br>'. $this->descriptifHautPage;
        }

        if ($this->descriptifHautPageAutomatique !== null && $this->descriptifHautPage === null) {
            return $this->descriptifHautPageAutomatique;
        }

        if ($this->descriptifHautPageAutomatique === null && $this->descriptifHautPage !== null) {
            return $this->descriptifHautPage;
        }

        return '' ;
    }

    public function setDescriptifHautPage(?string $descriptifHautPage): static
    {
        $this->descriptifHautPage = $descriptifHautPage;

        return $this;
    }

    public function setDescriptifHautPageAutomatique(?string $descriptifHautPageAutomatique): static
    {
        $this->descriptifHautPageAutomatique = $descriptifHautPageAutomatique;

        return $this;
    }

    public function getDescriptifBasPage(): ?string
    {
        return $this->descriptifBasPage;
    }

    public function getDescriptifBasPageAffichage(): ?string
    {
        return $this->descriptifBasPage ?? $this->getFormation()?->getComposantePorteuse()?->getEtablissement()?->getEtablissementInformation()?->getDescriptifBasPage();
    }

    public function setDescriptifBasPage(?string $descriptifBasPage): static
    {
        $this->descriptifBasPage = $descriptifBasPage;

        return $this;
    }

    public function getCodeRNCP(): ?string
    {
        return $this->codeRNCP;
    }

    public function setCodeRNCP(?string $codeRNCP): static
    {
        $this->codeRNCP = $codeRNCP;

        return $this;
    }

    public function getLienCourt(): ?string
    {
        return $this->lienCourt;
    }

    public function setLienCourt(?string $lienCourt): static
    {
        $this->lienCourt = $lienCourt;

        return $this;
    }

    public function getTypeParcours(): ?TypeParcoursEnum
    {
        return $this->typeParcours ?? TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE;
    }

    public function setTypeParcours(?TypeParcoursEnum $typeParcours): static
    {
        $this->typeParcours = $typeParcours;

        return $this;
    }


    /**
     * @return Collection<int, Contact>
     */
    public function getContacts(): Collection
    {
        return $this->contacts;
    }

    public function addContact(Contact $contact): static
    {
        if (!$this->contacts->contains($contact)) {
            $this->contacts->add($contact);
            $contact->setParcours($this);
        }

        return $this;
    }

    public function removeContact(Contact $contact): static
    {
        if ($this->contacts->removeElement($contact)) {
            // set the owning side to null (unless already changed)
            if ($contact->getParcours() === $this) {
                $contact->setParcours(null);
            }
        }

        return $this;
    }

//    public function getAnnees(): array
//    {
//        $annees = [];
//        foreach ($this->getSemestreParcours() as $semestreParcours) {
//
//            if ($semestreParcours->getSemestre()?->isNonDispense() === false) {
//
//                if ($semestreParcours->getOrdre() % 2 === 0) {
//
//                    $annees[] = $semestreParcours->getOrdre() / 2;
//                } else {
//                    $annees[] = ($semestreParcours->getOrdre() + 1) / 2;
//                }
//            }
//        }
//
//        return array_unique($annees);
//    }

    public function getCodeDiplome(?int $annee): ?string
    {
        if ($annee === null) {
            return ($this->getSemestreParcours()->first() ?: null)?->getCodeApogeeDiplome();
        }
        return ($this->getSemestrePourAnnee($annee)?->first() ?: null)?->getCodeApogeeDiplome();
    }

    public function getSemestrePourAnnee(int $annee): ?Collection
    {
        $semestres = $this->semestreParcours;

        $semestres = $semestres->filter(fn (SemestreParcours $semestre) => $semestre->getOrdre() === $annee * 2 - 1);

        if ($semestres->count() === 0) {
            return null;
        }

        return $semestres;
    }

    public function getCodeEtape(int $annee): ?string
    {
        return ($this->getSemestrePourAnnee($annee)?->first() ?: null)?->getCodeApogeeEtapeAnnee();
    }

    public function getCodeVersionDiplome(?int $annee): ?string
    {
        if ($annee === null) {
            return ($this->getSemestreParcours()->first() ?: null)?->getCodeApogeeVersionDiplome();
        }
        return ($this->getSemestrePourAnnee($annee)?->first() ?: null)?->getCodeApogeeVersionDiplome();
    }

    public function getCodeVersionEtape(int $annee): ?string
    {
        return ($this->getSemestrePourAnnee($annee)?->first() ?: null)?->getCodeApogeeEtapeVersion();
    }

    public function getCodeApogeeNumeroVersion(): ?string
    {
        return $this->codeApogeeNumeroVersion ?? "1";
    }

    public function setCodeApogeeNumeroVersion(?string $codeApogeeNumeroVersion = "1"): static
    {
        $this->codeApogeeNumeroVersion = $codeApogeeNumeroVersion;

        return $this;
    }

    /**
     * @return Collection<int, DpeParcours>
     */
    public function getDpeParcours(): Collection
    {
        return $this->dpeParcours;
    }

    public function addDpeParcour(DpeParcours $dpeParcour): static
    {
        if (!$this->dpeParcours->contains($dpeParcour)) {
            $this->dpeParcours->add($dpeParcour);
            $dpeParcour->setParcours($this);
        }

        return $this;
    }

    public function removeDpeParcour(DpeParcours $dpeParcour): static
    {
        if ($this->dpeParcours->removeElement($dpeParcour)) {
            // set the owning side to null (unless already changed)
            if ($dpeParcour->getParcours() === $this) {
                $dpeParcour->setParcours(null);
            }
        }

        return $this;
    }

    public function getParcoursOrigine(): ?self
    {
        return $this->parcoursOrigine;
    }

    public function setParcoursOrigine(?self $parcoursOrigine): static
    {
        $this->parcoursOrigine = $parcoursOrigine;

        return $this;
    }

    public function getCodeMentionApogee(): ?string
    {
        return $this->codeMentionApogee;
    }

    public function setCodeMentionApogee(?string $codeMentionApogee): static
    {
        $this->codeMentionApogee = $codeMentionApogee;

        return $this;
    }

    public function getNiveauFrancaisValue(): ?string
    {
        if ($this->niveauFrancaisReferentiel !== null) {
            return $this->niveauFrancaisReferentiel;
        }

        return $this->niveauFrancais !== null ? $this->niveauFrancais->value : 'B2';
    }

    public function setNiveauFrancaisValue(?string $key): self
    {
        $this->niveauFrancaisReferentiel = $key;
        $this->niveauFrancais = $key === null ? null : \App\Referentiel\NiveauLangue::legacyCase($key);

        return $this;
    }

    /**
     * @deprecated Use getNiveauFrancaisValue() instead. Returns null for custom referential values.
     */
    public function getNiveauFrancais(): ?NiveauLangueEnum
    {
        if ($this->niveauFrancaisReferentiel !== null) {
            return \App\Referentiel\NiveauLangue::legacyCase($this->niveauFrancaisReferentiel);
        }

        return $this->niveauFrancais ?? NiveauLangueEnum::B2;
    }

    /**
     * @deprecated Use setNiveauFrancaisValue() instead.
     */
    public function setNiveauFrancais(?NiveauLangueEnum $niveauFrancais): static
    {
        $this->niveauFrancais = $niveauFrancais;
        if ($niveauFrancais !== null || \App\Referentiel\NiveauLangue::legacyCase($this->niveauFrancaisReferentiel) !== null) {
            $this->niveauFrancaisReferentiel = $niveauFrancais?->value;
        }

        return $this;
    }

    public function etatDpeParcours() : array
    {
        return ($this->dpeParcours->first() ?: null)?->getEtatValidation() ?? [];
    }

    public function hasReouverture() : bool
    {
        return in_array(($this->dpeParcours->first() ?: null)?->getEtatReconduction(), [
            TypeModificationDpeEnum::MODIFICATION_TEXTE,
            TypeModificationDpeEnum::MODIFICATION_MCCC,
            TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE,
        ]);
    }

    public function withCfvu() : bool
    {
        return ($this->dpeParcours->first() ?: null)?->withCfvu() ?? false;
    }

    public function getParcoursOrigineCopie(): ?self
    {
        return $this->parcoursOrigineCopie;
    }

    public function setParcoursOrigineCopie(?self $parcoursOrigineCopie): static
    {
        $this->parcoursOrigineCopie = $parcoursOrigineCopie;

        return $this;
    }

    public function getParcoursCopieAnneeUniversitaire(): ?self
    {
        return $this->parcoursCopieAnneeUniversitaire;
    }

    public function setParcoursCopieAnneeUniversitaire(?self $parcoursCopieAnneeUniversitaire): static
    {
        // unset the owning side of the relation if necessary
        if ($parcoursCopieAnneeUniversitaire === null && $this->parcoursCopieAnneeUniversitaire !== null) {
            $this->parcoursCopieAnneeUniversitaire->setParcoursOrigineCopie(null);
        }

        // set the owning side of the relation if necessary
        if ($parcoursCopieAnneeUniversitaire !== null && $parcoursCopieAnneeUniversitaire->getParcoursOrigineCopie() !== $this) {
            $parcoursCopieAnneeUniversitaire->setParcoursOrigineCopie($this);
        }

        $this->parcoursCopieAnneeUniversitaire = $parcoursCopieAnneeUniversitaire;

        return $this;
    }

    /**
     * @return Collection<int, UserProfil>
     */
    public function getUserProfils(): Collection
    {
        return $this->userProfils;
    }

    public function addUserProfil(UserProfil $userProfil): static
    {
        if (!$this->userProfils->contains($userProfil)) {
            $this->userProfils->add($userProfil);
            $userProfil->setParcours($this);
        }

        return $this;
    }

    public function removeUserProfil(UserProfil $userProfil): static
    {
        if ($this->userProfils->removeElement($userProfil)) {
            // set the owning side to null (unless already changed)
            if ($userProfil->getParcours() === $this) {
                $userProfil->setParcours(null);
            }
        }

        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function hasStage(): ?bool
    {
        return $this->hasStage;
    }

    public function hasProjet(): ?bool
    {
        return $this->hasProjet;
    }

    public function hasMemoire(): ?bool
    {
        return $this->hasMemoire;
    }

    public function hasSituationPro(): ?bool
    {
        return $this->hasSituationPro;
    }

    /**
     * @return Collection<int, DpeDemande>
     */
    public function getDpeDemandes(): Collection
    {
        return $this->dpeDemandes;
    }

    public function addDpeDemande(DpeDemande $dpeDemande): static
    {
        if (!$this->dpeDemandes->contains($dpeDemande)) {
            $this->dpeDemandes->add($dpeDemande);
            $dpeDemande->setParcours($this);
        }

        return $this;
    }

    public function removeDpeDemande(DpeDemande $dpeDemande): static
    {
        if ($this->dpeDemandes->removeElement($dpeDemande)) {
            // set the owning side to null (unless already changed)
            if ($dpeDemande->getParcours() === $this) {
                $dpeDemande->setParcours(null);
            }
        }

        return $this;
    }

    public function getMotsCles(): ?string
    {
        return $this->motsCles;
    }

    public function setMotsCles(?string $motsCles): static
    {
        $this->motsCles = $motsCles;

        return $this;
    }

    public function getAnnees(): Collection
    {
        return $this->annees;
    }

    public function addAnnee(Annee $annee): static
    {
        if (!$this->annees->contains($annee)) {
            $this->annees->add($annee);
            $annee->setParcours($this);
        }

        return $this;
    }

    public function removeAnnee(Annee $annee): static
    {
        if ($this->annees->removeElement($annee)) {
            // set the owning side to null (unless already changed)
            if ($annee->getParcours() === $this) {
                $annee->setParcours(null);
            }
        }

        return $this;
    }

    public function getCapacite(): int
    {
        $capacite = 0;
        foreach ($this->getAnnees() as $annee) {
            if ($annee->isOuvert()) {
                $capacite += $annee->getCapaciteAccueil();
            }
        }

        return $capacite;
    }

    public function getCapacitePlateformes(?CampagneCollecte $campagne = null): int
    {
        $capacite = 0;
        foreach ($this->getAnnees() as $annee) {
            if (!$annee->isOuvert()) {
                continue;
            }
            foreach ($annee->getAdmissionPlateformeParametres() as $param) {
                $plat = $param->getPlateforme();
                if (!$param->isActive() || $plat === null || !$plat->getActive()) {
                    continue;
                }
                if ($campagne !== null && $param->getCampagne()?->getId() !== $campagne->getId()) {
                    continue;
                }
                $pCap = $param->getCapaciteGlobale();
                if ($pCap === null || $pCap <= 0) {
                    $fi = $param->getCapaciteFi() ?? 0;
                    $alt = $param->getCapaciteAlternance() ?? 0;
                    $spe = $param->getCapaciteSpecifique() ?? 0;
                    $pCap = $fi + $alt + $spe;
                }
                $capacite += max(0, (int)$pCap);
            }
        }

        return $capacite;
    }

    /**
     * @deprecated La capacité d'un parcours est calculée dynamiquement depuis ses années ouvertes.
     */
    public function getCapaciteAccueil(): int
    {
        return $this->getCapacite();
    }

    /**
     * @deprecated La capacité d'accueil ne se configure plus au niveau du parcours.
     */
    public function setCapaciteAccueil(int $capaciteAccueil): static
    {
        return $this;
    }

    public function getDureeParcours(): ?float
    {
        return $this->dureeParcours;
    }

    public function setDureeParcours(?float $dureeParcours): static
    {
        $this->dureeParcours = $dureeParcours;
        return $this;
    }

    public function getDureeParcoursUniteValue(): ?string
    {
        if ($this->dureeParcoursUniteReferentiel !== null) {
            return $this->dureeParcoursUniteReferentiel;
        }

        return $this->dureeParcoursUnite?->value;
    }

    public function setDureeParcoursUniteValue(?string $key): self
    {
        $this->dureeParcoursUniteReferentiel = $key;
        $this->dureeParcoursUnite = $key === null ? null : \App\Referentiel\DureeParcoursUnite::legacyCase($key);

        return $this;
    }

    /**
     * @deprecated Use getDureeParcoursUniteValue() instead. Returns null for custom referential values.
     */
    public function getDureeParcoursUnite(): ?DureeParcoursUniteEnum
    {
        if ($this->dureeParcoursUniteReferentiel !== null) {
            return \App\Referentiel\DureeParcoursUnite::legacyCase($this->dureeParcoursUniteReferentiel);
        }

        return $this->dureeParcoursUnite;
    }

    /**
     * @deprecated Use setDureeParcoursUniteValue() instead.
     */
    public function setDureeParcoursUnite(?DureeParcoursUniteEnum $dureeParcoursUnite): static
    {
        $this->dureeParcoursUnite = $dureeParcoursUnite;
        if ($dureeParcoursUnite !== null || \App\Referentiel\DureeParcoursUnite::legacyCase($this->dureeParcoursUniteReferentiel) !== null) {
            $this->dureeParcoursUniteReferentiel = $dureeParcoursUnite?->value;
        }

        return $this;
    }

    /**
     * @return Collection<int, ChangeParcours>
     */
    public function getChangeParcours(): Collection
    {
        return $this->changeParcours;
    }

    public function addChangeParcour(ChangeParcours $changeParcour): static
    {
        if (!$this->changeParcours->contains($changeParcour)) {
            $this->changeParcours->add($changeParcour);
            $changeParcour->setParcours($this);
        }

        return $this;
    }

    public function removeChangeParcour(ChangeParcours $changeParcour): static
    {
        if ($this->changeParcours->removeElement($changeParcour)) {
            // set the owning side to null (unless already changed)
            if ($changeParcour->getParcours() === $this) {
                $changeParcour->setParcours(null);
            }
        }

        return $this;
    }

    public function getLogo(): ?array
    {
        return $this->logo;
    }

    public function setLogo(?array $logo): static
    {
        $this->logo = $logo;

        return $this;
    }

    /**
     * @return array<int, array{filename: string, url: ?string}>
     */
    public function getLogosNormalized(): array
    {
        if (empty($this->logo)) {
            return [];
        }

        $normalized = [];
        foreach ($this->logo as $item) {
            if (is_string($item)) {
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $normalized[] = [
                        'filename' => $trimmed,
                        'url' => null,
                    ];
                }
            } elseif (is_array($item) && !empty($item['filename'])) {
                $normalized[] = [
                    'filename' => trim((string)$item['filename']),
                    'url' => !empty($item['url']) ? trim((string)$item['url']) : null,
                ];
            }
        }

        return $normalized;
    }

    public function addLogo(string $filename, ?string $url = null): static
    {
        if (!is_array($this->logo)) {
            $this->logo = [];
        }

        $url = $url !== null ? trim($url) : null;
        if ($url === '') {
            $url = null;
        }

        $this->logo[] = [
            'filename' => $filename,
            'url' => $url,
        ];

        return $this;
    }

    public function updateLogoUrl(string $filename, ?string $url): static
    {
        if (!is_array($this->logo)) {
            return $this;
        }

        $url = $url !== null ? trim($url) : null;
        if ($url === '') {
            $url = null;
        }

        $newLogos = [];
        foreach ($this->logo as $item) {
            $currentFilename = is_array($item) ? ($item['filename'] ?? '') : (string)$item;
            $currentUrl = is_array($item) ? ($item['url'] ?? null) : null;
            if ($currentFilename === $filename) {
                $newLogos[] = [
                    'filename' => $filename,
                    'url' => $url,
                ];
            } else {
                $newLogos[] = is_array($item) ? $item : [
                    'filename' => $currentFilename,
                    'url' => $currentUrl,
                ];
            }
        }
        $this->logo = $newLogos;

        return $this;
    }

    public function removeLogo(string $filename): static
    {
        if (!is_array($this->logo)) {
            return $this;
        }

        $newLogos = [];
        foreach ($this->logo as $item) {
            $currentFilename = is_array($item) ? ($item['filename'] ?? '') : (string)$item;
            if ($currentFilename !== $filename) {
                $newLogos[] = $item;
            }
        }
        $this->logo = array_values($newLogos);

        return $this;
    }

    /**
     * @return Collection<int, ParcoursRamification>
     */
    public function getParcoursCibleRamifications(): Collection
    {
        return $this->parcoursCibleRamifications;
    }

    public function addParcoursCibleRamification(ParcoursRamification $parcoursCibleRamification): static
    {
        if (!$this->parcoursCibleRamifications->contains($parcoursCibleRamification)) {
            $this->parcoursCibleRamifications->add($parcoursCibleRamification);
            $parcoursCibleRamification->setParcoursCible($this);
        }

        return $this;
    }

    public function removeParcoursCibleRamification(ParcoursRamification $parcoursCibleRamification): static
    {
        if ($this->parcoursCibleRamifications->removeElement($parcoursCibleRamification)) {
            // set the owning side to null (unless already changed)
            if ($parcoursCibleRamification->getParcoursCible() === $this) {
                $parcoursCibleRamification->setParcoursCible(null);
            }
        }

        return $this;
    }

    public function colorStep(int $step): string
    {
        return match ($this->getEtatStep($step)) {
            true => 'green',
            false => 'orange',
        };
    }

    /**
     * @return Collection<int, ParcoursTabState>
     */
    public function getParcoursTabStates(): Collection
    {
        return $this->parcoursTabStates;
    }

    public function addParcoursTabState(ParcoursTabState $parcoursTabState): static
    {
        if (!$this->parcoursTabStates->contains($parcoursTabState)) {
            $this->parcoursTabStates->add($parcoursTabState);
            $parcoursTabState->setParcours($this);
        }

        return $this;
    }

    public function removeParcoursTabState(ParcoursTabState $parcoursTabState): static
    {
        if ($this->parcoursTabStates->removeElement($parcoursTabState)) {
            // set the owning side to null (unless already changed)
            if ($parcoursTabState->getParcours() === $this) {
                $parcoursTabState->setParcours(null);
            }
        }

        return $this;
    }

    public function getSemestreDebut(): ?int
    {
        // si c'est null, tenter formation, puis type de diplôme (depuis formation)
        if ($this->semestreDebut !== null) {
            return $this->semestreDebut;
        }

        $formation = $this->getFormation();
        if ($formation === null) {
            return null;
        }

        // Priorité : information explicite sur la formation si disponible
        $val = $formation->getSemestreDebut();
        if ($val !== null) {
            return $val;
        }

        // Sinon, tenter depuis le type de diplôme associé à la formation
        $typeDiplome = $formation->getTypeDiplome();
        if ($typeDiplome !== null) {
            return $typeDiplome->getSemestreDebut();
        }

        return $this->semestreDebut ?? 1;
    }

    public function setSemestreDebut(?int $semestreDebut): static
    {
        $this->semestreDebut = $semestreDebut;

        return $this;
    }

    public function getSemestreFin(): ?int
    {
        if ($this->semestreFin !== null) {
            return $this->semestreFin;
        }

        $formation = $this->getFormation();
        if ($formation === null) {
            return null;
        }

        $typeDiplome = $formation->getTypeDiplome();
        if ($typeDiplome !== null) {
            return $typeDiplome->getSemestreFin();
        }

        return 1;
    }

    public function setSemestreFin(?int $semestreFin): static
    {
        $this->semestreFin = $semestreFin;

        return $this;
    }

    public function isOuvert(): bool
    {
        return !(($this->getDpeParcours()->first() ?: null)?->isNonOuvert() ?? false);
    }

    public function getDpeParcoursPourCampagne(CampagneCollecte $campagne): ?DpeParcours
    {
        foreach ($this->getDpeParcours() as $dpeParcours) {
            if ($dpeParcours->getCampagneCollecte() === $campagne) {
                return $dpeParcours;
            }
        }

        return null;
    }

    public function isOuvertPourCampagne(CampagneCollecte $campagne): bool
    {
        return $this->getDpeParcoursPourCampagne($campagne)?->isOuvert() ?? true;
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->getFormation()?->getComposantePorteuse()?->getEtablissement();
    }

    public function hasRomeApi(): bool
    {
        return $this->getEtablissement()?->hasRomeApi() ?? false;
    }

    /**
     * @return array{plateforme: string, url: string, login?: string|null, apiKey?: string|null}|null
     */
    public function getRomeApiConfiguration(): ?array
    {
        return $this->getEtablissement()?->getRomeApiConfiguration();
    }

    public function hasOrebutApi(): bool
    {
        return $this->getEtablissement()?->hasOrebutApi() ?? false;
    }

    /**
     * @return array{plateforme: string, url: string, login?: string|null, apiKey?: string|null}|null
     */
    public function getOrebutApiConfiguration(): ?array
    {
        return $this->getEtablissement()?->getOrebutApiConfiguration();
    }

    public function getOrebutApiUrl(): string
    {
        return $this->getEtablissement()?->getOrebutApiUrl() ?? Etablissement::DEFAULT_OREBUT_API_URL;
    }

    /**
     * @return array{plateforme: string, url: string, login?: string|null, apiKey?: string|null}|null
     */
    public function getRncpApiConfiguration(): ?array
    {
        return $this->getEtablissement()?->getRncpApiConfiguration();
    }

    public function hasRncpApi(): bool
    {
        return $this->getEtablissement()?->hasRncpApi() ?? false;
    }

    public function getRncpApiUrl(): string
    {
        return $this->getEtablissement()?->getRncpApiUrl() ?? Etablissement::DEFAULT_APPRENTISSAGE_API_URL;
    }


    /**
     * Retourne la liste des ordres d'années théoriques/autorisés pour ce parcours
     * selon ses bornes de semestres et le type de diplôme.
     *
     * Exemple : BUT (semestres 1 à 6) => [1, 2, 3]
     *           Master (semestres 1 à 4) => [1, 2]
     *           DAEU (semestres 1 à 2) => [1]
     *
     * @return list<int>
     */
    public function getOrdresAnneesPossibles(): array
    {
        $semestreDebut = $this->getSemestreDebut() ?? 1;
        $semestreFin = $this->getSemestreFin();

        if ($semestreFin === null || $semestreFin <= 0) {
            $semestreFin = $this->getFormation()?->getTypeDiplome()?->getSemestreFin();
        }
        if ($semestreFin === null || $semestreFin <= 0) {
            $semestreFin = 6;
        }

        $anneeMin = max(1, (int) ceil($semestreDebut / 2));
        $anneeMax = max($anneeMin, (int) ceil($semestreFin / 2));

        return range($anneeMin, $anneeMax);
    }

    /**
     * Retourne la liste des ordres d'années autorisés qui n'ont pas encore été créés dans ce parcours.
     *
     * @return list<int>
     */
    public function getOrdresAnneesDisponibles(): array
    {
        $existants = [];
        foreach ($this->getAnnees() as $annee) {
            if ($annee->getOrdre() !== null) {
                $existants[] = $annee->getOrdre();
            }
        }

        return array_values(array_diff($this->getOrdresAnneesPossibles(), $existants));
    }

    /**
     * Indique s'il reste au moins une année autorisée non encore créée pour ce parcours.
     */
    public function hasAnneesDisponibles(): bool
    {
        return !empty($this->getOrdresAnneesDisponibles());
    }

    /**
     * Indique si un ordre d'année est valide/cohérent pour ce parcours.
     */
    public function isOrdreAnneeValide(int $ordre): bool
    {
        return in_array($ordre, $this->getOrdresAnneesPossibles(), true);
    }

    public function getCoherenceAnalyse(): ?CoherenceAnalyse
    {
        return $this->coherenceAnalyse;
    }

    public function setCoherenceAnalyse(?CoherenceAnalyse $coherenceAnalyse): static
    {
        if ($coherenceAnalyse === null && $this->coherenceAnalyse !== null) {
            $this->coherenceAnalyse->setParcours(null);
        }

        if ($coherenceAnalyse !== null && $coherenceAnalyse->getParcours() !== $this) {
            $coherenceAnalyse->setParcours($this);
        }

        $this->coherenceAnalyse = $coherenceAnalyse;

        return $this;
    }
}

