<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FormationListeFilterTest extends WebTestCase
{
    public function testDashboardTabsHideClassiqueFilterAndDoNotCountIt(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        foreach (['true', 'false'] as $tabClassique) {
            $crawler = $client->request('GET', '/formation/liste?classique=' . $tabClassique);
            $this->assertResponseIsSuccessful();
            $this->assertCount(0, $crawler->filter('#filter-classique'));
            $this->assertCount(0, $crawler->filter('[data-crud-panel-toggle] span'));
            $this->assertSame('false', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));
            $this->assertStringNotContainsString('filtre actif', (string)$client->getResponse()->getContent());
        }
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

    public function testGlobalListeKeepsClassiqueFilterAndCountsUserSelection(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateAdmin());

        $crawler = $client->request('GET', '/formation/liste');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#filter-classique'));
        $this->assertCount(0, $crawler->filter('[data-crud-panel-toggle] span'));
        $this->assertSame('false', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));

        foreach (['1', '0'] as $value) {
            $crawler = $client->request('GET', '/formation/liste?classique=' . $value);
            $this->assertResponseIsSuccessful();
            $this->assertCount(1, $crawler->filter('#filter-classique'));
            $this->assertCount(1, $crawler->filter(sprintf('#filter-classique option[value="%s"][selected]', $value)));
            $this->assertSame('1', trim($crawler->filter('[data-crud-panel-toggle] span')->text()));
            $this->assertSame('true', $crawler->filter('[data-crud-panel-toggle]')->attr('aria-expanded'));
            $this->assertStringContainsString('1 filtre actif', (string)$client->getResponse()->getContent());
        }
    }
}
