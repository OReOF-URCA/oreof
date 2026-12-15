<?php

namespace App\Command;

use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\SerializerInterface;

#[AsCommand(
    name: 'app:update-descriptif-haut',
    description: "Met à jour les descriptifs haut de l'offre de formation",
)]
class UpdateDescriptifHautCommand{
    /**
     * @var string LIBELLE_ANNEE_CIBLE Année qui sert à remplacer les libellés des descriptifs haut.
     */
    const string LIBELLE_ANNEE_CIBLE = '2027-2028';
    /**
     * @var string LIBELLE_ANNEE_ACTUELLE Année à remplacer par l'année cible
     */
    const string LIBELLE_ANNEE_ACTUELLE = '2026-2027';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SerializerInterface $serializer,
        private Filesystem $fs,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option("Changer l'année universitaire (ex: 2026-2027 --> 2027-2028)", 'change-dates')] bool $changeDates = false,
        #[Option('Applique les transformations (faux par défaut)', 'apply-changes')] bool $applyChanges = false,
        #[Option('Exporte les résultats au format CSV - (src/export)', 'export-to-csv')] bool $exportResultToCsv = false,
    ): int {
        $campagneCollecteDefaut = $this->entityManager->getRepository(CampagneCollecte::class)
            ->findOneBy(['defaut' => 1]);
        $parcoursArray = $this->entityManager->getRepository(Parcours::class)
            ->findAllParcoursForDpe($campagneCollecteDefaut);

        if($changeDates) {
            $currentLibelle = $campagneCollecteDefaut->getLibelle();
            $io->writeln("\nMise à jour des descriptifs haut des parcours.");
            $io->writeln('Année récupérée : ' . $currentLibelle);
            $io->writeln("La commande va mettre à jour les valeurs " . self::LIBELLE_ANNEE_ACTUELLE . " par " . self::LIBELLE_ANNEE_CIBLE);
            $proceeding = $io->ask("Souhaitez-vous continuer ? [Y/n]", 'n', fn($answer) => $answer === 'Y');
            if(!$proceeding) {
                $io->writeln("Annulation utilisateur. La commande ne s'est pas exécutée");
                return Command::SUCCESS;
            }

            $parcoursArray = array_filter($parcoursArray, fn($p) => !in_array($p->getDescriptifHautPageAffichage(), ["", null], true));
            $output = array_map(fn($p) => [
                $p->getFormation()->getTypeDiplome()->getLibelle(),
                $p->getFormation()->getDisplay(),
                $p->getDisplay(),
                $p->getDescriptifHautPageAffichage(),
                $this->updateDateDescriptifHaut($p),
            ], $parcoursArray);
            $output = [
                [   "Type de Diplôme", "Formation", "Parcours", 
                    "Descriptif Haut - Actuel", "Descriptif Haut - Remplacement"
                ], 
                ...$output
            ];

            if($exportResultToCsv) {
                $fileName = 'Update-Descriptif-Result-' . (new DateTime())->format('d-m-Y-H-i') . '.csv';
                $csvContent = $this->serializer->serialize($output, 'csv', [CsvEncoder::NO_HEADERS_KEY => true]);
                $this->fs->appendToFile(__DIR__ . "/../../export/" . $fileName, $csvContent);
                $io->writeln("L'export a été enregistré avec succès ! (src/export)");
            }

            if($applyChanges) {
                $io->writeln("Enregistrement en base de données...");
                $this->entityManager->flush();
                $io->writeln("Changements appliqués avec succès.");
                return Command::SUCCESS;
            }

            $io->writeln("Aucun changement effectué en base de données.");
            $io->writeln("Pour appliquer les modifications, utiliser 'apply-changes'");
            $io->writeln("Fin de la commande.");
            return Command::SUCCESS;
        }

        $io->warning("Aucune option précisée. Options disponibles : ['changes-dates', 'apply-changes', 'export-to-csv']");
        return Command::INVALID;
    }

    private function updateDateDescriptifHaut(Parcours $p) : string {
        $p->setDescriptifHautPage(preg_replace(
            '/' . self::LIBELLE_ANNEE_ACTUELLE .'/', self::LIBELLE_ANNEE_CIBLE,
            $p->getDescriptifHautPage()
        ));
        $p->setDescriptifHautPageAutomatique(preg_replace(
            '/' . self::LIBELLE_ANNEE_ACTUELLE .'/', self::LIBELLE_ANNEE_CIBLE,
            $p->getDescriptifHautPageAutomatique()
        ));

        return $p->getDescriptifHautPageAffichage();
    }
}
