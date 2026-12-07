<?php

namespace App\Command;

use App\Classes\GetDateConseilComposante;
use App\Classes\GetDpeParcours;
use App\Classes\GetHistorique;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\HistoriqueParcours;
use App\Entity\Parcours;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Workflow\WorkflowInterface;

#[AsCommand(
    name: 'app:publish-valid-parcours',
    description: 'Publie automatiquement les parcours programmés dans le workflow de publication',
)]
class PublishValidParcoursCommand extends Command
{

    private EntityManagerInterface $entityManager;

    private WorkflowInterface $dpeParcoursPublicationWorkflow;

    private GetHistorique $getHistorique;

    private Filesystem $filesystem;

    public function __construct(
        private GetDateConseilComposante $getDateConseilComposante,
        EntityManagerInterface $entityManager,
        #[Target('dpeParcoursPublication')]
        WorkflowInterface $dpeParcoursPublicationWorkflow,
        GetHistorique $getHistorique,
        Filesystem $filesystem,
    )
    {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->dpeParcoursPublicationWorkflow = $dpeParcoursPublicationWorkflow;
        $this->getHistorique = $getHistorique;
        $this->filesystem = $filesystem;
    }

    protected function configure(): void
    {
        $this->addOption(
            name: 'date-is-today',
            mode: InputOption::VALUE_NONE,
            description: "Met à jour le workflow et l'historique pour les parcours à publier aujourd'hui"
        )->addOption(
            name: 'export-missing',
            mode: InputOption::VALUE_REQUIRED,
            description: "Exporte dans un fichier Excel les parcours qui ne sont pas encore valides"
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        ini_set('memory_limit', '2048M');

        $io = new SymfonyStyle($input, $output);

        $dateIsToday = $input->getOption('date-is-today');

        $exportMissing = $input->getOption('export-missing');

        if ($dateIsToday) {
            $io->writeln("Récupération des parcours à publier aujourd'hui...");

            $campagne = $this->entityManager->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true]);
            if (null === $campagne) {
                $io->warning("Aucune campagne par défaut trouvée.");
                return Command::SUCCESS;
            }

            /** @var list<DpeParcours> $dpeList */
            $dpeList = $this->entityManager->getRepository(DpeParcours::class)
                ->findBy(['campagneCollecte' => $campagne]);

            $todayStr = (new DateTime('today'))->format('Y-m-d');
            $aTraiter = [];

            foreach ($dpeList as $dpeParcours) {
                $pubPlace = $dpeParcours->getEtatPublicationPlace();
                $transition = null;
                $dateRef = null;

                if ($pubPlace === 'a_publier_offre') {
                    $dateRef = $dpeParcours->getDatePublicationOffre();
                    $transition = 'publier_offre';
                } elseif ($pubPlace === 'a_republier_offre') {
                    $dateRef = $dpeParcours->getDatePublicationOffre();
                    $transition = 'republier_offre';
                } elseif ($pubPlace === 'a_publier_maquettes') {
                    $dateRef = $dpeParcours->getDatePublicationMaquettes();
                    $transition = 'publier_maquettes';
                }

                if (null === $transition || null === $dateRef) {
                    continue;
                }

                if ($dateRef->format('Y-m-d') <= $todayStr
                    && $this->dpeParcoursPublicationWorkflow->can($dpeParcours, $transition)) {
                    $aTraiter[] = ['dpe' => $dpeParcours, 'place' => $pubPlace, 'transition' => $transition];
                }
            }

            $nombreParcours = count($aTraiter);
            $io->writeln("Il y a {$nombreParcours} parcours à traiter.");

            try {
                if ($nombreParcours > 0) {
                    $adminUser = $this->entityManager->getRepository(User::class)->findOneBy(['username' => 'admin']);
                    $now = new DateTime();

                    foreach ($aTraiter as $item) {
                        /** @var DpeParcours $dpeParcours */
                        $dpeParcours = $item['dpe'];
                        $transition = $item['transition'];
                        $place = $item['place'];
                        $parcours = $dpeParcours->getParcours();

                        if ('publier_maquettes' === $transition && null === $dpeParcours->getDatePublicationOffre()) {
                            $dpeParcours->setDatePublicationOffre($now);
                        }

                        $this->dpeParcoursPublicationWorkflow->apply($dpeParcours, $transition);

                        if (null !== $parcours) {
                            $historiqueParcours = new HistoriqueParcours();
                            $historiqueParcours->setParcours($parcours);
                            $historiqueParcours->setDate($now);
                            $historiqueParcours->setUser($adminUser);
                            $historiqueParcours->setEtape($place);
                            $historiqueParcours->setEtat('valide');
                            $this->entityManager->persist($historiqueParcours);
                        }
                    }

                    $this->entityManager->flush();
                }

                $now = (new DateTime())->format('d-m-Y_H-i-s');
                $logTxt = "[{$now}] La publication des parcours s'est bien déroulée. (Total : {$nombreParcours})\n";
                $this->filesystem->appendToFile(__DIR__ . "/../../publication-cron/publication-cron.success.log", $logTxt);

                return Command::SUCCESS;

            } catch (Exception $e) {
                $now = (new DateTime())->format('d-m-Y_H-i-s');
                $logTxt = "[{$now}] La publication des parcours a rencontré une erreur.\nMessage : {$e->getMessage()}\n";
                $this->filesystem->appendToFile(__DIR__ . "/../../publication-cron/publication-cron.error.log", $logTxt);
                $io->writeln("Le script a rencontré une erreur. Le fichier de log a été généré.");

                return Command::FAILURE;
            }
        }
        if ($exportMissing) {
            if (in_array($exportMissing, ['not-valid', 'no-cfvu-date', 'no-conseil-date']) === false) {
                $io->warning("Option invalide : ({$exportMissing}) - Options disponibles : ['not-valid', 'no-cfvu-date', 'no-conseil-date']");
                return Command::INVALID;
            }
            $dpe = $this->entityManager
                ->getRepository(CampagneCollecte::class)
                ->findOneBy(['defaut' => true]);

            $parcoursArray = $this->entityManager
                ->getRepository(Parcours::class)
                ->findAllParcoursForDpe($dpe);

            $parcoursArray = $this->filterParcoursForMissingExport($parcoursArray, $exportMissing);
            $exportName = match ($exportMissing) {
                'not-valid' => 'non-valides',
                'no-cfvu-date' => 'valides-aucune-date-cfvu',
                'no-conseil-date' => 'valides-aucune-date-de-conseil',
            };

            $nombreParcours = count($parcoursArray);
            $io->writeln("Il y a {$nombreParcours} parcours qui ne sont pas encore validés");

            $exportExcel = array_map(function ($parcours) {
                $lastDpe = $parcours->getDpeParcours()->last();
                return [
                    $parcours->getFormation()->getDisplayLong() . " " . $parcours->getDisplay(),
                    $parcours->getSigle() ?? '---',
                    $parcours->getId(),
                    $lastDpe instanceof DpeParcours
                        ? ($lastDpe->getEtatValidationPlace() ?? "---")
                        : "---"
                ];
            }, $parcoursArray);

            $exportExcel = [['Libellé du Parcours', 'Sigle', 'Identifiant', "État"], ...$exportExcel];

            $io->writeln("Export Excel en cours...");

            $spreadsheet = new Spreadsheet();
            $activeWorksheet = $spreadsheet->getActiveSheet();
            $activeWorksheet->fromArray($exportExcel);

            $now = (new DateTime())->format('d-m-Y_H-i-s');
            $fileName = __DIR__ . "/../../export/{$now}-Parcours-{$exportName}.xlsx";

            $writer = new Xlsx($spreadsheet);
            $writer->save($fileName);

            $io->success('Export généré !');

            return Command::SUCCESS;
        }

