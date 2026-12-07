<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Etablissement;
use PHPUnit\Framework\TestCase;

final class EtablissementBrandingOptionsTest extends TestCase
{
    public function testDefaultBrandingOptionsAreNull(): void
    {
        $etablissement = new Etablissement();

        self::assertNull($etablissement->getSigle());
        self::assertNull($etablissement->getLogo());
        self::assertNull($etablissement->getCouleurPrimaire());
        self::assertNull($etablissement->getCouleurAccent());
        self::assertSame('@univ-reims.fr', $etablissement->getOptions()['domaine']);
        self::assertNull($etablissement->getOptions()['sigle']);
        self::assertNull($etablissement->getOptions()['logo']);
        self::assertNull($etablissement->getOptions()['couleurPrimaire']);
        self::assertNull($etablissement->getOptions()['couleurAccent']);
    }

    public function testSettersAndGettersTrimAndNormalizeEmptyStringsToNull(): void
    {
        $etablissement = new Etablissement();

        $etablissement->setSigle('  UTEST  ');
        $etablissement->setLogo('  logo_test.png  ');
        $etablissement->setCouleurPrimaire('  #0f172a  ');
        $etablissement->setCouleurAccent('  #d97706  ');

        self::assertSame('UTEST', $etablissement->getSigle());
        self::assertSame('logo_test.png', $etablissement->getLogo());
        self::assertSame('#0F172A', $etablissement->getCouleurPrimaire());
        self::assertSame('#D97706', $etablissement->getCouleurAccent());
        self::assertSame('UTEST', $etablissement->getOptions()['sigle']);
        self::assertSame('logo_test.png', $etablissement->getOptions()['logo']);
        self::assertSame('#0F172A', $etablissement->getOptions()['couleurPrimaire']);
        self::assertSame('#D97706', $etablissement->getOptions()['couleurAccent']);

        $etablissement->setSigle('   ');
        $etablissement->setLogo('');
        $etablissement->setCouleurPrimaire('   ');
        $etablissement->setCouleurAccent('');

        self::assertNull($etablissement->getSigle());
        self::assertNull($etablissement->getLogo());
        self::assertNull($etablissement->getCouleurPrimaire());
        self::assertNull($etablissement->getCouleurAccent());
    }
}
