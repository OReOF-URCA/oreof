<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Entity/Composante.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 25/02/2023 23:23
 */

namespace App\Entity;

use App\DTO\Remplissage;
use App\Repository\ComposanteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ComposanteRepository::class)]
class Composante
{
    public const string COULEUR_PLAQUETTE_DEFAUT = '#660800';

    public const RUBRIQUES_FORMATION = [
        'identiteFormation' => 1,
        'localisationFormation' => 2,
        'presentationFormation' => 3,
    ];

    public const RUBRIQUES_PARCOURS = [
        'presentationParcours' => 1,
        'descriptifParcours' => 2,
        'localisationParcours' => 3,
        'competences' => 4,
        'structure' => 5,
        'admission' => 6,
        'inscription' => 7,
        'etApres' => 8,
        'contacts' => 9,
    ];

    /** Champs réglables par rubrique ; les rubriques absentes se règlent en entier. */
    public const CHAMPS_PLAQUETTE = [
        'identiteFormation' => ['accreditation', 'composantePorteuse', 'rncp', 'responsable', 'email'],
        'localisationFormation' => ['localisation', 'regimes', 'alternance', 'composantesInscription'],
        'presentationFormation' => ['contenu', 'resultats', 'rythme', 'precisionsRythme', 'objectifs'],
        'presentationParcours' => ['organisation', 'objectifs', 'resultats'],
        'descriptifParcours' => ['modalites', 'stages', 'projets', 'memoire', 'situationPro'],
        'localisationParcours' => ['localisation', 'regimes', 'alternance', 'inscription'],
        'inscription' => ['localisation', 'regimes', 'alternance', 'composantesInscription'],
        'etApres' => ['poursuites', 'debouches'],
        'contacts' => ['responsables', 'emails', 'secretariat', 'autresContacts'],
    ];

