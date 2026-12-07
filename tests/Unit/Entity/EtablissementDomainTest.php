<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Etablissement;
use PHPUnit\Framework\TestCase;

final class EtablissementDomainTest extends TestCase
{
    public function testDefaultDomaineIsDefaultConstant(): void
    {
        $etablissement = new Etablissement();

        self::assertSame(Etablissement::DEFAULT_DOMAINE, $etablissement->getDomaine());
    }

    public function testSetDomaineNormalizesAtPrefixAndCase(): void
    {
        $etablissement = new Etablissement();

        $etablissement->setDomaine('  UNIV-PARTENAIRE.FR  ');
        self::assertSame('@univ-partenaire.fr', $etablissement->getDomaine());
        self::assertSame('@univ-partenaire.fr', $etablissement->getOptions()['domaine']);

        $etablissement->setDomaine('@@autre.edu');
        self::assertSame('@autre.edu', $etablissement->getDomaine());

        $etablissement->setDomaine('   ');
        self::assertNull($etablissement->getDomaine());
    }
}
