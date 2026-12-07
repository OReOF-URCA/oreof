<?php

namespace App\Entity;

use App\Enums\TypeModificationDpeEnum;
use App\Repository\DpeParcoursRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DpeParcoursRepository::class)]
class DpeParcours
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'dpeParcours')]
    private ?CampagneCollecte $campagneCollecte = null;

    #[ORM\ManyToOne(cascade: ['persist'], inversedBy: 'dpeParcours', fetch: 'EAGER')]
    private ?Parcours $parcours = null;

    #[ORM\Column]
    private array $etatValidation = []; //le workflow

    #[ORM\Column]
    private array $etatPublication = ['non_publie' => 1];

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?DateTimeInterface $datePublicationOffre = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?DateTimeInterface $datePublicationMaquettes = null;

    #[ORM\Column(length: 10)]
    private ?string $version = '0.1';

    #[ORM\Column(length: 255, nullable: true, enumType: TypeModificationDpeEnum::class)]
    private ?TypeModificationDpeEnum $etatReconduction;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $created;

    #[ORM\ManyToOne(inversedBy: 'dpeParcours', fetch: 'EAGER')]
    private ?Formation $formation = null;


    public function __construct()
    {
        $this->created = new DateTime();
        $this->etatReconduction = TypeModificationDpeEnum::CREATION;
        $this->etatPublication = ['non_publie' => 1];
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getParcours(): ?Parcours
    {
        return $this->parcours;
    }

    public function setParcours(?Parcours $parcours): static
    {
        $this->parcours = $parcours;

        return $this;
    }

    public function getEtatValidation(): array
    {
        return $this->etatValidation;
    }

    public function setEtatValidation(array $etatValidation): static
    {
        $this->etatValidation = $etatValidation;

        return $this;
    }

    public function getEtatValidationPlace(): ?string
    {
        $place = array_key_first($this->etatValidation);

        return is_string($place) && $place !== '' ? $place : null;
    }

    public function getEtatPublication(): array
    {
        try {
            return [] === $this->etatPublication ? ['non_publie' => 1] : $this->etatPublication;
        } catch (\Error) { // @phpstan-ignore catch.neverThrown
            return ['non_publie' => 1];
        }
    }

    public function setEtatPublication(array $etatPublication): static
    {
        $this->etatPublication = $etatPublication;

        return $this;
    }

    public function getEtatPublicationPlace(): string
    {
        $place = array_key_first($this->getEtatPublication());

        return is_string($place) && $place !== '' ? $place : 'non_publie';
    }

    public function getDatePublicationOffre(): ?DateTimeInterface
    {
        return $this->datePublicationOffre;
    }

    public function setDatePublicationOffre(?DateTimeInterface $datePublicationOffre): static
    {
        $this->datePublicationOffre = $datePublicationOffre;

        return $this;
    }

    public function getDatePublicationMaquettes(): ?DateTimeInterface
    {
        return $this->datePublicationMaquettes;
    }

    public function setDatePublicationMaquettes(?DateTimeInterface $datePublicationMaquettes): static
    {
        $this->datePublicationMaquettes = $datePublicationMaquettes;

        return $this;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function setVersion(string $version = '0.1'): static
    {
        $this->version = $version;

        return $this;
    }

    public function getEtatReconduction(): ?TypeModificationDpeEnum
    {
        return $this->etatReconduction;
    }

    public function setEtatReconduction(?TypeModificationDpeEnum $etatReconduction): static
    {
        $this->etatReconduction = $etatReconduction;

        return $this;
    }

    public function getCreated(): ?DateTimeInterface
    {
        return $this->created;
    }

    public function setCreated(DateTimeInterface $created): static
    {
        $this->created = $created;

        return $this;
    }

    public function getFormation(): ?Formation
    {
        return $this->formation;
    }

    public function setFormation(?Formation $formation): static
    {
        $this->formation = $formation;

        return $this;
    }

    public function withCfvu() : bool
    {
        return $this->getEtatReconduction() === TypeModificationDpeEnum::MODIFICATION_MCCC ||
        $this->getEtatReconduction() === TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE;
    }

    public function updateMinorVersion(): void
    {
        if ($this->getVersion() === null) {
            $this->setVersion('1.0');
        } else {
            $version = explode('.', $this->getVersion());

            $version[1] = (int)$version[1] + 1;
            $this->setVersion($version[0].'.'.$version[1]);
        }
    }

    public function isPubliable(): bool
    {
        return in_array(
                $this->getEtatPublicationPlace(),
                ['a_publier_offre', 'a_republier_offre', 'a_publier_maquettes'],
                true,
            ) || array_key_exists('valide_a_publier', $this->getEtatValidation());
    }

    public function isOffrePubliee(): bool
    {
        return in_array(
                $this->getEtatPublicationPlace(),
                ['publie_offre', 'a_republier_offre', 'publie_maquettes'],
                true,
            ) || (
                $this->getEtatPublicationPlace() === 'a_publier_maquettes'
                && $this->datePublicationOffre !== null
            );
    }

    public function isMaquettesPubliees(): bool
    {
        return $this->getEtatPublicationPlace() === 'publie_maquettes'
            || array_key_exists('publie', $this->getEtatValidation());
    }

    public function isPublie(): bool
    {
        return $this->isOffrePubliee() || $this->isMaquettesPubliees();
    }

    public function isEligiblePublicationOffre(): bool
    {
        $formation = $this->getFormation() ?? $this->getParcours()?->getFormation();
        $isClassique = $formation?->isClassique() ?? true;
        $place = $this->getEtatValidationPlace();

        if ($isClassique) {
            return in_array($place, ['tacite_reconduction', 'valide_sans_cfvu', 'valide_cfvu'], true);
        }

        return in_array($place, ['tacite_reconduction', 'valide_ses', 'valide_cfvu'], true);
    }

    public function isEligiblePublicationMaquettes(): bool
    {
        $formation = $this->getFormation() ?? $this->getParcours()?->getFormation();
        $isClassique = $formation?->isClassique() ?? true;
        $place = $this->getEtatValidationPlace();

        if ($isClassique) {
            return $place === 'valide_cfvu';
        }

        return in_array($place, ['valide_ses', 'valide_cfvu'], true);
    }

    public function isReouvert(): bool
    {
        return ($this->getEtatReconduction() === TypeModificationDpeEnum::MODIFICATION_TEXTE ||
            $this->getEtatReconduction() === TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE ||
            $this->getEtatReconduction() === TypeModificationDpeEnum::MODIFICATION_MCCC);
    }

    public function etatDemande(): ?DpeDemande
    {
        // récupère la dernière demande (selon le champs updated) associée à ce parcours ou à la formation si pas de parcours ?
        $demandes = $this->getParcours()?->getDpeDemandes()->toArray();
        if (count($demandes) === 0 && $this->getParcours()?->isParcoursDefaut()) {
            $demandes = $this->getFormation()?->getDpeDemandes()->toArray();
        }

        if (empty($demandes)) {
            return null;
        }

        usort($demandes, function (DpeDemande $a, DpeDemande $b) {
            return $b->getUpdated()?->getTimestamp() <=> $a->getUpdated()?->getTimestamp();
        });

        // tester si la demande est cloturée
        if ($demandes[0]->getDateCloture() !== null) {
            return null; // la dernière demande est cloturée
        }

        return $demandes[0];
    }

    public function isNonOuvert(): bool
    {
        return $this->getEtatReconduction()?->isFerme() ?? false;
    }

    public function isOuvert(): bool
    {
        return !$this->isNonOuvert();
    }
}
