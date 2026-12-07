<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Classes\Ldap;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class UserInlineCreateControllerTest extends WebTestCase
{
    public function testUnauthenticatedRequestIsRedirected(): void
    {
        $client = static::createClient();
        $client->request('POST', '/utilisateur/inline-create');

        self::assertResponseRedirects('/connexion');
    }

    public function testAuthenticatedUserCanCreateExternalAccountViaJsonEndpoint(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $csrfMock = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfMock->method('isTokenValid')->willReturn(true);
        static::getContainer()->set('security.csrf.token_manager', $csrfMock);

        $ldapMock = $this->createMock(Ldap::class);
        $ldapMock->expects(self::never())->method('getDatas');
        static::getContainer()->set(Ldap::class, $ldapMock);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->beginTransaction();

        try {
            $suffix = bin2hex(random_bytes(4));
            $actor = new User();
            $actor->setUsername('actor_' . $suffix);
            $actor->setEmail('actor_' . $suffix . '@univ-reims.fr');
            $actor->setNom('Actor');
            $actor->setPrenom('Test');
            $actor->setIsEnable(true);
            $em->persist($actor);
            $em->flush();

            $client->loginUser($actor);

            $email = 'ext.intervenant.' . $suffix . '@partenaire-externe.fr';
            $client->request(
                'POST',
                '/utilisateur/inline-create',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode([
                    'email' => $email,
                    'nom' => 'Intervenant',
                    'prenom' => 'Julie',
                    'sendAccessEmail' => false,
                    '_token' => 'valid-token',
                ], \JSON_THROW_ON_ERROR)
            );

            self::assertResponseIsSuccessful();
            $data = json_decode((string)$client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertTrue($data['created']);
            self::assertIsInt($data['id']);
            self::assertStringContainsString('Julie', $data['display']);
            self::assertStringContainsString('INTERVENANT', $data['display']);

            $createdUser = $em->getRepository(User::class)->find($data['id']);
            self::assertInstanceOf(User::class, $createdUser);
            self::assertSame($email, $createdUser->getUsername());
        } finally {
            if ($em->getConnection()->isTransactionActive()) {
                $em->rollback();
            }
        }
    }

    public function testExternalAccountWithoutNomOrPrenomReturnsUnprocessableEntity(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $csrfMock = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfMock->method('isTokenValid')->willReturn(true);
        static::getContainer()->set('security.csrf.token_manager', $csrfMock);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->beginTransaction();

        try {
            $suffix = bin2hex(random_bytes(4));
            $actor = new User();
            $actor->setUsername('actor_err_' . $suffix);
            $actor->setEmail('actor_err_' . $suffix . '@univ-reims.fr');
            $actor->setNom('Actor');
            $actor->setPrenom('Err');
            $actor->setIsEnable(true);
            $em->persist($actor);
            $em->flush();

            $client->loginUser($actor);

            $client->request(
                'POST',
                '/utilisateur/inline-create',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode([
                    'email' => 'sans.nom.' . $suffix . '@partenaire-externe.fr',
                    'nom' => '',
                    'prenom' => '',
                    'sendAccessEmail' => false,
                    '_token' => 'valid-token',
                ], \JSON_THROW_ON_ERROR)
            );

            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            $data = json_decode((string)$client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('fieldErrors', $data);
            self::assertArrayHasKey('nom', $data['fieldErrors']);
            self::assertArrayHasKey('prenom', $data['fieldErrors']);
        } finally {
            if ($em->getConnection()->isTransactionActive()) {
                $em->rollback();
            }
        }
    }
}