    public const RUBRIQUES = [
        'identiteFormation' => 1,
        'localisationFormation' => 2,
        'presentationFormation' => 3,
        'presentationParcours' => 4,
        'descriptifParcours' => 5,
        'localisationParcours' => 6,
        'competences' => 7,
        'structure' => 8,
        'admission' => 9,
        'inscription' => 10,
        'etApres' => 11,
        'contacts' => 12,
    ];


    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Assert\NotBlank(message: 'Le libellé ne peut pas être vide')]
    #[Assert\Length(max: 255, maxMessage: 'Le libellé ne peut pas dépasser {{ limit }} caractères')]
    #[Groups(['parcours_json_versioning', 'fiche_matiere_versioning', 'formation_json_versioning'])]
    #[ORM\Column(length: 255)]
    private ?string $libelle = null;

    #[Groups('formation_json_versioning')]
    #[ORM\ManyToOne(inversedBy: 'composantes')]
    private ?User $directeur = null;

    #[Groups('formation_json_versioning')]
    #[ORM\ManyToOne(inversedBy: 'composanteResponsableDpe')]
    private ?User $responsableDpe = null;

    #[ORM\OneToMany(mappedBy: 'composantePorteuse', targetEntity: Formation::class)]
    private Collection $formationsPortees;

    #[ORM\ManyToMany(targetEntity: Formation::class, mappedBy: 'composantesInscription')]
    private Collection $formations;

    #[Assert\Valid]
    #[Groups(['parcours_json_versioning', 'formation_json_versioning'])]
    #[ORM\OneToOne(cascade: ['persist', 'remove'])]
    private ?Adresse $adresse = null;

    #[Assert\Length(max: 10, maxMessage: 'Le téléphone standard ne peut pas dépasser {{ limit }} chiffres.')]
    #[Groups(['parcours_json_versioning', 'formation_json_versioning'])]
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $telStandard = null;

    #[Assert\Length(max: 10, maxMessage: 'Le téléphone complémentaire ne peut pas dépasser {{ limit }} chiffres.')]
    #[Groups(['parcours_json_versioning', 'formation_json_versioning'])]
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $telComplementaire = null;

    #[Assert\Email(message: 'L\'adresse email {{ value }} n\'est pas valide.')]
    #[Assert\Length(max: 255, maxMessage: 'L\'adresse email ne peut pas dépasser {{ limit }} caractères.')]
    #[Groups(['parcours_json_versioning', 'formation_json_versioning'])]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mailContact = null;

    #[Assert\Url(message: 'L\'URL {{ value }} n\'est pas valide.', requireTld: false)]
    #[Assert\Length(max: 255, maxMessage: 'L\'URL ne peut pas dépasser {{ limit }} caractères.')]
    #[Groups(['parcours_json_versioning', 'formation_json_versioning'])]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $urlSite = null;

    #[ORM\Column(nullable: true)]
    private ?array $etatComposante = [];

    #[Assert\Length(max: 20, maxMessage: 'Le sigle ne peut pas dépasser {{ limit }} caractères')]
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $sigle = null;

    #[ORM\ManyToMany(targetEntity: FicheMatiere::class, mappedBy: 'composante')]
    private Collection $ficheMatieres;

    #[Assert\Length(max: 3, maxMessage: 'Le code composante ne peut pas dépasser {{ limit }} caractères.')]
    #[ORM\Column(length: 3, nullable: true)]
    private ?string $codeComposante = null;

    #[Assert\Length(max: 2, maxMessage: 'Le code CIP (Apogée) ne peut pas dépasser {{ limit }} caractères.')]
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $codeApogee = null;

    #[ORM\ManyToOne(inversedBy: 'composantes')]
    private ?Etablissement $etablissement = null;

    #[ORM\Column(nullable: true)]
    private ?bool $inscriptionUniquement = false;

    #[MaxDepth(1)]
    #[Groups('formation_json_versioning')]
    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'composantes')]
    private ?self $composanteParent = null;

    #[ORM\OneToMany(mappedBy: 'composanteParent', targetEntity: self::class)]
    private Collection $composantes;

    #[ORM\Column(nullable: true)]
    private ?array $plaquette_rubriques = [];

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $headerPlaquette = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $footerPlaquette = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $logo = null;

    /**
     * @var Collection<int, UserProfil>
     */
    #[ORM\OneToMany(mappedBy: 'composante', targetEntity: UserProfil::class)]
    private Collection $userProfils;

    public function __construct()
    {
        $this->formations = new ArrayCollection();
        $this->formationsPortees = new ArrayCollection();
        $this->ficheMatieres = new ArrayCollection();
        $this->composantes = new ArrayCollection();
        $this->userProfils = new ArrayCollection();
    }

    public function getEtatComposante(): array
    {
        return $this->etatComposante ?? [];
    }

    public function setEtatComposante(?array $etatComposante): self
    {
        $this->etatComposante = $etatComposante;

        return $this;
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

    public function getDirecteur(): ?User
    {
        return $this->directeur;
    }

    public function setDirecteur(?User $directeur): self
    {
        $this->directeur = $directeur;

        return $this;
    }

    public function getResponsableDpe(): ?User
    {
        return $this->responsableDpe;
    }

    public function setResponsableDpe(?User $responsableDpe): self
    {
        $this->responsableDpe = $responsableDpe;

        return $this;
    }

    /**
     * @return Collection<int, Formation>
     */
    public function getFormations(): Collection
    {
        return $this->formations;
    }

    /**
     * @return Collection<int, Formation>
     */
    public function getFormationsAccreditees(): Collection
    {
        return $this->formations->filter(static fn(Formation $formation) => $formation->isClassique());
    }

    /**
     * @return Collection<int, Formation>
     */
    public function getFormationsNonAccreditees(): Collection
    {
        return $this->formations->filter(static fn(Formation $formation) => !$formation->isClassique());
    }

    public function addFormation(Formation $formation): self
    {
        if (!$this->formations->contains($formation)) {
            $this->formations->add($formation);
            $formation->addComposantesInscription($this);
        }

        return $this;
    }

    public function removeFormation(Formation $formation): self
    {
        if ($this->formations->removeElement($formation)) {
            $formation->removeComposantesInscription($this);
        }

        return $this;
    }

    public function getAdresse(): ?Adresse
    {
        return $this->adresse;
    }

    public function setAdresse(?Adresse $adresse): self
    {
        $this->adresse = $adresse;

        return $this;
    }

    public function remplissage(): Remplissage
    {
        $remplissage = new Remplissage();
        foreach ($this->formations as $formation) {
            $remplissage->addRemplissage($formation->getRemplissage());
        }

        return $remplissage;
    }

    public function getTelStandard(): ?string
    {
        return $this->telStandard;
    }

    public function setTelStandard(?string $telStandard): self
    {
        $this->telStandard = $telStandard;

        return $this;
    }

    public function getTelComplementaire(): ?string
    {
        return $this->telComplementaire;
    }

    public function setTelComplementaire(?string $telComplementaire): self
    {
        $this->telComplementaire = $telComplementaire;

        return $this;
    }

    public function getMailContact(): ?string
    {
        return $this->mailContact;
    }

    public function setMailContact(?string $mailContact): self
    {
        $this->mailContact = $mailContact;

        return $this;
    }

    public function getUrlSite(): ?string
    {
        return $this->urlSite;
    }

    public function setUrlSite(?string $urlSite): self
    {
        $this->urlSite = $urlSite;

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

    /**
     * @return Collection<int, Formation>
     */
    public function getFormationsPortees(): Collection
    {
        return $this->formationsPortees;
    }

    public function addFormationsPortee(Formation $formationsPortee): self
    {
        if (!$this->formationsPortees->contains($formationsPortee)) {
            $this->formationsPortees->add($formationsPortee);
            $formationsPortee->setComposantePorteuse($this);
        }

        return $this;
    }

    public function removeFormationsPortee(Formation $formationsPortee): self
    {
        if ($this->formationsPortees->removeElement($formationsPortee)) {
            // set the owning side to null (unless already changed)
            if ($formationsPortee->getComposantePorteuse() === $this) {
                $formationsPortee->setComposantePorteuse(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, FicheMatiere>
     */
    public function getFicheMatieres(): Collection
    {
        return $this->ficheMatieres;
    }

    public function addFicheMatiere(FicheMatiere $ficheMatiere): static
    {
        if (!$this->ficheMatieres->contains($ficheMatiere)) {
            $this->ficheMatieres->add($ficheMatiere);
            $ficheMatiere->addComposante($this);
        }

        return $this;
    }

    public function removeFicheMatiere(FicheMatiere $ficheMatiere): static
    {
        if ($this->ficheMatieres->removeElement($ficheMatiere)) {
            $ficheMatiere->removeComposante($this);
        }

        return $this;
    }

    public function getCodeComposante(): ?string
    {
        return $this->codeComposante;
    }

    public function setCodeComposante(?string $codeComposante): static
    {
        $this->codeComposante = $codeComposante;

        return $this;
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

    public function getEtablissement(): ?Etablissement
    {
        return $this->etablissement;
    }

    public function setEtablissement(?Etablissement $etablissement): static
    {
        $this->etablissement = $etablissement;

        return $this;
    }

    public function isInscriptionUniquement(): ?bool
    {
        return $this->inscriptionUniquement ?? false;
    }

    public function setInscriptionUniquement(?bool $inscriptionUniquement): static
    {
        $this->inscriptionUniquement = $inscriptionUniquement;

        return $this;
    }

    public function getComposanteParent(): ?self
    {
        return $this->composanteParent;
    }

    public function setComposanteParent(?self $composanteParent): static
    {
        $this->composanteParent = $composanteParent;

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getComposantes(): Collection
    {
        return $this->composantes;
    }

    public function addComposante(self $composante): static
    {
        if (!$this->composantes->contains($composante)) {
            $this->composantes->add($composante);
            $composante->setComposanteParent($this);
        }

        return $this;
    }

    public function removeComposante(self $composante): static
    {
        if ($this->composantes->removeElement($composante)) {
            // set the owning side to null (unless already changed)
            if ($composante->getComposanteParent() === $this) {
                $composante->setComposanteParent(null);
            }
        }

        return $this;
    }

    public function getPlaquetteRubriquesFormation(): array
    {
        $storage = $this->plaquette_rubriques ?? [];
        if (isset($storage['formation']) && is_array($storage['formation'])) {
            $rubriques = array_merge(self::RUBRIQUES_FORMATION, $storage['formation']);
        } else {
            // Rétro-compatibilité avec l'ancien format plat
            $rubriques = [];
            foreach (self::RUBRIQUES_FORMATION as $key => $defaultPos) {
                $rubriques[$key] = array_key_exists($key, $storage) ? $storage[$key] : $defaultPos;
            }
        }

        asort($rubriques);
        return $rubriques;
    }

    public function setPlaquetteRubriquesFormation(array $rubriques): static
    {
        $storage = $this->plaquette_rubriques ?? [];
        $storage['formation'] = $rubriques;
        $this->plaquette_rubriques = $storage;

        return $this;
    }

    public function getPlaquetteRubriquesParcours(): array
    {
        $storage = $this->plaquette_rubriques ?? [];
        if (isset($storage['parcours']) && is_array($storage['parcours'])) {
            $rubriques = array_merge(self::RUBRIQUES_PARCOURS, $storage['parcours']);
        } else {
            // Rétro-compatibilité avec l'ancien format plat
            $rubriques = [];
            foreach (self::RUBRIQUES_PARCOURS as $key => $defaultPos) {
                $rubriques[$key] = array_key_exists($key, $storage) ? $storage[$key] : $defaultPos;
            }
        }

        asort($rubriques);
        return $rubriques;
    }

    public function setPlaquetteRubriquesParcours(array $rubriques): static
    {
        $storage = $this->plaquette_rubriques ?? [];
        $storage['parcours'] = $rubriques;
        $this->plaquette_rubriques = $storage;

        return $this;
    }


    /**
     * @return array<string, list<string>>
     */
    public function getPlaquetteChampsMasques(): array
    {
        return $this->plaquette_rubriques['champsMasques'] ?? [];
    }

    public function togglePlaquetteChamp(string $rubrique, string $champ): static
    {
        if (!in_array($champ, self::CHAMPS_PLAQUETTE[$rubrique] ?? [], true)) {
            throw new \InvalidArgumentException(sprintf('Champ de plaquette inconnu : %s.%s', $rubrique, $champ));
        }

        $masques = $this->getPlaquetteChampsMasques();
        $champs = $masques[$rubrique] ?? [];
        $champs = in_array($champ, $champs, true)
            ? array_values(array_diff($champs, [$champ]))
            : [...$champs, $champ];

        if ($champs === []) {
            unset($masques[$rubrique]);
        } else {
            $masques[$rubrique] = $champs;
        }

        return $this->setPlaquetteChampsMasques($masques);
    }

    public function resetPlaquetteChamps(string $section): static
    {
        $rubriques = $section === 'formation' ? self::RUBRIQUES_FORMATION : self::RUBRIQUES_PARCOURS;

        return $this->setPlaquetteChampsMasques(array_diff_key($this->getPlaquetteChampsMasques(), $rubriques));
    }

    /**
     * @param array<string, list<string>> $masques
     */
    private function setPlaquetteChampsMasques(array $masques): static
    {
        $storage = $this->plaquette_rubriques ?? [];
        $storage['champsMasques'] = $masques;
        $this->plaquette_rubriques = $storage;

        return $this;
    }

    public function getPlaquetteCouleur(): string
    {
        return $this->plaquette_rubriques['couleur'] ?? self::COULEUR_PLAQUETTE_DEFAUT;
    }

    /**
     * Couleur principale du PDF. `null` rétablit la couleur par défaut.
     */
    public function setPlaquetteCouleur(?string $couleur): static
    {
        $storage = $this->plaquette_rubriques ?? [];

        if ($couleur === null) {
            unset($storage['couleur']);
        } else {
            // La valeur est écrite dans le CSS du PDF : seul le format #rrggbb passe
            if (preg_match('/^#[0-9a-f]{6}$/iD', $couleur) !== 1) {
                throw new \InvalidArgumentException('Couleur invalide.');
            }
            if (self::contrasteAvecBlanc($couleur) < 4.5) {
                throw new \InvalidArgumentException('Couleur trop claire : le texte blanc des pastilles serait illisible.');
            }
            $storage['couleur'] = strtolower($couleur);
        }

        $this->plaquette_rubriques = $storage;

        return $this;
    }

    /**
     * @return array{adresse: bool, mail: bool}
     */
    public function getPlaquettePied(): array
    {
        return $this->plaquette_rubriques['pied'] ?? ['adresse' => true, 'mail' => true];
    }

    public function setPlaquettePied(bool $adresse, bool $mail): static
    {
        $storage = $this->plaquette_rubriques ?? [];
        $storage['pied'] = ['adresse' => $adresse, 'mail' => $mail];
        $this->plaquette_rubriques = $storage;

        return $this;
    }

    /**
     * Lignes de contact à écrire dans le pied de page du PDF.
     *
     * @return list<string>
     */
    public function getPlaquetteContacts(): array
    {
        $pied = $this->getPlaquettePied();
        $lignes = [];

        if ($pied['adresse'] && $this->adresse !== null) {
            $lignes[] = implode(', ', array_filter([
                $this->adresse->getAdresse1(),
                $this->adresse->getAdresse2(),
                trim($this->adresse->getCodePostal() . ' ' . $this->adresse->getVille()),
            ]));
        }

        if ($pied['mail']) {
            $lignes[] = (string) $this->mailContact;
        }

        return array_values(array_filter($lignes));
    }

    // Rapport de contraste WCAG 2
    private static function contrasteAvecBlanc(string $couleur): float
    {
        $luminance = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $poids) {
            $canal = hexdec(substr($couleur, 1 + 2 * $i, 2)) / 255;
            $luminance += $poids * ($canal <= 0.04045 ? $canal / 12.92 : (($canal + 0.055) / 1.055) ** 2.4);
        }

        return 1.05 / ($luminance + 0.05);
    }

    public function getPlaquetteRubriques(): ?array
    {
        // Renvoie l'ensemble des rubriques fusionnées pour préserver la rétro-compatibilité
        $formation = $this->getPlaquetteRubriquesFormation();
        $parcours = $this->getPlaquetteRubriquesParcours();

        return array_merge($formation, $parcours);
    }

    public function setPlaquetteRubriques(?array $plaquette_rubriques): static
    {
        $this->plaquette_rubriques = $plaquette_rubriques;

        return $this;
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function setLogo(?string $logo): static
    {
        $this->logo = $logo;

        return $this;
    }


    public function getHeaderPlaquette(): ?string
    {
        return $this->headerPlaquette;
    }

    public function setHeaderPlaquette(?string $headerPlaquette): static
    {
        $this->headerPlaquette = $headerPlaquette;

        return $this;
    }

    public function getFooterPlaquette(): ?string
    {
        return $this->footerPlaquette;
    }

    public function setFooterPlaquette(?string $footerPlaquette): static
    {
        $this->footerPlaquette = $footerPlaquette;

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
            $userProfil->setComposante($this);
        }

        return $this;
    }

    public function removeUserProfil(UserProfil $userProfil): static
    {
        if ($this->userProfils->removeElement($userProfil)) {
            // set the owning side to null (unless already changed)
            if ($userProfil->getComposante() === $this) {
                $userProfil->setComposante(null);
            }
        }

        return $this;
    }
}
