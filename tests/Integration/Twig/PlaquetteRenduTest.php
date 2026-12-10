<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Entity\Composante;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class PlaquetteRenduTest extends KernelTestCase
{
    public function testTexteRicheVideNonRenseigne(): void
    {
        $extension = static::getContainer()->get(AppExtension::class);

        foreach ([null, '', '<div><br></div>', '<p>&nbsp;</p>', "\u{00A0}"] as $vide) {
            self::assertFalse($extension->texteRenseigne($vide), var_export($vide, true));
        }
        self::assertTrue($extension->texteRenseigne('<p>a</p>'));
        self::assertTrue($extension->texteRenseigne('<img src="x">'));
    }

    public function testLesColonnesPeuventSeRemplir(): void
    {
        [$composante, $formation] = $this->donnees();

        $html = $this->rendre($composante, $formation);

        // Chaque partiel est enveloppé dans des div : les rendre insécables bloque tout dans la première colonne.
        self::assertStringNotContainsString('.two-columns div', $html);
    }

    public function testChampMasqueAbsent(): void
    {
        [$composante, $formation, $parcours] = $this->donnees();
        $parcours->setDebouches('Métier X');
        $parcours->setPoursuitesEtudes('Master Y');
        $composante->togglePlaquetteChamp('etApres', 'debouches');

        $html = $this->rendre($composante, $formation);

        self::assertStringContainsString('Master Y', $html);
        self::assertStringNotContainsString('Métier X', $html);
    }

    public function testChampVideSansLibelleNiTitre(): void
    {
        [$composante, $formation, $parcours] = $this->donnees();
        $parcours->setDebouches('<div><br></div>');

        $html = $this->rendre($composante, $formation);

        self::assertStringNotContainsString('Débouchés', $html);
        self::assertStringNotContainsString('Et après', $html);
    }

    public function testAucuneValeurDeRemplacement(): void
    {
        [$composante, $formation] = $this->donnees();

        $html = $this->rendre($composante, $formation);

        foreach (['Erreur', 'erreur', 'Non concerné', 'Non inscrit', 'Non précisé', 'Pas d\'adresse', 'Aucune maquette'] as $mention) {
            self::assertStringNotContainsString($mention, $html);
        }
    }

    public function testRubriquesFormationUneSeuleFois(): void
    {
        [$composante, $formation] = $this->donnees();
        $formation->addParcour((new Parcours($formation))->setLibelle('Second parcours'));
        $formation->setObjectifsFormation('Objectif unique');

        $html = $this->rendre($composante, $formation);

        self::assertSame(1, substr_count($html, 'Objectif unique'));
    }

    public function testSansComposante(): void
    {
        [, $formation, $parcours] = $this->donnees();
        $parcours->setDebouches('Métier X');

        self::assertStringContainsString('Métier X', $this->rendre(null, $formation));
    }

    public function testFormationSansParcours(): void
    {
        [$composante, $formation, $parcours] = $this->donnees();
        $formation->removeParcour($parcours);

        self::assertStringContainsString('</html>', $this->rendre($composante, $formation));
    }

    public function testCouleurDeLaComposante(): void
    {
        [$composante, $formation] = $this->donnees();
        $composante->setPlaquetteCouleur('#1a4d8f');

        $html = $this->rendre($composante, $formation);

        self::assertStringContainsString('--plaquette-couleur: #1a4d8f', $html);
        self::assertStringNotContainsString('#660800', $html);
    }

    public function testCouleurParDefaut(): void
    {
        [, $formation] = $this->donnees();

        self::assertStringContainsString('--plaquette-couleur: #660800', $this->rendre(null, $formation));
    }

    public function testContactsDansLePiedDePage(): void
    {
        $twig = static::getContainer()->get(Environment::class);
        $rendre = static fn (array $contacts): string => $twig->render('pdf/footer.html.twig', [
            'withTemplate' => true,
            'image' => 'abc',
            'contacts' => $contacts,
        ]);

        $html = $rendre(['Rue <A>, 51100 Reims', 'contact@example.org']);
        self::assertStringContainsString('Rue &lt;A&gt;, 51100 Reims', $html);
        self::assertStringContainsString('contact@example.org', $html);

        self::assertStringNotContainsString('<div class="plaquette-contacts">', $rendre([]));
    }

    /**
     * @return array{Composante, Formation, Parcours}
     */
    private function donnees(): array
    {
        $composante = (new Composante())->setLibelle('UFR Test');
        $typeDiplome = (new TypeDiplome())->setLibelle('Licence')->setLibelleCourt('L');
        $formation = (new Formation())->setTypeDiplome($typeDiplome)->setHasParcours(true);
        $formation->setComposantePorteuse($composante);
        $parcours = (new Parcours($formation))->setLibelle('Premier parcours');
        $formation->addParcour($parcours);

        return [$composante, $formation, $parcours];
    }

    private function rendre(?Composante $composante, Formation $formation): string
    {
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        return $twig->render('pdf/formation_plaquette.html.twig', [
            'composante' => $composante,
            'formation' => $formation,
            'typeDiplome' => $formation->getTypeDiplome(),
            'titre' => 'Plaquette',
            'tParcours' => [],
            'rubriques' => ($composante ?? new Composante())->getPlaquetteRubriques(),
        ]);
    }
}
