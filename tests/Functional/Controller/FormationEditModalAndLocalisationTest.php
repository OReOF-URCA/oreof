<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\ChangeRf;
use App\Entity\Composante;
use App\Entity\Domaine;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Entity\User;
use App\Enums\TypeRfEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FormationEditModalAndLocalisationTest extends WebTestCase
{
    public function testEditModalUsesTopFrameAndRedirectsAccordingToReferer(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $formation = $this->createFormationFixture($em, $admin);
        $slug = $formation->getSlug();

        $client->loginUser($admin);

        // 1. Ouverture en mode Turbo Stream (comme depuis FormationHeader)
        $client->request(
            'GET',
            '/formation/edit/formation/' . $slug,
            [],
            [],
            ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']
        );

        $this->assertResponseIsSuccessful();
        $content = (string)$client->getResponse()->getContent();
        $this->assertStringContainsString('id="modal_form"', $content);
        $this->assertStringContainsString('data-turbo-frame="_top"', $content);

        // Récupérer le token CSRF si présent (désactivé en environnement test)
        $crawler = $client->request('GET', '/formation/edit/formation/' . $slug);
        $this->assertResponseIsSuccessful();
        $tokenInput = $crawler->filter('input[name="formation_ses[_token]"]');
        $token = $tokenInput->count() > 0 ? (string)$tokenInput->attr('value') : null;

        $formData = [
            'typeDiplome' => (string)$formation->getTypeDiplome()?->getId(),
            'classique' => '1',
            'domaine' => (string)$formation->getDomaine()?->getId(),
            'composantePorteuse' => (string)$formation->getComposantePorteuse()?->getId(),
            'mention' => (string)$formation->getMention()?->getId(),
            'codeMentionApogee' => 'A',
            'niveauEntree' => 'bac_0',
            'niveauSortie' => 'bac_3',
            'inRncp' => '0',
            'codeRNCP' => '',
            'responsableMention' => [
                'entity' => (string)$admin->getId(),
                'new' => '',
                'nom' => '',
                'prenom' => '',
            ],
            'coResponsable' => [
                'entity' => '',
                'new' => '',
                'nom' => '',
                'prenom' => '',
            ],
        ];
        if ($token !== null) {
            $formData['_token'] = $token;
        }
        $payload = ['formation_ses' => $formData];

        // 2. Soumission depuis la fiche voir (/formation/v2/{slug})
        $client->request(
            'POST',
            '/formation/edit/formation/' . $slug,
            $payload,
            [],
            ['HTTP_REFERER' => 'http://localhost/formation/v2/' . $slug]
        );
        $this->assertResponseRedirects('/formation/v2/' . $slug);

        // 3. Soumission depuis la page modifier (/formation/v2/{slug}/modifier)
        $client->request(
            'POST',
            '/formation/edit/formation/' . $slug,
            $payload,
            [],
            ['HTTP_REFERER' => 'http://localhost/formation/v2/' . $slug . '/modifier']
        );
        $this->assertResponseRedirects('/formation/v2/' . $slug . '/modifier');
    }

    private function getOrCreateAdmin(EntityManagerInterface $em): User
    {
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-formation-edit']);

        if ($admin === null) {
            $admin = new User();
            $admin->setUsername('admin-test-formation-edit');
            $admin->setEmail('admin-formation-edit@univ-test.fr');
            $admin->setNom('Admin');
            $admin->setPrenom('Edit');
            $admin->setRoles(['ROLE_ADMIN']);
            $em->persist($admin);
            $em->flush();
        }

        return $admin;
    }

    private function createFormationFixture(EntityManagerInterface $em, User $responsable): Formation
    {
        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true]);
        $typeDiplome = $em->getRepository(TypeDiplome::class)->findOneBy([]);
        $domaine = $em->getRepository(Domaine::class)->findOneBy([]);
        if ($domaine === null) {
            $domaine = (new Domaine())
                ->setLibelle('Domaine Test Edit')
                ->setSigle('DTE')
                ->setCodeApogee('D');
            $em->persist($domaine);
        }

        $composante = $em->getRepository(Composante::class)->findOneBy([]);
        if ($composante === null) {
            $composante = (new Composante())->setLibelle('Composante Test Edit');
            $em->persist($composante);
        }

        $mention = (new Mention())->setLibelle('Mention Test Edit ' . uniqid());
        $mention->addDomaine($domaine);
        $em->persist($mention);

        $formation = new Formation($campagne);
        $formation->setTypeDiplome($typeDiplome);
        $formation->setDomaine($domaine);
        $formation->setComposantePorteuse($composante);
        $formation->setMention($mention);
        $formation->setResponsableMention($responsable);
        $formation->setHasParcours(true);
        $formation->setClassique(true);
        $formation->setNiveauEntreeValue('bac_0');
        $formation->setNiveauSortieValue('bac_3');
        $formation->setInRncp(false);
        $formation->setSlug('formation-test-edit-' . uniqid());
        $em->persist($formation);

        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Test Edit');
        $em->persist($parcours);

        $dpe = new DpeParcours();
        $dpe->setParcours($parcours);
        $dpe->setFormation($formation);
        $dpe->setCampagneCollecte($campagne);
        $dpe->setEtatValidation(['en_cours_redaction' => 1]);
        $em->persist($dpe);

        $em->flush();

        return $formation;
    }

    public function testLocalisationTabDisplaysInProgressChangeRfRequests(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $this->getOrCreateAdmin($em);
        $formation = $this->createFormationFixture($em, $admin);
        $campagne = $formation->getDpe();

        $nouveauRf = new User();
        $nouveauRf->setUsername('nouveau-rf-' . uniqid());
        $nouveauRf->setEmail('nouveau-rf-' . uniqid() . '@univ-test.fr');
        $nouveauRf->setNom('Dupont');
        $nouveauRf->setPrenom('Alice');
        $em->persist($nouveauRf);

        $nouveauCoRf = new User();
        $nouveauCoRf->setUsername('nouveau-corf-' . uniqid());
        $nouveauCoRf->setEmail('nouveau-corf-' . uniqid() . '@univ-test.fr');
        $nouveauCoRf->setNom('Martin');
        $nouveauCoRf->setPrenom('Bob');
        $em->persist($nouveauCoRf);

        $demandeRfEnCours = (new ChangeRf())
            ->setFormation($formation)
            ->setCampagneCollecte($campagne)
            ->setTypeRf(TypeRfEnum::RF)
            ->setAncienResponsable($admin)
            ->setNouveauResponsable($nouveauRf)
            ->setDateDemande(new \DateTime())
            ->setDatePriseFonction(new \DateTime('2026-09-01'))
            ->setEtatDemande(['soumis_ses' => 1]);
        $em->persist($demandeRfEnCours);

        $demandeCoRfEnCours = (new ChangeRf())
            ->setFormation($formation)
            ->setCampagneCollecte($campagne)
            ->setTypeRf(TypeRfEnum::CORF)
            ->setNouveauResponsable($nouveauCoRf)
            ->setDateDemande(new \DateTime())
            ->setDatePriseFonction(new \DateTime('2026-09-01'))
            ->setEtatDemande(['soumis_conseil' => 1]);
        $em->persist($demandeCoRfEnCours);

        $terminee = new User();
        $terminee->setUsername('terminee-rf-' . uniqid());
        $terminee->setEmail('terminee-rf-' . uniqid() . '@univ-test.fr');
        $terminee->setNom('Termine');
        $terminee->setPrenom('Claire');
        $em->persist($terminee);

        $demandeEffectuee = (new ChangeRf())
            ->setFormation($formation)
            ->setCampagneCollecte($campagne)
            ->setTypeRf(TypeRfEnum::RF)
            ->setNouveauResponsable($terminee)
            ->setDateDemande(new \DateTime('-1 month'))
            ->setEtatDemande(['effectuee' => 1]);
        $em->persist($demandeEffectuee);

        $em->flush();

        $client->loginUser($admin);
        $client->request(
            'GET',
            '/formation/v2/' . $formation->getId() . '/modifier/tabs/localisation',
            [],
            [],
            ['HTTP_TURBO_FRAME' => 'tab-content']
        );

        $this->assertResponseIsSuccessful();
        $html = (string)$client->getResponse()->getContent();
        $this->assertStringContainsString('Demande de changement de responsable de formation en cours', $html);
        $this->assertStringContainsString('Demande soumise en central', $html);
        $this->assertStringContainsString('DUPONT Alice', $html);
        $this->assertStringContainsString('Demande de changement de co-responsable de formation en cours', $html);
        $this->assertStringContainsString('Demande soumise au conseil', $html);
        $this->assertStringContainsString('MARTIN Bob', $html);
        $this->assertSame(1, substr_count($html, 'Demande de changement de responsable de formation en cours'));
        $this->assertStringNotContainsString('par <strong>TERMINE Claire</strong>', $html);
    }
}
