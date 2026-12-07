<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Offre;

use App\Classes\MyGotenbergPdf;
use App\Entity\Annee;
use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Entity\DpeDemande;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Enums\TypeModificationDpeEnum;
use App\Referentiel\RegimeInscription;
use App\Repository\ComposanteRepository;
use App\Repository\DpeDemandeRepository;
use App\Repository\DpeParcoursRepository;
use App\Service\Export\ExportBranding;
use App\Service\Offre\SyntheseModificationsOffrePdfService;
use App\Service\ProjectDirProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Enumeration\EmulatedMediaType;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class SyntheseModificationsOffrePdfServiceTest extends TestCase
{
    public function testCollectModificationsTracksRegimesOnlyByYearAndRendersTemplateWithoutBlueTags(): void
    {
        $campagne = new CampagneCollecte();
        $campagne->setLibelle('2026-2027')->setAnnee(2026);

        $composante = new Composante();
        $this->setId($composante, 10);
        $composante->setLibelle('UFR Sciences Exactes et Naturelles');

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelle('Licence')->setLibelleCourt('L');

        $mentionOrigine = (new Mention())->setLibelle('Informatique');
        $mentionCourante = (new Mention())->setLibelle('Informatique');

        $formationOrigine = (new Formation())
            ->setTypeDiplome($typeDiplome)
            ->setMention($mentionOrigine)
            ->setComposantePorteuse($composante)
            ->setSigle('LINFO');
        $this->setId($formationOrigine, 100);

        $formation = (new Formation())
            ->setTypeDiplome($typeDiplome)
            ->setMention($mentionCourante)
            ->setComposantePorteuse($composante)
            ->setSigle('LINFO')
            ->setFormationOrigineCopie($formationOrigine);
        $this->setId($formation, 101);

        // Parcours existant : seule l'année 3 ajoute l'apprentissage (sans anneeOrigineCopie explicite)
        $parcoursOrigine = (new Parcours($formationOrigine))->setLibelle('Parcours A');
        $this->setId($parcoursOrigine, 200);
        $origA1 = (new Annee())->setOrdre(1)->setParcours($parcoursOrigine)->setRegimeInscription([RegimeInscription::FI]);
        $origA3 = (new Annee())->setOrdre(3)->setParcours($parcoursOrigine)->setRegimeInscription([RegimeInscription::FI]);
        $parcoursOrigine->addAnnee($origA1);
        $parcoursOrigine->addAnnee($origA3);

        $parcoursModifie = (new Parcours($formation))
            ->setLibelle('Parcours A')
            ->setParcoursOrigineCopie($parcoursOrigine);
        $this->setId($parcoursModifie, 201);
        $currA1 = (new Annee())->setOrdre(1)->setParcours($parcoursModifie)->setRegimeInscription([RegimeInscription::FI]);
        $currA3 = (new Annee())->setOrdre(3)->setParcours($parcoursModifie)->setRegimeInscription([
            RegimeInscription::FI,
            RegimeInscription::FI_APPRENTISSAGE,
        ]);
        $parcoursModifie->addAnnee($currA1);
        $parcoursModifie->addAnnee($currA3);

        $dpModifie = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcoursModifie)
            ->setEtatReconduction(TypeModificationDpeEnum::OUVERT);

        // Parcours nouvellement créé avec années dans le désordre et plusieurs régimes sur l'année 1
        $parcoursCree = (new Parcours($formation))->setLibelle('Nouveau Parcours');
        $this->setId($parcoursCree, 202);
        $newA2 = (new Annee())->setOrdre(2)->setParcours($parcoursCree)->setRegimeInscription([RegimeInscription::FC]);
        $newA1 = (new Annee())->setOrdre(1)->setParcours($parcoursCree)->setRegimeInscription([
            RegimeInscription::FC,
            RegimeInscription::FI,
        ]);
        $parcoursCree->addAnnee($newA2);
        $parcoursCree->addAnnee($newA1);

        $dpCree = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcoursCree)
            ->setEtatReconduction(TypeModificationDpeEnum::CREATION);

        // Autre formation avec modification d'intitulé de formation et de parcours (sans changement de régime)
        $formation2Origine = (new Formation())
            ->setTypeDiplome($typeDiplome)
            ->setMention((new Mention())->setLibelle('Ancien Nom'))
            ->setComposantePorteuse($composante)
            ->setSigle('M1');
        $this->setId($formation2Origine, 102);

        $formation2 = (new Formation())
            ->setTypeDiplome($typeDiplome)
            ->setMention((new Mention())->setLibelle('Nouveau Nom'))
            ->setComposantePorteuse($composante)
            ->setSigle('M1')
            ->setFormationOrigineCopie($formation2Origine);
        $this->setId($formation2, 103);

        $parcoursF2Orig = (new Parcours($formation2Origine))->setLibelle('Ancien Parcours Unique');
        $this->setId($parcoursF2Orig, 203);
        $f2OrigA1 = (new Annee())->setOrdre(1)->setParcours($parcoursF2Orig)->setRegimeInscription([
            RegimeInscription::FI,
            RegimeInscription::FC,
        ]);
        $parcoursF2Orig->addAnnee($f2OrigA1);

        $parcoursF2 = (new Parcours($formation2))
            ->setLibelle('Nouveau Parcours Unique')
            ->setParcoursOrigineCopie($parcoursF2Orig);
        $this->setId($parcoursF2, 204);
        $f2CurrA1 = (new Annee())->setOrdre(1)->setParcours($parcoursF2)->setRegimeInscription([
            RegimeInscription::FI,
            RegimeInscription::FC,
        ]);
        $parcoursF2->addAnnee($f2CurrA1);

        $dpF2 = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation2)
            ->setParcours($parcoursF2)
            ->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION_INTITULE);

        $demandeParcours = (new DpeDemande())
            ->setCampagneCollecte($campagne)
            ->setParcours($parcoursModifie)
            ->setArgumentaireDemande('Ouverture apprentissage en L3.');

        $service = $this->createService(
            [$dpModifie, $dpCree, $dpF2],
            [$demandeParcours],
            [$composante]
        );

        $report = $service->collectModifications($campagne);

        // La formation 1 ne doit PAS être comptée comme modifiée pour un simple changement de régime sur une année
        self::assertSame(0, $report['stats']['total_formations_creees']);
        self::assertSame(1, $report['stats']['total_formations_modifiees']);
        self::assertSame(1, $report['stats']['total_parcours_crees']);
        self::assertSame(2, $report['stats']['total_parcours_modifies']);
        self::assertSame(1, $report['stats']['total_composantes_avec_modifs']);

        $formations = $report['composantes'][0]['formations'];
        self::assertCount(2, $formations);

        $f1Entry = $formations[0];
        self::assertSame([], $f1Entry['modifications']);
        self::assertCount(2, $f1Entry['parcours']);

        // Parcours modifié : toutes les années listées + delta sur l'année modifiée + libellé parlant
        $pModifEntry = $f1Entry['parcours'][0];
        self::assertFalse($pModifEntry['is_creation']);
        self::assertCount(1, $pModifEntry['modifications']);
        $regModif = $pModifEntry['modifications'][0];
        self::assertSame('REGIMES', $regModif['type']);
        self::assertSame("Ajout d'un régime d'inscription", $regModif['label']);
        self::assertCount(1, $regModif['annees']);
        self::assertSame(3, $regModif['annees'][0]['ordre']);
        self::assertSame([RegimeInscription::FI_APPRENTISSAGE], $regModif['annees'][0]['ajouts']);
        self::assertSame([], $regModif['annees'][0]['suppressions']);

        self::assertCount(2, $pModifEntry['annees_regimes']);
        self::assertSame(1, $pModifEntry['annees_regimes'][0]['ordre']);
        self::assertSame([RegimeInscription::FI], $pModifEntry['annees_regimes'][0]['regimes']);
        self::assertSame([], $pModifEntry['annees_regimes'][0]['ajouts']);
        self::assertSame(3, $pModifEntry['annees_regimes'][1]['ordre']);
        self::assertSame(
            [RegimeInscription::FI, RegimeInscription::FI_APPRENTISSAGE],
            $pModifEntry['annees_regimes'][1]['regimes']
        );
        self::assertSame([RegimeInscription::FI_APPRENTISSAGE], $pModifEntry['annees_regimes'][1]['ajouts']);

        // Parcours créé : années triées, pas de clé 'regimes' au niveau parcours, pas de +/- sur création
        $pCreeEntry = $f1Entry['parcours'][1];
        self::assertTrue($pCreeEntry['is_creation']);
        self::assertArrayNotHasKey('regimes', $pCreeEntry['creation_details']);
        self::assertSame([1, 2], array_column($pCreeEntry['creation_details']['annees'], 'ordre'));
        self::assertSame([1, 2], array_column($pCreeEntry['annees_regimes'], 'ordre'));
        self::assertSame([], $pCreeEntry['annees_regimes'][0]['ajouts']);

        // Rendu Twig réel en strict_variables => true
        $projectDir = dirname(__DIR__, 4);
        $twig = new Environment(new FilesystemLoader($projectDir . '/templates'), [
            'strict_variables' => true,
        ]);

        $branding = new ExportBranding(new ProjectDirProvider($projectDir));
        $html = $twig->render('pdf/offre_synthese_modifications.html.twig', [
            'titre' => 'Synthèse des modifications de l\'offre',
            'campagne' => $campagne,
            'dateGeneration' => new \DateTimeImmutable('2026-11-30 10:00:00'),
            'stats' => $report['stats'],
            'composantes' => $report['composantes'],
            'allComposantesStats' => $report['allComposantesStats'],
            'oreofBranding' => $branding->getPalette(),
        ]);

        // Aucun badge bleu ni rappel par parcours / par formation
        self::assertStringNotContainsString('tag-regime', $html);
        self::assertStringNotContainsString('Avant :', $html);
        self::assertStringNotContainsString('Après :', $html);
        self::assertStringNotContainsString("Régimes d'inscription initiaux", $html);
        self::assertStringNotContainsString('Spécificités par année', $html);
        self::assertStringNotContainsString("Modification des régimes d'inscription de la formation", $html);
        self::assertStringNotContainsString("Modification des régimes d'inscription du parcours", $html);

        // Le type de modification/création apparaît avant l'intitulé concerné
        self::assertLessThan(
            strpos($html, 'Parcours : Parcours A'),
            strpos($html, "Ajout d'un régime d'inscription")
        );
        self::assertLessThan(
            strpos($html, 'Parcours : Nouveau Parcours'),
            strpos($html, 'Création de parcours')
        );
        self::assertLessThan(
            strpos($html, 'Licence - Nouveau Nom'),
            strpos($html, "Modification de l'intitulé de la formation")
        );

        // Parcours modifié : toutes les années listées à la virgule + pastille + sur l'année modifiée uniquement
        $posParcoursA = strpos($html, 'Parcours : Parcours A');
        $posParcoursCree = strpos($html, 'Parcours : Nouveau Parcours');
        $posFormation2 = strpos($html, 'Licence - Nouveau Nom');
        self::assertIsInt($posParcoursA);
        self::assertIsInt($posParcoursCree);
        self::assertIsInt($posFormation2);

        $parcoursABlock = substr($html, $posParcoursA, $posParcoursCree - $posParcoursA);
        self::assertStringContainsString('Année 1 :', $parcoursABlock);
        self::assertStringContainsString('Formation Initiale', $parcoursABlock);
        self::assertStringContainsString('Année 3 :', $parcoursABlock);
        self::assertStringContainsString('Formation Initiale, Formation Initiale en apprentissage', $parcoursABlock);
        self::assertStringContainsString('+ Formation Initiale en apprentissage', $parcoursABlock);

        // Parcours créé : liste à virgule sans pastille +
        $parcoursCreeBlock = substr($html, $posParcoursCree, $posFormation2 - $posParcoursCree);
        self::assertStringContainsString('Année 1 :', $parcoursCreeBlock);
        self::assertStringContainsString('Formation Continue, Formation Initiale', $parcoursCreeBlock);
        self::assertStringContainsString('Année 2 :', $parcoursCreeBlock);
        self::assertStringNotContainsString('tag-added', $parcoursCreeBlock);

        // Parcours avec simple changement d'intitulé : affiche aussi ses années à virgule
        $formation2Block = substr($html, $posFormation2);
        self::assertStringContainsString('Parcours : Nouveau Parcours Unique', $formation2Block);
        self::assertStringContainsString('Année 1 :', $formation2Block);
        self::assertStringContainsString('Formation Continue, Formation Initiale', $formation2Block);
    }

    private function setId(object $entity, int $id): void
    {
        $prop = new ReflectionProperty($entity, 'id');
        $prop->setValue($entity, $id);
    }

    /**
     * @param list<DpeParcours> $dpeParcours
     * @param list<DpeDemande> $demandes
     * @param list<Composante> $composantes
     */
    private function createService(
        array $dpeParcours,
        array $demandes,
        array $composantes,
    ): SyntheseModificationsOffrePdfService
    {
        $dpeRepo = $this->createStub(DpeParcoursRepository::class);
        $dpeRepo->method('findBy')->willReturn($dpeParcours);

        $demandeRepo = $this->createStub(DpeDemandeRepository::class);
        $demandeRepo->method('findBy')->willReturn($demandes);

        $compRepo = $this->createStub(ComposanteRepository::class);
        $compRepo->method('findBy')->willReturn($composantes);

        $projectDir = dirname(__DIR__, 4);
        $gotenberg = $this->createStub(GotenbergPdfInterface::class);
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($projectDir);

        $pdf = new MyGotenbergPdf(
            $gotenberg,
            $kernel,
            new ExportBranding(new ProjectDirProvider($projectDir)),
        );

        return new SyntheseModificationsOffrePdfService(
            $dpeRepo,
            $demandeRepo,
            $compRepo,
            $pdf,
            $this->createStub(EntityManagerInterface::class),
        );
    }

    public function testGeneratePdfResponseUsesNonOfficialOreofProfile(): void
    {
        $campagne = (new CampagneCollecte())->setLibelle('2027-2028')->setAnnee(2027);

        $dpeRepo = $this->createStub(DpeParcoursRepository::class);
        $dpeRepo->method('findBy')->willReturn([]);
        $demandeRepo = $this->createStub(DpeDemandeRepository::class);
        $demandeRepo->method('findBy')->willReturn([]);
        $compRepo = $this->createStub(ComposanteRepository::class);
        $compRepo->method('findBy')->willReturn([]);

        $result = $this->createStub(GotenbergFileResult::class);
        $result->method('stream')->willReturn(new StreamedResponse(static fn() => null, 200));

        $builder = new class ($result) implements BuilderInterface {
            /** @var array<string, mixed> */
            public array $headerContext = [];
            /** @var array<string, mixed> */
            public array $footerContext = [];

            public function __construct(private readonly GotenbergFileResult $result)
            {
            }

            /** @param array<string, mixed> $context */
            public function content(string $template, array $context = []): self
            {
                return $this;
            }

            /** @param array<string, mixed> $context */
            public function header(string $template, array $context = []): self
            {
                $this->headerContext = $context;
                return $this;
            }

            /** @param array<string, mixed> $context */
            public function footer(string $template, array $context = []): self
            {
                $this->footerContext = $context;
                return $this;
            }

            public function emulatedMediaType(EmulatedMediaType $mediaType): self
            {
                return $this;
            }

            public function printBackground(): self
            {
                return $this;
            }

            public function paperSize(float $width, float $height): self
            {
                return $this;
            }

            public function margins(float $top, float $bottom, float $left, float $right): self
            {
                return $this;
            }

            public function fileName(string $fileName): self
            {
                return $this;
            }

            public function generate(): GotenbergFileResult
            {
                return $this->result;
            }
        };

        $projectDir = dirname(__DIR__, 4);
        $gotenberg = $this->createStub(GotenbergPdfInterface::class);
        $gotenberg->method('html')->willReturn($builder);
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($projectDir);

        $service = new SyntheseModificationsOffrePdfService(
            $dpeRepo,
            $demandeRepo,
            $compRepo,
            new MyGotenbergPdf($gotenberg, $kernel, new ExportBranding(new ProjectDirProvider($projectDir))),
            $this->createStub(EntityManagerInterface::class),
        );

        $response = $service->generatePdfResponse($campagne);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($builder->headerContext['official']);
        self::assertNotEmpty($builder->headerContext['logoUrcaUri']);
        self::assertNotEmpty($builder->headerContext['logoOreofUri']);
        self::assertNotEmpty($builder->footerContext['oreofIconUri']);
        self::assertSame('ORéOF • Campagne 2027-2028', $builder->headerContext['kicker']);
    }
}
