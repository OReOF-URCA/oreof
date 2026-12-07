<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ExportV2;

use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\ExportV2Modele;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Entity\User;
use App\Entity\Ville;
use App\Referentiel\ReferentielManager;
use App\Service\ExportV2\Block\IdentifiantsColumnBlock;
use App\Service\ExportV2\Block\ResponsablesColumnBlock;
use App\Service\ExportV2\Block\StatutDpeColumnBlock;
use App\Service\ExportV2\Dataset\ExportV2DetailDatasetInterface;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2BaseRowBuilder;
use App\Service\ExportV2\ExportV2ColumnCatalog;
use App\Service\ExportV2\ExportV2PresetRegistry;
use App\Service\VolumeHoraireParcoursCalculator;
use App\TypeDiplome\TypeDiplomeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ExportV2PresetRegistryTest extends TestCase
{
    public function testResolveColumnKeysOrdersCustomColumnsAndHandlesDetailPreset(): void
    {
        $catalog = $this->createColumnCatalog(['FI' => 'Formation initiale', 'FC' => 'Formation continue']);

        $detailDataset = new class implements ExportV2DetailDatasetInterface {
            public function getCode(): string
            {
                return 'cap';
            }

            public function getLabel(): string
            {
                return 'Export CAP';
            }

            public function getDescription(): string
            {
                return 'Description';
            }

            public function getSheetTitle(): string
            {
                return 'CAP';
            }

            public function getFilenamePrefix(): string
            {
                return 'export-v2-cap';
            }

            public function getColumns(): array
            {
                return [new ExportV2Column('col', 'Col')];
            }

            public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array
            {
                return ['rows' => [], 'total' => 0];
            }
        };

        $registry = new ExportV2PresetRegistry(
            [
                new IdentifiantsColumnBlock(),
                new ResponsablesColumnBlock(),
                new StatutDpeColumnBlock(),
            ],
            [$detailDataset],
            $catalog,
        );

        // Custom ordered columns preserve user-chosen order and resolve aliases
        $filterCustom = new ExportV2Filter(
            preset: 'custom',
            columns: ['parcours_code_apogee', 'unknown_col', 'rncp_code', 'dpe_validation'],
        );
        self::assertSame(
            ['parcours_code_apogee', 'formation_rncp', 'dpe_validation'],
            $registry->resolveColumnKeys($filterCustom),
        );

        // Legacy blocks[] still resolve cleanly when no explicit columns[] provided
        $filterLegacyBlocks = new ExportV2Filter(preset: 'custom', blocks: ['identifiants']);
        self::assertSame(
            ['id_formation', 'formation_sigle', 'id_parcours', 'parcours_sigle', 'parcours_code_apogee', 'dpe_version'],
            $registry->resolveColumnKeys($filterLegacyBlocks),
        );

        // Detail dataset returns no parcours column keys even if columns[] passed
        $filterDetail = new ExportV2Filter(preset: 'cap', columns: ['dpe_validation']);
        self::assertSame([], $registry->resolveColumnKeys($filterDetail));
        self::assertTrue($registry->getPreset('cap')->isDetail());
    }

    /**
     * @param array<string, string> $regimes
     */
    private function createColumnCatalog(array $regimes = []): ExportV2ColumnCatalog
    {
        $refManager = $this->createStub(ReferentielManager::class);
        $refManager->method('choices')->willReturn($regimes);

        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new \RuntimeException('Not found');
            }

            public function has(string $id): bool
            {
                return false;
            }
        };

        $calculator = new VolumeHoraireParcoursCalculator(new TypeDiplomeResolver($container));

        return new ExportV2ColumnCatalog(
            new ExportV2BaseRowBuilder(),
            $refManager,
            $calculator,
        );
    }

    public function testFilterFromArrayParsesScopeFormationsParcoursSelectedRowsAndModele(): void
    {
        $filter = ExportV2Filter::fromArray([
            'preset' => 'modele_7',
            'composanteScope' => 'all',
            'composantes' => ['3', '7', 'invalid'],
            'formations' => ['10', '15'],
            'parcoursIds' => ['101', '102'],
            'selectedDpeIds' => ['501', '502'],
            'typeDiplomes' => ['2'],
            'etatOuverture' => 'ouvert',
            'alternanceOnly' => '1',
            'search' => '  Informatique  ',
            'columns' => ['formation_sigle', 'parcours_code_apogee', 'formation_sigle'],
        ], lockedComposanteId: 12);

        self::assertSame('modele_7', $filter->preset);
        self::assertSame(7, $filter->modeleId);
        self::assertSame(ExportV2Filter::SCOPE_CURRENT, $filter->composanteScope);
        self::assertSame([12], $filter->composanteIds);
        self::assertSame([10, 15], $filter->formationIds);
        self::assertSame([101, 102], $filter->parcoursIds);
        self::assertSame([501, 502], $filter->selectedDpeIds);
        self::assertSame([2], $filter->typeDiplomeIds);
        self::assertSame('ouvert', $filter->etatOuverture);
        self::assertTrue($filter->alternanceOnly);
        self::assertSame('Informatique', $filter->search);
        self::assertSame(['formation_sigle', 'parcours_code_apogee'], $filter->columns);
    }

    public function testColumnCatalogGroupsByEntityAndExtractsSelectedFields(): void
    {
        $catalog = $this->createColumnCatalog(['FI' => 'Formation initiale']);

        $groups = $catalog->getEntityGroups();
        $groupKeys = array_map(static fn($g): string => $g->key, $groups);
        self::assertContains('formation', $groupKeys);
        self::assertContains('parcours', $groupKeys);
        self::assertContains('dpe', $groupKeys);
        self::assertContains('responsables', $groupKeys);
        self::assertContains('semestres', $groupKeys);
        self::assertContains('volumes', $groupKeys);
        self::assertContains('identifiants', $groupKeys);

        $respMention = new User();
        $respMention->setNom('Dupont');
        $respMention->setPrenom('Alice');
        $respMention->setEmail('alice@univ.fr');
        $respMention->setUsername('adupont');

        $formation = (new Formation())
            ->setSigle('MINFO')
            ->setCodeRNCP('RNCP34567')
            ->setComposantePorteuse((new Composante())->setLibelle('UFR Sciences'))
            ->setTypeDiplome((new TypeDiplome())->setLibelle('Master'))
            ->setMention((new Mention())->setLibelle('Informatique'))
            ->setResponsableMention($respMention);

        $parcours = (new Parcours())
            ->setFormation($formation)
            ->setLibelle('IA')
            ->setCodeApogee('A')
            ->setHasStage(true)
            ->setNbHeuresStages(140)
            ->setLocalisation((new Ville())->setLibelle('Reims'));

        $dpe = (new DpeParcours())->setParcours($parcours);
        $context = new ExportV2Context((new CampagneCollecte())->setAnnee(2026));

        $baseRowBuilder = new ExportV2BaseRowBuilder();
        self::assertSame([
            'UFR Sciences',
            'Master',
            'Informatique (MINFO)',
            'IA',
            'Classique',
            'Reims',
        ], $baseRowBuilder->extractBaseValues($parcours));

        $values = $catalog->extractValues(
            $dpe,
            ['formation_sigle', 'formation_rncp', 'parcours_code_apogee', 'parcours_stage', 'parcours_stage_heures', 'resp_mention_nom'],
            $context,
        );

        self::assertSame([
            'MINFO',
            'RNCP34567',
            'A',
            'Oui',
            140.0,
            'DUPONT Alice',
        ], $values);
    }

    public function testCreatePresetFromSavedModeleAndVisibilityRules(): void
    {
        $catalog = $this->createColumnCatalog();
        $registry = new ExportV2PresetRegistry([], [], $catalog);

        $auteur = (new User())->setUsername('creator');
        $refAuteur = new \ReflectionProperty(User::class, 'id');
        $refAuteur->setValue($auteur, 10);

        $autreUser = (new User())->setUsername('other');
        $refAutre = new \ReflectionProperty(User::class, 'id');
        $refAutre->setValue($autreUser, 20);

        $compA = (new Composante())->setLibelle('UFR Sciences')->setSigle('SCI');
        $refCompA = new \ReflectionProperty(Composante::class, 'id');
        $refCompA->setValue($compA, 1);

        $compB = (new Composante())->setLibelle('UFR Lettres')->setSigle('LSH');
        $refCompB = new \ReflectionProperty(Composante::class, 'id');
        $refCompB->setValue($compB, 2);

        $modeleEtab = (new ExportV2Modele())
            ->setCode('synthese')
            ->setLibelle('Synthèse établissement')
            ->setColumnKeys(['formation_rncp', 'parcours_alternance'])
            ->setVisibilite(ExportV2Modele::VISIBILITE_ETABLISSEMENT);

        $presetEtab = $registry->createPresetFromModele($modeleEtab, $auteur, false);
        self::assertSame('Synthèse établissement', $presetEtab->label);
        self::assertSame(['formation_rncp', 'parcours_alternance'], $presetEtab->defaultColumns);
        self::assertSame(ExportV2Modele::VISIBILITE_ETABLISSEMENT, $presetEtab->visibilite);
        self::assertFalse($presetEtab->canManageModele);
        self::assertTrue($registry->isModeleVisibleForContext($modeleEtab, $auteur, false, $compA));
        self::assertTrue($registry->canManageModele($modeleEtab, $auteur, true));

        $modeleAdminSes = (new ExportV2Modele())
            ->setCode('cfvu')
            ->setLibelle('Tableau CFVU')
            ->setColumnKeys(['dpe_validation'])
            ->setVisibilite(ExportV2Modele::VISIBILITE_ADMIN_SES);
        self::assertFalse($registry->isModeleVisibleForContext($modeleAdminSes, $auteur, false, $compA));
        self::assertTrue($registry->isModeleVisibleForContext($modeleAdminSes, $auteur, true, $compA));
        self::assertTrue($registry->isModeleVisibleForContext($modeleAdminSes, $auteur, true, null));

        $modeleCompA = (new ExportV2Modele())
            ->setLibelle('Modèle Sciences')
            ->setColumnKeys(['parcours_stage'])
            ->setVisibilite(ExportV2Modele::VISIBILITE_COMPOSANTE)
            ->setComposante($compA)
            ->setAuteur($auteur);
        self::assertTrue($registry->isModeleVisibleForContext($modeleCompA, $autreUser, false, $compA));
        self::assertFalse($registry->isModeleVisibleForContext($modeleCompA, $autreUser, false, $compB));
        self::assertTrue($registry->isModeleVisibleForContext($modeleCompA, $autreUser, true, null));
        self::assertTrue($registry->canManageModele($modeleCompA, $auteur, false));
        self::assertFalse($registry->canManageModele($modeleCompA, $autreUser, false));
        self::assertTrue($registry->canManageModele($modeleCompA, $autreUser, true));

        $modelePerso = (new ExportV2Modele())
            ->setLibelle('Mon modèle perso')
            ->setColumnKeys(['id_parcours'])
            ->setVisibilite(ExportV2Modele::VISIBILITE_PERSONNEL)
            ->setComposante($compA)
            ->setAuteur($auteur);
        self::assertTrue($registry->isModeleVisibleForContext($modelePerso, $auteur, false, $compA));
        self::assertFalse($registry->isModeleVisibleForContext($modelePerso, $auteur, false, $compB));
        self::assertFalse($registry->isModeleVisibleForContext($modelePerso, $autreUser, true, $compA));
        self::assertTrue($registry->canManageModele($modelePerso, $auteur, false));
        self::assertFalse($registry->canManageModele($modelePerso, $autreUser, true));
    }
}
