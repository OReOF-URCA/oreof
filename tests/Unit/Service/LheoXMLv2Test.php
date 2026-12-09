<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Etablissement;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Repository\ElementConstitutifRepository;
use App\Service\LheoXMLv2;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class LheoXMLv2Test extends TestCase
{
    public function testGenerateAndReportHandleMissingEtablissementAndNullFieldsWithoutThrowing(): void
    {
        $etablissementRepo = $this->createStub(EntityRepository::class);
        $etablissementRepo->method('find')->willReturn(null);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')
            ->willReturn($etablissementRepo);

        $container = $this->createStub(ContainerInterface::class);
        $tdResolver = new TypeDiplomeResolver($container);

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('https://oreof.example.test/mccc.pdf');

        $ecRepo = $this->createStub(ElementConstitutifRepository::class);

        $lheo = new LheoXMLv2($em, $tdResolver, $router, $ecRepo);

        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelle('Licence');
        $typeDiplome->setLibelleCourt('LIC');

        $formation = new Formation();
        $formation->setTypeDiplome($typeDiplome);
        // Intentionally leave niveauSortie, niveauEntree, and DpeParcours null

        $parcours = new Parcours();
        $parcours->setFormation($formation);
        $parcours->setLibelle('Parcours test');
        // Intentionally leave typeParcours, poursuitesEtudes, debouches, prerequis null

        $xml = $lheo->generateLheoXMLFromParcours($parcours);
        self::assertStringContainsString('<code-niveau-sortie>0</code-niveau-sortie>', $xml);

        $report = $lheo->getValidationReport($parcours);
        self::assertFalse($report['valid']);
        self::assertNotEmpty($report['schema_errors']);
        self::assertNotEmpty($report['text_warnings']);
    }
}
