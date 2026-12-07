<?php

declare(strict_types=1);

namespace App\Tests\Integration\DataTable;

use App\DataTable\PilotageParcoursDescriptifDataTable;
use App\DataTable\PilotageParcoursLiensCourtsDataTable;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Enums\TypeModificationDpeEnum;
use App\Enums\TypeParcoursEnum;
use App\Tests\Support\DatabaseTrait;
use App\Tests\Support\TestCase;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Twig\Environment;

final class PilotageParcoursDataTablesTest extends TestCase
{
    use DatabaseTrait;

    public function testDescriptifAndLiensCourtsDataTablesExcludeClosedParcours(): void
    {
        $campagneOld = (new CampagneCollecte())
            ->setLibelle('Campagne N-1 test')
            ->setAnnee(2025)
            ->setDefaut(false)
            ->setCodeApogee('A');

        $campagne = (new CampagneCollecte())
            ->setLibelle('Campagne N test')
            ->setAnnee(2026)
            ->setDefaut(false)
            ->setCodeApogee('B');

        $typeDiplome = (new \App\Entity\TypeDiplome())
            ->setLibelle('Diplôme de test')
            ->setLibelleCourt('DU')
            ->setNbUeMin(1)
            ->setNbUeMax(10)
            ->setNbEctsMaxUe(30)
            ->setNbEcParUe(10)
            ->setModeleMcc('App\\TypeDiplome\\Du\\DuHandler')
            ->setCodeApogee('T');

        $mentionOuverte = (new Mention())->setLibelle('Formation ouverte test');
        $mentionFermee = (new Mention())->setLibelle('Formation fermee test');

        $formationOuverte = (new Formation($campagne))
            ->setSigle('FORM-OUV-' . uniqid('', true))
            ->setTypeDiplome($typeDiplome)
            ->setMention($mentionOuverte);

        $formationFermee = (new Formation($campagne))
            ->setSigle('FORM-FER-' . uniqid('', true))
            ->setTypeDiplome($typeDiplome)
            ->setMention($mentionFermee)
            ->setEtatReconduction(TypeModificationDpeEnum::FERMETURE_DEFINITIVE);

        $this->persistAll([$typeDiplome, $campagneOld, $campagne, $mentionOuverte, $mentionFermee, $formationOuverte, $formationFermee]);

        $createParcours = function (
            Formation                $formation,
            string                   $libelle,
            TypeParcoursEnum         $typeParcours,
            TypeModificationDpeEnum  $etatReconduction,
            ?TypeModificationDpeEnum $oldEtat = null,
        ) use ($campagne, $campagneOld, $formationOuverte): Parcours {
            $parcours = (new Parcours($formation))
                ->setLibelle($libelle)
                ->setTypeParcours($typeParcours);
            $this->entityManager->persist($parcours);

            $dpe = (new DpeParcours())
                ->setParcours($parcours)
                ->setFormation($formation)
                ->setCampagneCollecte($campagne)
                ->setEtatReconduction($etatReconduction);
            $this->entityManager->persist($dpe);

            if ($oldEtat !== null) {
                $oldDpe = (new DpeParcours())
                    ->setParcours($parcours)
                    ->setFormation($formationOuverte)
                    ->setCampagneCollecte($campagneOld)
                    ->setEtatReconduction($oldEtat);
                $this->entityManager->persist($oldDpe);
            }

            return $parcours;
        };

        $pOuvert = $createParcours($formationOuverte, 'Parcours Ouvert', TypeParcoursEnum::TYPE_PARCOURS_ALTERNANCE, TypeModificationDpeEnum::OUVERT);
        $pModifTexte = $createParcours($formationOuverte, 'Parcours Modif Texte', TypeParcoursEnum::TYPE_PARCOURS_LAS1, TypeModificationDpeEnum::MODIFICATION_TEXTE);
        $pModifMccc = $createParcours($formationOuverte, 'Parcours Modif MCCC', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE);
        $pCreation = $createParcours($formationOuverte, 'Parcours Creation', TypeParcoursEnum::TYPE_PARCOURS_CPI, TypeModificationDpeEnum::CREATION);

        // Fermé en N, même si ouvert en N-1 et formation.dpe = N
        $pNonOuvert = $createParcours($formationOuverte, 'Parcours Non Ouvert', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::NON_OUVERTURE, TypeModificationDpeEnum::OUVERT);
        $pNonOuvertSes = $createParcours($formationOuverte, 'Parcours Non Ouvert SES', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::NON_OUVERTURE_SES);
        $pNonOuvertCfvu = $createParcours($formationOuverte, 'Parcours Non Ouvert CFVU', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::NON_OUVERTURE_CFVU);
        $pFermetureDef = $createParcours($formationOuverte, 'Parcours Fermeture Def', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::FERMETURE_DEFINITIVE);
        $pFormationFermee = $createParcours($formationFermee, 'Parcours Formation Fermee', TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE, TypeModificationDpeEnum::OUVERT);

        $this->entityManager->flush();

        $expectedIncluded = [
            $pOuvert->getId(),
            $pModifTexte->getId(),
            $pModifMccc->getId(),
            $pCreation->getId(),
        ];
        $expectedExcluded = [
            $pNonOuvert->getId(),
            $pNonOuvertSes->getId(),
            $pNonOuvertCfvu->getId(),
            $pFermetureDef->getId(),
            $pFormationFermee->getId(),
        ];

        $request = new DataTableRequest(
            draw: 1,
            columns: new Columns([]),
            filters: ['campagne' => (string)$campagne->getId()],
        );

        foreach ([PilotageParcoursDescriptifDataTable::class, PilotageParcoursLiensCourtsDataTable::class] as $tableClass) {
            $table = $this->getService($tableClass);
            $qb = $this->entityManager->createQueryBuilder()
                ->select('e')
                ->from(Parcours::class, 'e');

            $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
            /** @var \Doctrine\ORM\QueryBuilder $qb */
            $qb = $method->invoke($table, $qb, $request);

            /** @var list<Parcours> $results */
            $results = $qb->getQuery()->getResult();
            $ids = array_map(static fn(Parcours $p): ?int => $p->getId(), $results);

            foreach ($expectedIncluded as $id) {
                self::assertContains($id, $ids, sprintf('%s should include open/modified parcours #%d', $tableClass, $id));
            }
            foreach ($expectedExcluded as $id) {
                self::assertNotContains($id, $ids, sprintf('%s should exclude closed parcours #%d', $tableClass, $id));
            }
        }
    }

