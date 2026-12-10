<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/Export/ExportMccc.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 16/07/2023 10:49
 */

namespace App\Classes\Export;

use App\Entity\CampagneCollecte;
use App\Repository\DpeParcoursRepository;
use App\Repository\FormationRepository;
use App\TypeDiplome\TypeDiplomeResolver;
use App\Utils\Tools;
use DateTimeInterface;
use RuntimeException;
use ZipArchive;

class ExportMccc
{
    private string $dir;
    private TypeDiplomeResolver $typeDiplomeResolver;
    private array $formations;
    private CampagneCollecte $annee;
    private ?DateTimeInterface $date = null;
    private string $format = 'xlsx';
    private bool $isLight = false;

    public function __construct(
        protected FormationRepository $formationRepository,
        protected DpeParcoursRepository $dpeParcoursRepository,
    ) {
    }

    public function exportZip(): string
    {
        $baseDir = rtrim($this->dir, '/');
        $zipDir = $baseDir . '/zip/';
        $this->ensureDirectory($zipDir);

        $dir = match ($this->format) {
            'xlsx' => $baseDir . '/mccc/',
            'pdf' => $baseDir . '/pdf/',
            default => $baseDir . '/',
        };
        $this->ensureDirectory($dir);

        $zip = new ZipArchive();
        $fileName = 'export_mccc_' . date('YmdHis') . '.zip';
        $zipName = $zipDir . $fileName;
        if ($zip->open($zipName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(sprintf('Impossible de créer l’archive ZIP "%s".', $zipName));
        }

        $tabFiles = [];
        $versionFull = !$this->isLight;

        foreach ($this->formations as $dpeId) {
            $dpeParcours = $this->dpeParcoursRepository->findOneBy([
                'id' => $dpeId,
                'campagneCollecte' => $this->annee->getId(),
            ]);
            if ($dpeParcours === null) {
                continue;
            }

            $parcours = $dpeParcours->getParcours();
            if ($parcours === null) {
                continue;
            }

            $formation = $parcours->getFormation() ?? $dpeParcours->getFormation();
            if ($formation === null) {
                continue;
            }

            $typeDiplome = $this->typeDiplomeResolver->fromFormation($formation);
            $fichier = match ($this->format) {
                'xlsx' => $typeDiplome->exportAndSaveExcelMccc(
                    $dir,
                    $this->annee,
                    $parcours,
                    $this->date,
                    null,
                    $versionFull
                ),
                'pdf' => $typeDiplome->exportAndSavePdfMccc(
                    $dir,
                    $this->annee,
                    $parcours,
                    $this->date,
                    null,
                    $versionFull
                ),
                default => null,
            };

            if ($fichier === null || $fichier === '' || !is_file($dir . $fichier)) {
                continue;
            }

            $tabFiles[] = $fichier;
            $folder = trim(str_replace(['\\', '/'], '-', (string)$formation->getDisplay()));
            $entryName = $folder !== '' ? $folder . '/' . $fichier : $fichier;
            $zip->addFile(
                $dir . $fichier,
                $entryName
            );
        }

        if ($tabFiles === []) {
            $zip->addFromString(
                'README.txt',
                "Aucun fichier MCCC n'a pu être généré pour la sélection demandée.\n"
            );
        }

        $zip->close();

        // suppression des fichiers temporaires
        foreach (array_unique($tabFiles) as $file) {
            if (is_file($dir . $file)) {
                unlink($dir . $file);
            }
        }

        return $fileName;
    }

    public function exportVersionZip(): string
    {
        $baseDir = rtrim($this->dir, '/');
        $zipDir = $baseDir . '/zip/';
        $this->ensureDirectory($zipDir);

        $dir = $baseDir . '/mccc/';
        $this->ensureDirectory($dir);

        $zip = new ZipArchive();
        $fileName = 'export_mccc_versionnees_' . date('YmdHis') . '.zip';
        $zipName = $zipDir . $fileName;
        if ($zip->open($zipName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(sprintf('Impossible de créer l’archive ZIP "%s".', $zipName));
        }

        $tabFiles = [];

        foreach ($this->formations as $dpeId) {
            $dpeParcours = $this->dpeParcoursRepository->findOneBy([
                'id' => $dpeId,
                'campagneCollecte' => $this->annee->getId(),
            ]);
            if ($dpeParcours === null) {
                continue;
            }

            $parcours = $dpeParcours->getParcours();
            if ($parcours === null) {
                continue;
            }
            $formation = $parcours->getFormation() ?? $dpeParcours->getFormation();

            if ($formation !== null) {
                $typeDiplome = $this->typeDiplomeResolver->fromFormation($formation);
                if ($formation->isHasParcours() === true) {
                    $texte = $formation->gettypeDiplome()?->getLibelleCourt() . ' ' . $formation->getSigle() . ' ' . $parcours->getSigle();
                } else {
                    $texte = $formation->gettypeDiplome()?->getLibelleCourt() . ' ' . $formation->getSigle();
                }

                $fichierXlsx = Tools::FileName('MCCC - ' . $this->annee->getLibelle() . ' - ' . $texte);
                $fichier = $typeDiplome->exportExcelAndSaveVersionMccc(
                    $this->annee,
                    $parcours,
                    $dir,
                    $fichierXlsx
                );

                if ($fichier === '' || !is_file($dir . $fichier)) {
                    continue;
                }

                $tabFiles[] = $fichier;
                $zip->addFile(
                    $dir . $fichier,
                    $fichier
                );
            }
        }

        if ($tabFiles === []) {
            $zip->addFromString(
                'README.txt',
                "Aucun fichier MCCC versionné n'a pu être généré pour la sélection demandée.\n"
            );
        }

        $zip->close();

        // suppression des fichiers temporaires
        foreach (array_unique($tabFiles) as $file) {
            if (is_file($dir . $file)) {
                unlink($dir . $file);
            }
        }

        return $fileName;
    }

    public function export(
        string              $dir,
        TypeDiplomeResolver $typeDiplomeResolver,
        array               $formations,
        CampagneCollecte    $annee,
        ?DateTimeInterface $date = null,
        string              $format = 'xlsx',
        bool                $isLight = false
    ): void {
        $this->dir = $dir;
        $this->typeDiplomeResolver = $typeDiplomeResolver;
        $this->formations = $formations;
        $this->annee = $annee;
        $this->date = $date;
        $this->format = $format;
        $this->isLight = $isLight;
    }

    public function exportVersion(string $dir, TypeDiplomeResolver $typeDiplomeResolver, array $formations, CampagneCollecte $campagneCollecte): void
    {
        $this->dir = $dir;
        $this->typeDiplomeResolver = $typeDiplomeResolver;
        $this->formations = $formations;
        $this->annee = $campagneCollecte;
        $this->format = 'xlsx';
        $this->isLight = false;
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Impossible de créer le répertoire "%s".', $directory));
        }
    }
}
