<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Composante;
use App\Entity\Formation;
use App\Entity\Profil;
use App\Entity\ProfilDroits;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Enums\CentreGestionEnum;
use App\Enums\PermissionEnum;
use App\Enums\RessourceEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class PlaquetteAccessTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testUserWithoutRightsIsDeniedOnEveryPlaquetteRoute(): void
    {
        $composante = $this->findComposante();
        $formation = $this->em()->getRepository(Formation::class)->findOneBy([]);
        self::assertNotNull($formation);
        $this->client->loginUser($this->createUser());
        $id = $composante->getId();

        foreach ([
            ['GET', '/communication/plaquette/' . $id],
            ['GET', '/communication/plaquette/rubriques/' . $id],
            ['POST', '/communication/plaquette/rubriques/' . $id . '/reorder'],
            ['POST', '/communication/plaquette/charte/' . $id . '/upload'],
            ['POST', '/communication/plaquette/charte/' . $id . '/couleur'],
            ['POST', '/communication/plaquette/charte/' . $id . '/pied'],
            ['POST', '/communication/plaquette/charte/' . $id . '/reset/header'],
            ['GET', '/communication/plaquette/apercu/' . $formation->getId()],
            ['GET', '/communication/plaquette/formation/' . $formation->getSlug()],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $method . ' ' . $url);
        }
    }

    public function testReadOnlyUserCanViewButCannotModify(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::SHOW));
        $id = $composante->getId();

        $crawler = $this->client->request('GET', '/communication/plaquette/' . $id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[type="file"]'));
        self::assertCount(0, $crawler->filter('input[type="color"]'));
        self::assertCount(0, $crawler->filter('[data-sortable-handle]'));
        self::assertGreaterThan(0, $crawler->filter('input[data-champ]')->count());
        self::assertCount(0, $crawler->filter('input[data-champ]:not([disabled])'));

        $this->client->jsonRequest('POST', '/communication/plaquette/rubriques/' . $id . '/reorder', [
            'section' => 'formation',
            'action' => 'reset',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testEditorModificationsRequireCsrfToken(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();
        $reorder = '/communication/plaquette/rubriques/' . $id . '/reorder';
        $payload = ['section' => 'formation', 'action' => 'reset'];

        $crawler = $this->client->request('GET', '/communication/plaquette/' . $id);
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('[data-plaquette-rubriques-token-value]')->attr('data-plaquette-rubriques-token-value');

        $this->client->jsonRequest('POST', $reorder, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/communication/plaquette/charte/' . $id . '/upload', ['type' => 'header']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/communication/plaquette/charte/' . $id . '/reset/header');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->jsonRequest('POST', $reorder, $payload, ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/communication/plaquette/charte/' . $id . '/reset/header', ['_token' => $token]);
        self::assertResponseRedirects('/communication/plaquette/' . $id);
    }

    public function testEditeurMasqueUnChampEtReinitialise(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();
        $url = '/communication/plaquette/rubriques/' . $id . '/reorder';
        $header = ['HTTP_X_CSRF_TOKEN' => $this->jeton($id)];
        $this->client->jsonRequest('POST', $url, ['section' => 'parcours', 'action' => 'reset'], $header);

        $this->client->jsonRequest('POST', $url, [
            'section' => 'parcours', 'action' => 'toggleChamp', 'rubrique' => 'etApres', 'champ' => 'debouches',
        ], $header);
        self::assertResponseIsSuccessful();
        $this->em()->clear();
        self::assertSame(['debouches'], $this->findComposante()->getPlaquetteChampsMasques()['etApres'] ?? null);

        $this->client->jsonRequest('POST', $url, ['section' => 'parcours', 'action' => 'reset'], $header);
        $this->em()->clear();
        self::assertArrayNotHasKey('etApres', $this->findComposante()->getPlaquetteChampsMasques());
    }

    public function testChampInconnuOuMauvaiseSection(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();
        $url = '/communication/plaquette/rubriques/' . $id . '/reorder';
        $header = ['HTTP_X_CSRF_TOKEN' => $this->jeton($id)];

        foreach ([['parcours', 'etApres', 'inconnu'], ['formation', 'etApres', 'debouches']] as [$section, $rubrique, $champ]) {
            $this->client->jsonRequest('POST', $url, [
                'section' => $section, 'action' => 'toggleChamp', 'rubrique' => $rubrique, 'champ' => $champ,
            ], $header);
            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        }
    }

    public function testEditeurChoisitLaCouleur(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();
        $url = '/communication/plaquette/charte/' . $id . '/couleur';
        $token = $this->jeton($id);

        $this->client->request('POST', $url, ['couleur' => '#1a4d8f']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', $url, ['_token' => $token, 'couleur' => '#1a4d8f']);
        self::assertResponseRedirects('/communication/plaquette/' . $id . '#charte');
        $this->em()->clear();
        self::assertSame('#1a4d8f', $this->findComposante()->getPlaquetteCouleur());

        $this->client->request('POST', $url, ['_token' => $token, 'couleur' => '#ffff00']);
        self::assertResponseRedirects('/communication/plaquette/' . $id . '#charte');
        $this->em()->clear();
        self::assertSame('#1a4d8f', $this->findComposante()->getPlaquetteCouleur());

        $this->client->request('POST', $url, ['_token' => $token, 'couleur' => '#1a4d8f', 'reset' => '1']);
        $this->em()->clear();
        self::assertSame('#660800', $this->findComposante()->getPlaquetteCouleur());
    }

    public function testEditeurChoisitLePiedDePage(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();
        $url = '/communication/plaquette/charte/' . $id . '/pied';
        $token = $this->jeton($id);

        $this->client->request('POST', $url, ['mail' => '1']);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', $url, ['_token' => $token, 'mail' => '1']);
        self::assertResponseRedirects('/communication/plaquette/' . $id . '#charte');
        $this->em()->clear();
        self::assertSame(['adresse' => false, 'mail' => true], $this->findComposante()->getPlaquettePied());

        // Cases décochées : le navigateur n'envoie rien
        $this->client->request('POST', $url, ['_token' => $token]);
        $this->em()->clear();
        self::assertSame(['adresse' => false, 'mail' => false], $this->findComposante()->getPlaquettePied());
    }

    public function testApercuDansOngletRubriques(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::SHOW));

        $crawler = $this->client->request('GET', '/communication/plaquette/' . $composante->getId());

        self::assertCount(1, $crawler->filter('#panel-rubriques iframe[data-plaquette-preview-target="iframe"]'));
        self::assertCount(0, $crawler->filter('#tab-apercu, #panel-apercu'));
    }

    public function testApercuListeSeulementLesFormationsPortees(): void
    {
        $formation = $this->em()->getRepository(Formation::class)->findOneBy([]);
        self::assertNotNull($formation);
        $composante = (new Composante())->setLibelle('Inscription seule ' . bin2hex(random_bytes(3)));
        $this->em()->persist($composante);
        $formation->addComposantesInscription($composante);
        $this->em()->flush();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::SHOW));

        $crawler = $this->client->request('GET', '/communication/plaquette/' . $composante->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#formationPreviewSelect option[value="' . $formation->getId() . '"]'));
    }

    public function testReadOnlyUserCannotModifyComposanteLogo(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::SHOW));
        $id = $composante->getId();

        $crawler = $this->client->request('GET', '/composante/' . $id);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="logo"]'));

        foreach (['/composante/' . $id . '/logo', '/composante/' . $id . '/logo/supprimer'] as $url) {
            $this->client->request('POST', $url);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $url);
        }
    }

    public function testComposanteLogoRequiresCsrfToken(): void
    {
        $composante = $this->findComposante();
        $this->client->loginUser($this->createUser($composante, PermissionEnum::EDIT));
        $id = $composante->getId();

        $crawler = $this->client->request('GET', '/composante/' . $id);
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('form[action$="/logo"] input[name="_token"]')->attr('value');

        foreach (['/composante/' . $id . '/logo', '/composante/' . $id . '/logo/supprimer'] as $url) {
            $this->client->request('POST', $url);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $url);

            $this->client->request('POST', $url, ['_token' => $token]);
            self::assertResponseRedirects('/composante/' . $id, null, $url);
        }
    }

    private function jeton(?int $composanteId): string
    {
        $crawler = $this->client->request('GET', '/communication/plaquette/' . $composanteId);

        return (string) $crawler->filter('[data-plaquette-rubriques-token-value]')->attr('data-plaquette-rubriques-token-value');
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function findComposante(): Composante
    {
        $composante = $this->em()->getRepository(Composante::class)->findOneBy([]);
        self::assertNotNull($composante);

        return $composante;
    }

    private function createUser(?Composante $composante = null, ?PermissionEnum $permission = null): User
    {
        $em = $this->em();
        $suffix = bin2hex(random_bytes(4));

        $user = (new User())
            ->setUsername('user-plaquette-' . $suffix)
            ->setEmail('plaquette-' . $suffix . '@oreof.invalid')
            ->setRoles(['ROLE_USER']);
        $user->setNom('Plaquette');
        $user->setPrenom('Test');
        $em->persist($user);

        if ($composante !== null && $permission !== null) {
            $profil = (new Profil())
                ->setLibelle('Plaquette ' . $suffix)
                ->setCode('PLQ_' . $suffix)
                ->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);
            $droit = (new ProfilDroits())
                ->setProfil($profil)
                ->setRessource(RessourceEnum::app_composante)
                ->setPermission($permission);
            $userProfil = (new UserProfil())
                ->setUser($user)
                ->setProfil($profil)
                ->setComposante($composante);
            $em->persist($profil);
            $em->persist($droit);
            $em->persist($userProfil);
        }

        $em->flush();

        return $user;
    }
}
