<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Classes\GetHistorique;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Enums\CampagnePublicationTagEnum;
use App\Repository\CampagneCollecteRepository;
use App\Repository\FormationRepository;
use App\Service\ApiJsonExport;
use App\Service\LheoXML;
use App\Service\LheoXMLv2;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ApiJsonExportTest extends TestCase
{
    public function testV1IncludesOnlyClassiquePublishedOfferAndV2IncludesNonClassique(): void
    {
        $campagneCourante = (new CampagneCollecte())
            ->setAnnee(2026)
            ->setEnablePublication(true)
            ->setPublicationTag(CampagnePublicationTagEnum::ANNEE_COURANTE->value);
        $this->setEntityId($campagneCourante, 100);

        $formationClassiquePub = $this->createFormationWithParcours(
            formationId: 1,
            parcoursId: 11,
            libelle: 'Licence Info',
            classique: true,
            campagne: $campagneCourante,
            etatPublication: ['publie_offre' => 1],
        );
        $formationClassiqueNonPub = $this->createFormationWithParcours(
            formationId: 2,
            parcoursId: 12,
            libelle: 'Licence Maths',
            classique: true,
            campagne: $campagneCourante,
            etatPublication: ['non_publie' => 1],
        );
        $formationNonClassiquePub = $this->createFormationWithParcours(
            formationId: 3,
            parcoursId: 13,
            libelle: 'DU Data',
            classique: false,
            campagne: $campagneCourante,
            etatPublication: ['publie_offre' => 1],
        );

        $campagneRepo = $this->createStub(CampagneCollecteRepository::class);
        $campagneRepo->method('findOneBy')->willReturnCallback(
            static fn(array $criteria): ?CampagneCollecte => ($criteria['publicationTag'] ?? null) === CampagnePublicationTagEnum::ANNEE_COURANTE->value
                ? $campagneCourante
                : null
        );

        $formationRepo = $this->createStub(FormationRepository::class);
        $formationRepo->method('findAll')->willReturn([
            $formationClassiquePub,
            $formationClassiqueNonPub,
            $formationNonClassiquePub,
        ]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn(string $class): mixed => match ($class) {
                CampagneCollecte::class => $campagneRepo,
                Formation::class => $formationRepo,
                default => null,
            }
        );

        $getHistorique = $this->createStub(GetHistorique::class);
        $getHistorique->method('getHistoriqueParcoursLastStep')->willReturn(null);

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/api/test');

        $lheoV1 = $this->createStub(LheoXML::class);
        $lheoV1->method('isValidLHEO')->willReturn(true);

        $lheoV2 = $this->createStub(LheoXMLv2::class);
        $lheoV2->method('isValidLHEO')->willReturn(true);

        $exporter = new ApiJsonExport(
            $em,
            $getHistorique,
            $router,
        );

        // V1: classical + isOffrePubliee()
        $v1 = $exporter->generateApiVersioning('oreof.test', null, $lheoV1, null, false);
        self::assertCount(1, $v1);
        self::assertSame(1, $v1[0]['id']);

        // V2: classical + non-classical with isOffrePubliee()
        $v2 = $exporter->generateApiVersioning('oreof.test', null, null, $lheoV2, true);
        self::assertCount(2, $v2);
        self::assertSame([1, 3], array_column($v2, 'id'));
    }

    private function createFormationWithParcours(
        int              $formationId,
        int              $parcoursId,
        string           $libelle,
        bool             $classique,
        CampagneCollecte $campagne,
        array            $etatPublication,
    ): Formation
    {
        $formation = (new Formation())
            ->setMention((new Mention())->setLibelle($libelle))
            ->setClassique($classique);
        $this->setEntityId($formation, $formationId);

        $parcours = (new Parcours($formation))->setLibelle('Parcours ' . $libelle);
        $this->setEntityId($parcours, $parcoursId);
        $formation->addParcour($parcours);

        $dpe = (new DpeParcours())
            ->setFormation($formation)
            ->setParcours($parcours)
            ->setCampagneCollecte($campagne)
            ->setEtatPublication($etatPublication);
        $parcours->addDpeParcour($dpe);

        return $formation;
    }

    private function setEntityId(object $entity, int $id): void
    {
        $ref = new \ReflectionProperty($entity::class, 'id');
        $ref->setValue($entity, $id);
    }
}