    public function testColumnTemplatesRenderTypeParcoursBadgeAfterLibelle(): void
    {
        $campagne = (new CampagneCollecte())
            ->setLibelle('Campagne Badge test')
            ->setAnnee(2026)
            ->setDefaut(false)
            ->setCodeApogee('C');

        $typeDiplome = (new \App\Entity\TypeDiplome())
            ->setLibelle('Diplôme de test')
            ->setLibelleCourt('DU')
            ->setNbUeMin(1)
            ->setNbUeMax(10)
            ->setNbEctsMaxUe(30)
            ->setNbEcParUe(10)
            ->setModeleMcc('App\\TypeDiplome\\Du\\DuHandler')
            ->setCodeApogee('T');

        $mention = (new Mention())->setLibelle('Formation badge test');

        $formation = (new Formation($campagne))
            ->setSigle('FORM-BADGE-' . uniqid('', true))
            ->setTypeDiplome($typeDiplome)
            ->setMention($mention);

        $pAlternance = (new Parcours($formation))
            ->setLibelle('Parcours Badge Alternance')
            ->setTypeParcours(TypeParcoursEnum::TYPE_PARCOURS_ALTERNANCE);

        $pClassique = (new Parcours($formation))
            ->setLibelle('Parcours Standard')
            ->setTypeParcours(TypeParcoursEnum::TYPE_PARCOURS_CLASSIQUE);

        $this->persistAll([$typeDiplome, $campagne, $mention, $formation, $pAlternance, $pClassique]);

        /** @var Environment $twig */
        $twig = $this->getService(Environment::class);

        $templates = [
            'admin/pilotage/descriptifs/column/_parcours.html.twig',
            'admin/pilotage/liens_courts/column/_parcours.html.twig',
        ];

        foreach ($templates as $template) {
            $htmlAlt = $twig->render($template, ['row' => $pAlternance]);
            self::assertStringContainsString('Parcours Badge Alternance', $htmlAlt);
            self::assertStringContainsString('En alternance', $htmlAlt);
            self::assertStringNotContainsString('Parcours Badge Alternance - En alternance', $htmlAlt);

            $posLibelle = strpos($htmlAlt, 'Parcours Badge Alternance');
            $posBadge = strpos($htmlAlt, 'En alternance');
            self::assertIsInt($posLibelle);
            self::assertIsInt($posBadge);
            self::assertGreaterThan($posLibelle, $posBadge);

            $htmlClassique = $twig->render($template, ['row' => $pClassique]);
            self::assertStringContainsString('Parcours Standard', $htmlClassique);
            self::assertStringNotContainsString('Classique', $htmlClassique);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownDatabase();
        parent::tearDown();
    }
}
