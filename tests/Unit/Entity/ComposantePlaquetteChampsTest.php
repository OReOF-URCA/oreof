<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Composante;
use PHPUnit\Framework\TestCase;

final class ComposantePlaquetteChampsTest extends TestCase
{
    public function testTousLesChampsSontVisiblesParDefaut(): void
    {
        self::assertSame([], (new Composante())->getPlaquetteChampsMasques());
    }

    public function testToggleMasquePuisReaffiche(): void
    {
        $composante = (new Composante())->togglePlaquetteChamp('etApres', 'debouches');
        self::assertSame(['etApres' => ['debouches']], $composante->getPlaquetteChampsMasques());
        self::assertSame([], $composante->togglePlaquetteChamp('etApres', 'debouches')->getPlaquetteChampsMasques());
    }

    public function testChampInconnuRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Composante())->togglePlaquetteChamp('etApres', 'inconnu');
    }

    public function testAncienFormatPlatConserve(): void
    {
        $composante = (new Composante())->setPlaquetteRubriques(['competences' => null]);
        $composante->togglePlaquetteChamp('etApres', 'debouches');
        self::assertNull($composante->getPlaquetteRubriquesParcours()['competences']);
    }

    public function testResetNeToucheQueSaSection(): void
    {
        $composante = (new Composante())
            ->togglePlaquetteChamp('identiteFormation', 'rncp')
            ->togglePlaquetteChamp('etApres', 'debouches')
            ->resetPlaquetteChamps('parcours');
        self::assertSame(['identiteFormation' => ['rncp']], $composante->getPlaquetteChampsMasques());
    }
}
