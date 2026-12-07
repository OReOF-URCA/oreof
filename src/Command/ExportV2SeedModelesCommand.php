<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ExportV2ModeleRepository;
use App\Service\ExportV2\ExportV2DefaultModeles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:export-v2:seed-modeles',
    description: 'Initialise en base de données les modèles d\'export V2 par défaut manquants',
)]
final class ExportV2SeedModelesCommand extends Command
{
    public function __construct(
        private readonly ExportV2DefaultModeles   $defaultModeles,
        private readonly EntityManagerInterface   $entityManager,
        private readonly ExportV2ModeleRepository $modeleRepository,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $created = $this->defaultModeles->seedMissing($this->entityManager, $this->modeleRepository);

        $io->success(sprintf('%d modèle(s) d\'export V2 créé(s).', $created));

        return Command::SUCCESS;
    }
}
