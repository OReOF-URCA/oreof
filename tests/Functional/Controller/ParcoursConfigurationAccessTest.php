<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Classes\GetDpeParcours;
use App\Entity\DpeParcours;
use App\Entity\Parcours;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ParcoursConfigurationAccessTest extends WebTestCase
{
    public function testAdminCanOpenAndSubmitConfigurationModalEvenWhenParcoursLocked(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $admin = $this->getOrCreateUser($em, 'admin-parcours-config-test', ['ROLE_ADMIN']);
        $nonAdmin = $this->getOrCreateUser($em, 'user-parcours-config-test', ['ROLE_USER']);

        $dpeParcours = $this->findLockedDpeParcours($em);
        if ($dpeParcours === null || $dpeParcours->getParcours() === null) {
            self::markTestSkipped('Aucun DpeParcours verrouillé disponible en base de test.');
        }

        $parcours = $dpeParcours->getParcours();
        $parcoursId = $parcours->getId();
        $originalLienCourt = $parcours->getLienCourt();

        $client->loginUser($admin);

        // 1. Page voir : le bouton Configuration doit être dans Gestion SES (modal) et non dans la barre du haut
        $crawler = $client->request('GET', '/parcours/v2/' . $parcoursId);
        self::assertResponseIsSuccessful();
        $modalHref = '/parcours/v2/ses/configuration/' . $parcoursId;
        self::assertGreaterThan(
            0,
            $crawler->filter(sprintf('#actions-panel-admin-parcours a[href="%s"][data-action="click->modalturbo#open"]', $modalHref))->count(),
            'Le bouton Configuration en modal doit être présent dans Gestion SES pour ROLE_ADMIN.'
        );
        self::assertSame(
            0,
            $crawler->filter('#parcours_voir_actions a[href*="configuration"]')->count(),
            'Le bouton Configuration ne doit pas apparaître dans la barre d\'actions du haut sur la page voir.'
        );

        // 2. La page modifier/tabs/configuration reste bloquée (redirige vers voir) quand le parcours est verrouillé
        $client->request('GET', '/parcours/v2/' . $parcoursId . '/modifier/tabs/configuration');
        self::assertResponseRedirects('/parcours/v2/' . $parcoursId);

        // 3. La modal SES configuration s'ouvre et permet de soumettre le formulaire pour ROLE_ADMIN même si verrouillé
        $client->request('GET', $modalHref, [], [], [
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html',
        ]);
        self::assertResponseIsSuccessful();
        $content = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('id="modal_form"', $content);
        self::assertStringContainsString('parcours_step7[lienCourt]', $content);

        // Extraire le token CSRF si présent (csrf_protection peut être désactivé en env test)
        $tokenValue = null;
        if (preg_match('/<input[^>]*name="parcours_step7\[_token\]"[^>]*>/i', $content, $inputMatch)
            && preg_match('/value="([^"]*)"/i', $inputMatch[0], $valMatch)
        ) {
            $tokenValue = $valMatch[1];
        }

        $testLienCourt = 'https://exemple.univ-test.fr/config-modal-admin';
        $payload = [
            'descriptifHautPageAutomatique' => $parcours->getDescriptifHautPageAutomatique() ?? '',
            'descriptifHautPage' => $parcours->getDescriptifHautPage() ?? '',
            'descriptifBasPage' => $parcours->getDescriptifBasPage() ?? '',
            'codeRNCP' => $parcours->getCodeRNCP() ?? '',
            'lienCourt' => $testLienCourt,
        ];
        if ($tokenValue !== null) {
            $payload['_token'] = $tokenValue;
        }

        $client->request('POST', $modalHref, [
            'parcours_step7' => $payload,
        ], [], [
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html',
        ]);
        self::assertResponseIsSuccessful();

        $em->clear();
        $reloadedParcours = $em->getRepository(Parcours::class)->find($parcoursId);
        self::assertNotNull($reloadedParcours);
        self::assertSame($testLienCourt, $reloadedParcours->getLienCourt());

        // Restaurer la valeur d'origine
        $reloadedParcours->setLienCourt($originalLienCourt);
        $em->flush();

        // 4. Un utilisateur non-admin reçoit 403 sur la modal SES configuration
        $client->loginUser($nonAdmin);
        $client->request('GET', $modalHref);
        self::assertResponseStatusCodeSame(403);
    }

    private function getOrCreateUser(EntityManagerInterface $em, string $username, array $roles): User
    {
        $user = $em->getRepository(User::class)->findOneBy(['username' => $username]);
        if ($user === null) {
            $user = new User();
            $user->setUsername($username);
            $user->setEmail($username . '@univ-test.fr');
            $user->setNom('Test');
            $user->setPrenom('User');
            $user->setRoles($roles);
            $em->persist($user);
            $em->flush();
        }

        return $user;
    }

    private function findLockedDpeParcours(EntityManagerInterface $em): ?DpeParcours
    {
        $dpes = $em->getRepository(DpeParcours::class)->findAll();
        foreach ($dpes as $dpe) {
            $parcours = $dpe->getParcours();
            if ($parcours === null || $parcours->getFormation()?->getTypeDiplome() === null) {
                continue;
            }
            $places = array_keys($dpe->getEtatValidation());
            $currentPlace = $places[0] ?? null;
            if (!in_array($currentPlace, ['en_cours_redaction', 'en_cours_redaction_ss_cfvu', 'soumis_dpe_composante_reserve_cfvu'], true)) {
                return GetDpeParcours::getFromParcours($parcours);
            }
        }

        return null;
    }
}
