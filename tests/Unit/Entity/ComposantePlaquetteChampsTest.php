<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Adresse;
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

    public function testCouleurParDefautPuisPersonnaliseePuisRetablie(): void
    {
        $composante = new Composante();
        self::assertSame('#660800', $composante->getPlaquetteCouleur());

        $composante->togglePlaquetteChamp('etApres', 'debouches');
        $composante->setPlaquetteCouleur('#1A4D8F');
        self::assertSame('#1a4d8f', $composante->getPlaquetteCouleur());
        self::assertSame(['debouches'], $composante->getPlaquetteChampsMasques()['etApres']);

        $composante->setPlaquetteCouleur(null);
        self::assertSame('#660800', $composante->getPlaquetteCouleur());
    }

    public function testCouleurInvalideOuTropClaireRefusee(): void
    {
        // #777777 : 4,48 de contraste avec le blanc, juste sous le seuil de 4,5
        foreach (['', 'red', '#fff', '#12345g', "#660800\n", '#660800;}body{display:none', '#ffff00', '#777777'] as $couleur) {
            $composante = new Composante();
            try {
                $composante->setPlaquetteCouleur($couleur);
                self::fail('Couleur acceptée : ' . $couleur);
            } catch (\InvalidArgumentException) {
                self::assertSame('#660800', $composante->getPlaquetteCouleur());
            }
        }

        self::assertSame('#767676', (new Composante())->setPlaquetteCouleur('#767676')->getPlaquetteCouleur());
    }

    public function testContactsDuPiedDePageAffichesParDefautPuisMasquables(): void
    {
        $composante = (new Composante())
            ->setAdresse((new Adresse())->setAdresse1('Moulin de la Housse')->setCodePostal('51100')->setVille('Reims'))
            ->setMailContact('contact@example.org');
        self::assertSame(['adresse' => true, 'mail' => true], $composante->getPlaquettePied());
        self::assertSame(['Moulin de la Housse, 51100 Reims', 'contact@example.org'], $composante->getPlaquetteContacts());

        $composante->setPlaquettePied(true, false);
        self::assertSame(['Moulin de la Housse, 51100 Reims'], $composante->getPlaquetteContacts());

        $composante->setPlaquettePied(false, false);
        self::assertSame([], $composante->getPlaquetteContacts());
    }

    public function testContactsNonRenseignesIgnores(): void
    {
        $composante = new Composante();
        self::assertSame([], $composante->getPlaquetteContacts());

        $composante->setAdresse(new Adresse());
        self::assertSame([], $composante->getPlaquetteContacts());
    }
}
