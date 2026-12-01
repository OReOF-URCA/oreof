<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\FicheMatiere;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class FicheMatiereControllerTest extends WebTestCase
{
    public function testTabsReturnTurboFrameContentForNumericId(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $fiche = $em->getRepository(FicheMatiere::class)->findOneBy([]);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($fiche);
        self::assertNotNull($campagne);

        $client->loginUser($admin);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());

        foreach (['identite', 'mutualisation', 'presentation', 'competences', 'volumes_horaires', 'mccc'] as $tab) {
            $client->request(
                'GET',
                sprintf('/fiche-matiere/v2/%d/modifier/tabs/%s', $fiche->getId(), $tab),
                [],
                [],
                ['HTTP_TURBO_FRAME' => 'tab-content']
            );

            self::assertResponseIsSuccessful(sprintf('Tab "%s" should succeed.', $tab));
            self::assertStringContainsString(
                '<turbo-frame id="tab-content">',
                (string)$client->getResponse()->getContent(),
                sprintf('Tab "%s" must render <turbo-frame id="tab-content">.', $tab)
            );
        }
    }

    public function testTabsSlugFallbackRedirectsToNumericIdRoute(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $fiche = $em->getRepository(FicheMatiere::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($fiche);
        self::assertNotEmpty($fiche->getSlug());

        $client->loginUser($admin);
        $client->request(
            'GET',
            sprintf('/fiche-matiere/v2/%s/modifier/tabs/identite', $fiche->getSlug())
        );

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);
        self::assertSame(
            sprintf('/fiche-matiere/v2/%d/modifier/tabs/identite', $fiche->getId()),
            $client->getResponse()->headers->get('Location')
        );
    }

    public function testModifierAndTabsFullPageWithAndWithoutParcoursReferer(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $fiche = $em->getRepository(FicheMatiere::class)->findOneBy([]);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        self::assertNotNull($admin);
        self::assertNotNull($fiche);
        self::assertNotNull($campagne);

        $client->loginUser($admin);
        $client->request('GET', '/');
        $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());

        // Sans Referer
        $client->request('GET', sprintf('/fiche-matiere/v2/%d/modifier', $fiche->getId()));
        self::assertResponseIsSuccessful();

        // Avec Referer contenant parcours (full page tabs -> anciennement TypeError Button::$href = null)
        $client->request(
            'GET',
            sprintf('/fiche-matiere/v2/%d/modifier/tabs/identite', $fiche->getId()),
            [],
            [],
            ['HTTP_REFERER' => 'https://oreof.univ-reims.fr/parcours/v2/10/tabs/maquette']
        );
        self::assertResponseIsSuccessful();
        $html = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Retour au parcours', $html);
        self::assertStringContainsString('/parcours/v2/10/tabs/maquette', $html);
        self::assertStringNotContainsString('?step=4', $html);
    }
}