        $io->warning("Aucune option spécifiée (--date-is-today ou --export-missing=<type>).");
        return Command::INVALID;
    }

    /**
     * @param array<int, Parcours> $parcoursArray
     * @return array<int, Parcours>
     */
    public function filterParcoursForMissingExport(array $parcoursArray, string $exportMissing): array
    {
        $validatedPlaces = ['valide_cfvu', 'valide_sans_cfvu', 'valide_ses'];

        return match ($exportMissing) {
            'not-valid' => array_filter(
                $parcoursArray,
                static function (Parcours $p) use ($validatedPlaces): bool {
                    $lastDpe = $p->getDpeParcours()->last();

                    return $lastDpe instanceof DpeParcours
                        && !in_array($lastDpe->getEtatValidationPlace(), $validatedPlaces, true);
                }
            ),
            'no-cfvu-date' => array_filter(
                $parcoursArray,
                function (Parcours $p): bool {
                    $dpeParcours = GetDpeParcours::getFromParcours($p);
                    $historiqueCfvu = $this->getHistorique
                            ->getHistoriqueParcoursLastStep($dpeParcours, 'soumis_cfvu')
                            ?->getDate() === null;
                    $lastDpe = $p->getDpeParcours()->last();
                    $isValide = $lastDpe instanceof DpeParcours
                        && ($lastDpe->getEtatValidationPlace() === 'valide_cfvu' || $lastDpe->isMaquettesPubliees());

                    return $historiqueCfvu && $isValide;
                }
            ),
            'no-conseil-date' => array_filter(
                $parcoursArray,
                function (Parcours $p): bool {
                    $dpeParcours = GetDpeParcours::getFromParcours($p);
                    $historiqueConseil = $this->getDateConseilComposante->getDateConseilComposante($dpeParcours) === null;
                    $lastDpe = $p->getDpeParcours()->last();
                    $isValide = $lastDpe instanceof DpeParcours
                        && ($lastDpe->getEtatValidationPlace() === 'valide_cfvu' || $lastDpe->isMaquettesPubliees());

                    return $historiqueConseil && $isValide;
                }
            ),
            default => [],
        };
    }
}
