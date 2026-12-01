<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Composante;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OffreIndexFilterTest extends WebTestCase
{
    public function testOffreIndexUsesCollapsibleFilterPanelAndCountsAdvancedFilters(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        $crawler = $client->request('GET', '/offrev2?reset=1');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('[data-controller="filter-panel"]'));
        $this->assertCount(1, $crawler->filter('#filter-quick-search'));
        $this->assertCount(1, $crawler->filter('#filter-offre-comp'));
        $this->assertCount(1, $crawler->filter('#filter-offre-type'));
        $this->assertCount(1, $crawler->filter('#filter-offre-plateforme'));
        $this->assertCount(1, $crawler->filter('#filter-offre-statut'));
        $this->assertCount(0, $crawler->filter('[data-crud-panel-toggle] span'));
        $this->assertSame('false', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));

        $crawler = $client->request('GET', '/offrev2?q=test');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[data-crud-panel-toggle] span'));
        $this->assertSame('false', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));

        $crawler = $client->request('GET', '/offrev2?statut=Anomalie');
        $this->assertResponseIsSuccessful();
        $this->assertSame('1', trim($crawler->filter('[data-crud-panel-toggle] span')->text()));
        $this->assertSame('true', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));
        $this->assertCount(1, $crawler->filter('#filter-offre-statut option[value="Anomalie"][selected]'));
    }

    private function getOrCreateAdmin(): User
    {
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-conseiller']);

        if ($admin === null) {
            $admin = new User();
            $admin->setUsername('admin-test-conseiller');
            $admin->setEmail('admin-conseiller@univ-test.fr');
            $admin->setNom('Admin');
            $admin->setPrenom('Conseiller');
            $admin->setRoles(['ROLE_ADMIN']);
            $em->persist($admin);
            $em->flush();
        }

        return $admin;
    }

    public function testOffreComposanteIndexHidesAndExcludesComposanteFromFilterCount(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $composante = $em->getRepository(Composante::class)->findOneBy([]);
        if ($composante === null) {
            self::markTestSkipped('Aucune composante disponible dans la base de test.');
        }

        $crawler = $client->request('GET', '/offre/composante/' . $composante->getId() . '?reset=1');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('#filter-offre-comp'));
        $this->assertCount(0, $crawler->filter('[data-crud-panel-toggle] span'));
        $this->assertSame('false', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));
    }
}
