<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\CoherenceTolerance;
use App\Entity\FicheMatiere;
use App\Entity\Parcours;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class CoherenceAccessTest extends WebTestCase
{
    public function testNonAdminUserIsDeniedAccessToCoherenceRoutes(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $parcours = $em->getRepository(Parcours::class)->findOneBy([]);
        $fiche = $em->getRepository(FicheMatiere::class)->findOneBy([]);
        self::assertNotNull($parcours);
        self::assertNotNull($fiche);

        $user = $this->getOrCreateStandardUser();
        $client->loginUser($user);

        $client->request('GET', '/coherence/parcours/' . $parcours->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/coherence/parcours/' . $parcours->getId() . '/analyser');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/coherence/parcours/' . $parcours->getId() . '/tolerer');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/coherence/fiche-matiere/' . $fiche->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/coherence/fiche-matiere/' . $fiche->getId() . '/analyser');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/coherence/fiche-matiere/' . $fiche->getId() . '/tolerer');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/administration/pilotage-coherence');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAdminUserCanAccessCoherenceRoutes(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $parcours = $em->getRepository(Parcours::class)->findOneBy([]);
        $fiche = $em->getRepository(FicheMatiere::class)->findOneBy([]);
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true]);

        self::assertNotNull($admin);
        self::assertNotNull($parcours);
        self::assertNotNull($fiche);

        $client->loginUser($admin);
        $client->request('GET', '/');
        if ($campagne !== null) {
            $client->getRequest()->getSession()->set('campagneCollecte', $campagne->getId());
        }

        $client->request('GET', '/coherence/parcours/' . $parcours->getId());
        self::assertResponseIsSuccessful();

        $frameId = 'coherence_parcours_diag_' . $parcours->getId();
        $client->request(
            'GET',
            '/coherence/parcours/' . $parcours->getId() . '?frame=' . $frameId,
            [],
            [],
            [
                'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html, application/xhtml+xml',
                'HTTP_TURBO_FRAME' => $frameId,
            ]
        );
        self::assertResponseIsSuccessful();
        $frameContent = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-frame id="' . $frameId . '"', $frameContent);
        self::assertStringNotContainsString('target="modal_body"', $frameContent);
        self::assertStringContainsString('name="frame" value="' . $frameId . '"', $frameContent);

        $client->request('GET', '/coherence/fiche-matiere/' . $fiche->getId());
        self::assertResponseIsSuccessful();

        $client->request('GET', '/administration/pilotage-coherence');
        self::assertResponseIsSuccessful();
    }

    public function testAdminCanCreateAndRevokeParcoursToleranceViaInlineFrame(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        $parcours = $em->getRepository(Parcours::class)->findOneBy([]);
        self::assertNotNull($admin);
        self::assertNotNull($parcours);

        $parcoursId = (int)$parcours->getId();
        $originalObjectifs = $parcours->getObjectifsParcours();
        $frameId = 'coherence_parcours_diag_' . $parcoursId;
        $toleranceId = null;

        try {
            // Provoquer une anomalie déterministe pour afficher les formulaires de tolérance niveau 1 & 2
            $parcours->setObjectifsParcours('<p>Lorem ipsum dolor sit amet</p>');
            $em->flush();

            $client->loginUser($admin);

            $crawler = $client->request(
                'GET',
                '/coherence/parcours/' . $parcoursId . '?frame=' . $frameId,
                [],
                [],
                [
                    'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
                    'HTTP_TURBO_FRAME' => $frameId,
                ]
            );
            self::assertResponseIsSuccessful();

            $tolerateAction = '/coherence/parcours/' . $parcoursId . '/tolerer';
            $tolerateToken = (string)$crawler->filter('form[action="' . $tolerateAction . '"] input[name="_token"]')->first()->attr('value');
            self::assertNotSame('', $tolerateToken);

            $client->request(
                'POST',
                $tolerateAction,
                [
                    '_token' => $tolerateToken,
                    'scope' => CoherenceTolerance::SCOPE_ENTITY,
                    'reason_preset' => CoherenceTolerance::DEFAULT_REASONS[0],
                    'reason_custom' => 'Parcours passerelle validé',
                    'frame' => $frameId,
                ],
                [],
                [
                    'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
                    'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                ]
            );
            self::assertResponseIsSuccessful();
            $streamContent = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('<turbo-stream action="update" target="' . $frameId . '">', $streamContent);
            self::assertStringContainsString('Dossier accepté en l\'état', $streamContent);
            self::assertStringContainsString('Parcours passerelle validé', $streamContent);

            $em->clear();
            $stored = $em->getRepository(CoherenceTolerance::class)->findOneBy([
                'entityType' => 'parcours',
                'entityId' => $parcoursId,
                'scope' => CoherenceTolerance::SCOPE_ENTITY,
            ]);
            self::assertNotNull($stored);
            $toleranceId = $stored->getId();
            self::assertSame(
                CoherenceTolerance::DEFAULT_REASONS[0] . ' — Parcours passerelle validé',
                $stored->getReason()
            );

            $revokeAction = '/coherence/parcours/' . $parcoursId . '/tolerance/' . $toleranceId . '/revoquer';
            $matches = [];
            self::assertSame(
                1,
                preg_match(
                    '#action="' . preg_quote($revokeAction, '#') . '"[^>]*>.*?name="_token" value="([^"]+)"#s',
                    $streamContent,
                    $matches
                )
            );
            $revokeToken = $matches[1];

            // Révocation de la tolérance
            $client->request(
                'POST',
                $revokeAction,
                [
                    '_token' => $revokeToken,
                    'frame' => $frameId,
                ],
                [],
                [
                    'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
                    'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                ]
            );
            self::assertResponseIsSuccessful();
            $revokeContent = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('<turbo-stream action="update" target="' . $frameId . '">', $revokeContent);
            self::assertStringNotContainsString('Dossier accepté en l\'état', $revokeContent);

            $em->clear();
            self::assertNull($em->find(CoherenceTolerance::class, $toleranceId));
            $toleranceId = null;
        } finally {
            $em->clear();
            $managedParcours = $em->find(Parcours::class, $parcoursId);
            if ($managedParcours !== null) {
                $managedParcours->setObjectifsParcours($originalObjectifs);
            }
            if ($toleranceId !== null) {
                $leftover = $em->find(CoherenceTolerance::class, $toleranceId);
                if ($leftover !== null) {
                    $em->remove($leftover);
                }
            }
            $em->flush();
        }
    }

    private function getOrCreateStandardUser(): User
    {
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $user = $em->getRepository(User::class)->findOneBy(['username' => 'user-coherence-test']);

        if ($user === null) {
            $user = (new User())
                ->setUsername('user-coherence-test')
                ->setEmail('user-coherence@oreof.invalid')
                ->setRoles(['ROLE_USER']);
            $user->setNom('User');
            $user->setPrenom('Test');
            $em->persist($user);
            $em->flush();
        }

        return $user;
    }
}
