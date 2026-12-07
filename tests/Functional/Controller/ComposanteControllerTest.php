<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Composante;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ComposanteControllerTest extends WebTestCase
{
    private function getOrCreateAdmin(EntityManagerInterface $em): User
    {
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test']);
        if ($admin instanceof User) {
            return $admin;
        }

        $admin = new User();
        $admin->setUsername('admin-test-composante');
        $admin->setEmail('admin-composante@univ-test.fr');
        $admin->setNom('Admin');
        $admin->setPrenom('Composante');
        $admin->setRoles(['ROLE_ADMIN']);
        $em->persist($admin);
        $em->flush();

        return $admin;
    }

    public function testNewModalDisplaysSigleLimitAndReturnsExplicitValidationErrorWhenExceeded(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $client->loginUser($admin);

        $client->request('GET', '/administration/composante/new');
        self::assertResponseIsSuccessful();

        $modalContent = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('maxlength="20"', $modalContent);
        self::assertStringContainsString('20 caractères maximum', $modalContent);

        $libelle = 'Institut de Formation Test ' . bin2hex(random_bytes(3));
        $client->request('POST', '/administration/composante/new', [
            'composante' => [
                'libelle' => $libelle,
                'sigle' => 'IFSI la Croix Rouge Française',
                'inscriptionUniquement' => '1',
                'codeComposante' => 'IFS',
                'codeApogee' => 'IF',
                'adresse' => [
                    'adresse1' => '1 rue de la Croix Rouge',
                    'adresse2' => '',
                    'codePostal' => '51100',
                    'ville' => 'Reims',
                ],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $responseContent = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('data-form-error-summary', $responseContent);
        self::assertStringContainsString('Le sigle ne peut pas dépasser 20 caractères.', $responseContent);

        $em->clear();
        self::assertNull($em->getRepository(Composante::class)->findOneBy(['libelle' => $libelle]));
    }

    public function testNewAndEditValidAndInvalidSigle(): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $client->loginUser($admin);

        $libelle = 'Composante Test ' . bin2hex(random_bytes(3));
        $createdId = null;

        try {
            $client->request('POST', '/administration/composante/new', [
                'composante' => [
                    'libelle' => $libelle,
                    'sigle' => 'IFSI CRF',
                    'inscriptionUniquement' => '1',
                    'codeComposante' => 'TST',
                    'codeApogee' => 'TS',
                    'adresse' => [
                        'adresse1' => '10 avenue Test',
                        'adresse2' => '',
                        'codePostal' => '51100',
                        'ville' => 'Reims',
                    ],
                ],
            ]);

            self::assertResponseIsSuccessful();
            $createResponse = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Composante créée avec succès', $createResponse);

            $em->clear();
            $created = $em->getRepository(Composante::class)->findOneBy(['libelle' => $libelle]);
            self::assertInstanceOf(Composante::class, $created);
            self::assertSame('IFSI CRF', $created->getSigle());
            $createdId = $created->getId();

            $client->request('POST', sprintf('/administration/composante/%d/edit', $createdId), [
                'composante' => [
                    'libelle' => $libelle,
                    'sigle' => 'SIGLE BEAUCOUP TROP LONG POUR LA BASE',
                    'inscriptionUniquement' => '1',
                    'codeComposante' => 'TST',
                    'codeApogee' => 'TS',
                    'adresse' => [
                        'adresse1' => '10 avenue Test',
                        'adresse2' => '',
                        'codePostal' => '51100',
                        'ville' => 'Reims',
                    ],
                ],
            ]);

            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            $editResponse = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('data-form-error-summary', $editResponse);
            self::assertStringContainsString('Le sigle ne peut pas dépasser 20 caractères.', $editResponse);
        } finally {
            if ($createdId !== null) {
                $em->clear();
                $managed = $em->find(Composante::class, $createdId);
                if ($managed instanceof Composante) {
                    $em->remove($managed);
                    $em->flush();
                }
            }
        }
    }
}
