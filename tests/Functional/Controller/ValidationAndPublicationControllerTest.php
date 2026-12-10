<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ValidationAndPublicationControllerTest extends WebTestCase
{
    private function loginAdmin(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-validation-pub']);
        if (!$admin instanceof User) {
            $admin = new User();
            $admin->setUsername('admin-test-validation-pub');
            $admin->setEmail('admin-validation-pub@univ-test.fr');
            $admin->setNom('Admin');
            $admin->setPrenom('Publication');
            $admin->setRoles(['ROLE_ADMIN']);
            $em->persist($admin);
            $em->flush();
        }

        $client->loginUser($admin);

        return $em;
    }

    public function testValidationDpeHandlesEmptyEtatValidationAndLinksToPublication(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);

        $campagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        $emptyDpe = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setEtatValidation([])
            ->setEtatPublication(['non_publie' => 1]);
        $em->persist($emptyDpe);
        $em->flush();
        $createdId = $emptyDpe->getId();

        try {
            $client->request('GET', '/validation/administration/dpe');
            self::assertResponseIsSuccessful();

            $html = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Gestion des validations DPE', $html);
            self::assertStringContainsString('/publication/administration/dpe', $html);
        } finally {
            $managed = $em->find(DpeParcours::class, $createdId);
            if ($managed instanceof DpeParcours) {
                $em->remove($managed);
                $em->flush();
            }
        }
    }

    public function testPublicationAdminPageRequiresAdminAndRendersWorkflowAndListe(): void
    {
        $client = static::createClient();
        $client->request('GET', '/publication/administration/dpe');
        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);

        $this->loginAdmin($client);

        $client->request('GET', '/publication/administration/dpe');
        self::assertResponseIsSuccessful();
        $html = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('Étapes du workflow de publication', $html);
        self::assertStringContainsString('/validation/administration/dpe', $html);
        self::assertStringNotContainsString('id="publication-workflow-step"', $html);

        $crawler = $client->request('GET', '/publication/administration/dpe/liste?typePublication=non_publie&composante=all');
        self::assertResponseIsSuccessful();
        $listeHtml = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('id="publication-dpe-non_publie"', $listeHtml);
        self::assertStringContainsString('validation--bulk-actions', $listeHtml);
        self::assertStringContainsString('datatables:connect->validation--bulk-actions#onDataTableConnect', $listeHtml);
        self::assertStringContainsString('datatables:reconnect->validation--bulk-actions#onDataTableConnect', $listeHtml);

        $view = \Pentiminax\UX\DataTables\Test\DataTableView::fromCrawler($crawler);
        self::assertSame(
            ['select', 'composante', 'formationParcours', 'typeFormation', 'etatValidation', 'etatPublication', 'actions'],
            $view->columns(),
        );
        self::assertSame('non_publie', $view->option('forwardedQuery')['typePublication'] ?? null);
        self::assertSame('all', $view->option('forwardedQuery')['composante'] ?? null);

        $filters = $view->option('filters') ?? [];
        $filterNames = array_map(static fn(array $filter): string => (string)($filter['name'] ?? ''), $filters);
        self::assertSame(['composante', 'formationParcours', 'classique', 'etatValidation', 'eligibilitePublication'], $filterNames);

        $ajax = $view->option('ajax');
        self::assertIsArray($ajax);
        self::assertIsString($ajax['url'] ?? null);

        $client->request('GET', $ajax['url'], array_merge($ajax['data'] ?? [], [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'filters' => [
                'eligibilitePublication' => 'offre',
            ],
        ]));
        self::assertResponseIsSuccessful();
        $payload = json_decode((string)$client->getResponse()->getContent(), true);
        self::assertIsArray($payload);
        self::assertArrayHasKey('data', $payload);
        self::assertArrayHasKey('recordsTotal', $payload);
        self::assertArrayHasKey('recordsFiltered', $payload);
    }

    public function testTimelineVisibilityInListsBulkAndParcoursHeader(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);

        $sampleDpe = null;
        foreach ($em->getRepository(DpeParcours::class)->findAll() as $candidate) {
            $formation = $candidate->getFormation();
            $parcours = $candidate->getParcours();
            if (
                $formation !== null
                && $parcours !== null
                && $formation->isClassique()
                && $formation->getComposantePorteuse() !== null
            ) {
                $sampleDpe = $candidate;
                break;
            }
        }

        if ($sampleDpe === null) {
            self::markTestSkipped('Aucun parcours classique avec composante disponible.');
        }

        $formation = $sampleDpe->getFormation();
        $parcours = $sampleDpe->getParcours();
        $composante = $formation->getComposantePorteuse();

        $defaultCampagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        $campagne = (new CampagneCollecte())
            ->setLibelle('Campagne Timeline Test')
            ->setAnnee(2099)
            ->setCodeApogee('X')
            ->setDefaut(false)
            ->setAnneeUniversitaire($defaultCampagne?->getAnneeUniversitaire());

        $stepDescriptifs = (new \App\Entity\TimelineDate())
            ->setLibelle('Descriptifs Only')
            ->setIcone('ph:calendar')
            ->setInTimeline(true)
            ->setIsCfvu(false)
            ->setDateDebut(new \DateTime('-1 day'))
            ->setDate(new \DateTime('+1 day'))
            ->setModulesActifs([\App\Enums\CampagneModuleEnum::DESCRIPTIFS]);
        $campagne->addTimelineDate($stepDescriptifs);

        $dpeTacite = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcours)
            ->setEtatValidation(['tacite_reconduction' => 1]);

        $dpeValideSansCfvu = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcours)
            ->setEtatValidation(['valide_sans_cfvu' => 1]);

        $em->persist($campagne);
        $em->persist($dpeTacite);
        $em->persist($dpeValideSansCfvu);
        $em->flush();

        $campagneId = $campagne->getId();
        $dpeTaciteId = $dpeTacite->getId();
        $dpeValideSansCfvuId = $dpeValideSansCfvu->getId();

        try {
            $client->request('GET', '/validation/administration/dpe');
            $session = $client->getRequest()->getSession();
            $session->set('campagneCollecte', $campagneId);
            $session->save();

            // Phase 1 (descriptifs ouvert, maquettes/mccc fermés) :
            // 1. Admin liste tacite_reconduction : valider_tacite_composante masqué, reouvrir_tacite_sans_cfvu actif, reouvrir_tacite_mccc désactivé
            $client->request('GET', '/validation/administration/dpe/liste?typeValidation=tacite_reconduction&composante=all');
            self::assertResponseIsSuccessful();
            $adminHtml = (string)$client->getResponse()->getContent();
            self::assertStringNotContainsString('valider_tacite_composante', $adminHtml);
            self::assertStringContainsString('reouvrir_tacite_sans_cfvu', $adminHtml);
            self::assertStringContainsString('Réouvrir (MCCC)', $adminHtml);
            self::assertStringNotContainsString('transition=reouvrir_tacite_mccc', $adminHtml);

            // 2. Composante page & liste : rendue via DataTable (plus l'ancien _liste vide), valide_sans_cfvu n'a plus hideLotButtons
            $client->request('GET', sprintf('/validation/composante/%d/dpe', $composante->getId()));
            self::assertResponseIsSuccessful();

            $client->request('GET', sprintf('/validation/composante/%d/dpe/liste?typeValidation=tacite_reconduction', $composante->getId()));
            self::assertResponseIsSuccessful();
            $compoTaciteHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Actions en lot', $compoTaciteHtml);
            self::assertStringNotContainsString('valider_tacite_composante', $compoTaciteHtml);
            self::assertStringContainsString('reouvrir_tacite_sans_cfvu', $compoTaciteHtml);

            $client->request('GET', sprintf('/validation/composante/%d/dpe/liste?typeValidation=valide_sans_cfvu', $composante->getId()));
            self::assertResponseIsSuccessful();
            $compoValideSansCfvuHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Actions en lot', $compoValideSansCfvuHtml);
            self::assertStringNotContainsString('valider_tacite_composante', $compoValideSansCfvuHtml);
            self::assertStringContainsString('reouvrir_sans_cfvu', $compoValideSansCfvuHtml);

            // 3. WorkflowBulkController bloque valider_tacite_composante en Phase 1
            $client->request('GET', sprintf('/workflow/bulk/dpeParcours/valider_tacite_composante?ids[]=%d', $dpeTaciteId));
            self::assertResponseIsSuccessful();
            $bulkBlockedStream = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('flash_toasts', $bulkBlockedStream);
            self::assertStringContainsString('modal_control', $bulkBlockedStream);
            self::assertStringContainsString('Aucune période de saisie configurée pour ce module.', $bulkBlockedStream);

            // 4. ParcoursHeader masque valider_tacite_composante en Phase 1
            $inMemoryParcours = (new \App\Entity\Parcours())
                ->setLibelle('Parcours Header Test')
                ->setFormation($formation);
            $inMemoryDpe = (new DpeParcours())
                ->setCampagneCollecte($campagne)
                ->setFormation($formation)
                ->setParcours($inMemoryParcours)
                ->setEtatValidation(['tacite_reconduction' => 1]);
            $inMemoryParcours->addDpeParcour($inMemoryDpe);

            /** @var \App\Twig\Components\ParcoursHeader $header */
            $header = static::getContainer()->get(\App\Twig\Components\ParcoursHeader::class);
            $header->parcours = $inMemoryParcours;
            $header->formation = $formation;
            $header->postMount();
            self::assertArrayNotHasKey('valider_tacite_composante', $header->validationOptions);
            self::assertArrayHasKey('reouvrir_tacite_sans_cfvu', $header->validationOptions);

            // Phase 2 (ouverture maquettes) : valider_tacite_composante devient visible partout et exécutable en lot
            $managedCampagne = $em->find(CampagneCollecte::class, $campagneId);
            self::assertNotNull($managedCampagne);
            $stepMaquettes = (new \App\Entity\TimelineDate())
                ->setLibelle('Maquettes Open')
                ->setIcone('ph:calendar')
                ->setInTimeline(true)
                ->setIsCfvu(false)
                ->setDateDebut(new \DateTime('-1 day'))
                ->setDate(new \DateTime('+1 day'))
                ->setModulesActifs([\App\Enums\CampagneModuleEnum::MAQUETTES]);
            $managedCampagne->addTimelineDate($stepMaquettes);
            $em->persist($stepMaquettes);
            $em->flush();

            $client->request('GET', sprintf('/validation/composante/%d/dpe/liste?typeValidation=valide_sans_cfvu', $composante->getId()));
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('valider_tacite_composante', (string)$client->getResponse()->getContent());

            $client->request('GET', '/validation/administration/dpe/liste?typeValidation=tacite_reconduction&composante=all');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('valider_tacite_composante', (string)$client->getResponse()->getContent());

            $client->request('GET', sprintf('/workflow/bulk/dpeParcours/valider_tacite_composante?ids[]=%d', $dpeTaciteId));
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('/workflow/bulk/dpeParcours/valider_tacite_composante', (string)$client->getResponse()->getContent());

            $freshEm = static::getContainer()->get('doctrine.orm.entity_manager');
            $freshCampagne = $freshEm->find(CampagneCollecte::class, $campagneId);
            self::assertNotNull($freshCampagne);
            $inMemoryDpe->setCampagneCollecte($freshCampagne);

            $headerPhase2 = static::getContainer()->get(\App\Twig\Components\ParcoursHeader::class);
            $headerPhase2->parcours = $inMemoryParcours;
            $headerPhase2->formation = $formation;
            $headerPhase2->postMount();
            self::assertArrayHasKey('valider_tacite_composante', $headerPhase2->validationOptions);
        } finally {
            $em->clear();
            if ($dpeTaciteId !== null && ($e1 = $em->find(DpeParcours::class, $dpeTaciteId)) !== null) {
                $em->remove($e1);
            }
            if ($dpeValideSansCfvuId !== null && ($e2 = $em->find(DpeParcours::class, $dpeValideSansCfvuId)) !== null) {
                $em->remove($e2);
            }
            $em->flush();
            if ($campagneId !== null && ($c = $em->find(CampagneCollecte::class, $campagneId)) !== null) {
                $em->remove($c);
                $em->flush();
            }
        }
    }

    public function testPublicationBulkTransitionsAreFilteredAndLegacyReouvertureRouteIsRemoved(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);

        $sampleDpe = null;
        foreach ($em->getRepository(DpeParcours::class)->findAll() as $candidate) {
            if ($candidate->getFormation() !== null && $candidate->getParcours() !== null && $candidate->getFormation()->isClassique()) {
                $sampleDpe = $candidate;
                break;
            }
        }

        if ($sampleDpe === null) {
            self::markTestSkipped('Aucun parcours classique disponible.');
        }

        $formation = $sampleDpe->getFormation();
        $parcours = $sampleDpe->getParcours();
        $defaultCampagne = $em->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => true])
            ?? $em->getRepository(CampagneCollecte::class)->findOneBy([]);

        $campagne = (new CampagneCollecte())
            ->setLibelle('Campagne Publication Bulk Test')
            ->setAnnee(2098)
            ->setCodeApogee('P')
            ->setDefaut(false)
            ->setAnneeUniversitaire($defaultCampagne?->getAnneeUniversitaire());

        $closedTimelineParcours = (new \App\Entity\Parcours())
            ->setLibelle('Parcours Closed Timeline')
            ->setFormation($formation);

        $dpeTaciteNonPublie = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcours)
            ->setEtatValidation(['tacite_reconduction' => 1])
            ->setEtatPublication(['non_publie' => 1]);

        $dpeClosedHeader = (new DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($closedTimelineParcours)
            ->setEtatValidation(['tacite_reconduction' => 1])
            ->setEtatPublication(['non_publie' => 1]);
        $closedTimelineParcours->addDpeParcour($dpeClosedHeader);

        $em->persist($campagne);
        $em->persist($closedTimelineParcours);
        $em->persist($dpeTaciteNonPublie);
        $em->persist($dpeClosedHeader);
        $em->flush();

        $campagneId = $campagne->getId();
        $dpeId = $dpeTaciteNonPublie->getId();
        $dpeClosedHeaderId = $dpeClosedHeader->getId();
        $closedTimelineParcoursId = $closedTimelineParcours->getId();

        try {
            // Vérification de la suppression de l'ancienne route legacy /demande/reouverture/{parcours}
            $client->request('GET', sprintf('/demande/reouverture/%d', $parcours->getId()));
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

            // Session sur la campagne de test
            $client->request('GET', '/publication/administration/dpe');
            self::assertResponseIsSuccessful();
            $pubIndexHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('validation--step-counts', $pubIndexHtml);
            self::assertStringContainsString('data-step-count="kpi"', $pubIndexHtml);

            $session = $client->getRequest()->getSession();
            $session->set('campagneCollecte', $campagneId);
            $session->save();

            // Seul un parcours en tacite_reconduction est dans non_publie :
            // les transitions offre doivent être proposées en lot, mais PAS publier_maquettes
            $pubListCrawler = $client->request('GET', '/publication/administration/dpe/liste?typePublication=non_publie&composante=all');
            self::assertResponseIsSuccessful();
            $pubListHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('/workflow/bulk/dpeParcoursPublication/publier_offre', $pubListHtml);
            self::assertStringContainsString('/workflow/bulk/dpeParcoursPublication/programmer_publication_offre', $pubListHtml);
            self::assertStringNotContainsString('/workflow/bulk/dpeParcoursPublication/publier_maquettes', $pubListHtml);
            self::assertStringNotContainsString('/workflow/bulk/dpeParcoursPublication/programmer_publication_maquettes', $pubListHtml);

            $pubView = \Pentiminax\UX\DataTables\Test\DataTableView::fromCrawler($pubListCrawler);
            $pubAjax = $pubView->option('ajax');
            self::assertIsArray($pubAjax);
            $client->request('GET', $pubAjax['url'], array_merge($pubAjax['data'] ?? [], [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'order' => [
                    ['column' => 3, 'dir' => 'desc'],
                ],
                'filters' => [
                    'classique' => '1',
                    'etatValidation' => 'tacite_reconduction',
                    'eligibilitePublication' => 'offre',
                    'formationParcours' => 'Closed Timeline',
                ],
            ]));
            self::assertResponseIsSuccessful();
            $filteredPayload = json_decode((string)$client->getResponse()->getContent(), true);
            self::assertSame(1, $filteredPayload['recordsFiltered'] ?? null);
            $firstRow = $filteredPayload['data'][0] ?? [];
            self::assertStringContainsString('validation-dpe-item', (string)($firstRow['select'] ?? ''));
            self::assertDoesNotMatchRegularExpression('/\sdisabled(?:\s|>|=)/', (string)($firstRow['select'] ?? ''));
            self::assertStringContainsString('Diplôme national', (string)($firstRow['typeFormation'] ?? ''));
            self::assertStringContainsString('data-controller="dropdown"', (string)($firstRow['actions'] ?? ''));
            self::assertStringContainsString('publier_offre', (string)($firstRow['actions'] ?? ''));
            self::assertStringContainsString('Offre éligible', (string)($firstRow['etatPublication'] ?? ''));

            // Avec classique = 0 sur une formation classique, aucun résultat ne doit correspondre
            $client->request('GET', $pubAjax['url'], array_merge($pubAjax['data'] ?? [], [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'filters' => [
                    'classique' => '0',
                    'formationParcours' => 'Closed Timeline',
                ],
            ]));
            self::assertResponseIsSuccessful();
            $nonClassiquePayload = json_decode((string)$client->getResponse()->getContent(), true);
            self::assertSame(0, $nonClassiquePayload['recordsFiltered'] ?? null);

            $histoIds = [];
            /** @var EntityManagerInterface $em */
            $em = static::getContainer()->get('doctrine.orm.entity_manager');
            $closedTimelineParcours = $em->find(\App\Entity\Parcours::class, $closedTimelineParcoursId);
            $dpeClosedHeader = $em->find(DpeParcours::class, $dpeClosedHeaderId);
            self::assertNotNull($closedTimelineParcours);
            self::assertNotNull($dpeClosedHeader);
            $formation = $closedTimelineParcours->getFormation();
            self::assertNotNull($formation);

            /** @var \Twig\Environment $twig */
            $twig = static::getContainer()->get('twig');
            $renderedTaciteHeader = html_entity_decode(
                $twig->createTemplate('{{ component("ParcoursHeader", { parcours: parcours, formation: formation }) }}')->render([
                    'parcours' => $closedTimelineParcours,
                    'formation' => $formation,
                ]),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            );
            self::assertStringContainsString('Parcours en tacite reconduction.', $renderedTaciteHeader);
            self::assertStringContainsString('Tacite reconduction', $renderedTaciteHeader);
            self::assertStringContainsString('Période de saisie fermée pour cette campagne.', $renderedTaciteHeader);
            self::assertStringContainsString('Parcours en tacite reconduction (en attente de validation ou réouverture)', $renderedTaciteHeader);
            self::assertStringContainsString('Validation SES en attente', $renderedTaciteHeader);
            self::assertStringNotContainsString('En cours de rédaction', $renderedTaciteHeader);

            // Après validation de la tacite reconduction (envoi au SES -> soumis_central) :
            // Option 1A : on reste sur le stepper 4 étapes avec "Tacite reconduction validée" + "Parcours soumis au SES"
            $histoTacite = (new \App\Entity\HistoriqueParcours())
                ->setParcours($closedTimelineParcours)
                ->setEtape('tacite_reconduction')
                ->setEtat('valider')
                ->setDate(new \DateTime('2026-12-05'))
                ->setCreated(new \DateTime('2026-12-05 10:00:00'));
            $em->persist($histoTacite);
            $dpeClosedHeader->setEtatValidation(['soumis_central' => 1]);
            $em->flush();
            $histoIds[] = $histoTacite->getId();

            $renderedTaciteSesHeader = html_entity_decode(
                $twig->createTemplate('{{ component("ParcoursHeader", { parcours: parcours, formation: formation }) }}')->render([
                    'parcours' => $closedTimelineParcours,
                    'formation' => $formation,
                ]),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            );
            self::assertStringContainsString('Tacite reconduction validée', $renderedTaciteSesHeader);
            self::assertStringContainsString('Parcours soumis au SES', $renderedTaciteSesHeader);
            self::assertStringNotContainsString('Validation DPE en attente', $renderedTaciteSesHeader);

            // Si réserves ou réouverture plus récente, le passage à soumis_central repasse sur le circuit complet (7 bulles, sans Modif sans CFVU)
            $histoReserve = (new \App\Entity\HistoriqueParcours())
                ->setParcours($closedTimelineParcours)
                ->setEtape('soumis_central')
                ->setEtat('reserver')
                ->setDate(new \DateTime('2026-12-05'))
                ->setCreated(new \DateTime('2026-12-05 11:00:00'));
            $em->persist($histoReserve);
            $em->flush();
            $histoIds[] = $histoReserve->getId();

            $renderedClassicSesHeader = html_entity_decode(
                $twig->createTemplate('{{ component("ParcoursHeader", { parcours: parcours, formation: formation }) }}')->render([
                    'parcours' => $closedTimelineParcours,
                    'formation' => $formation,
                ]),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            );
            self::assertStringContainsString('Validation DPE en attente', $renderedClassicSesHeader);
            self::assertStringNotContainsString('Aucune modification hors CFVU en cours', $renderedClassicSesHeader);

            // Circuit sans CFVU : 3 étapes dédiées
            $dpeClosedHeader->setEtatValidation(['soumis_central_sans_cfvu' => 1]);
            $em->flush();
            $renderedSansCfvuHeader = html_entity_decode(
                $twig->createTemplate('{{ component("ParcoursHeader", { parcours: parcours, formation: formation }) }}')->render([
                    'parcours' => $closedTimelineParcours,
                    'formation' => $formation,
                ]),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            );
            self::assertStringContainsString('Modifications transmises (sans passage CFVU)', $renderedSansCfvuHeader);
            self::assertStringContainsString('Modifications transmises au SES (sans passage CFVU)', $renderedSansCfvuHeader);
            self::assertStringContainsString('Validation sans passage en CFVU en attente', $renderedSansCfvuHeader);

            // Vérification du rendu Twig strict sur ParcoursHeader quand visibleValidationOptions est vide (timeline fermée)
            $dpeClosedHeader->setEtatValidation(['non_ouverture' => 1]);
            $em->flush();

            $renderedHeader = $twig->createTemplate('{{ component("ParcoursHeader", { parcours: parcours, formation: formation }) }}')->render([
                'parcours' => $closedTimelineParcours,
                'formation' => $formation,
            ]);
            self::assertStringContainsString('Gestion du parcours', $renderedHeader);
            self::assertStringContainsString(
                "Aucune étape de la timeline n'autorise d'action actuellement.",
                html_entity_decode($renderedHeader, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            );

            // Un parcours en cours de rédaction dans non_publie a une case désactivée et renvoie un message français lisible en lot
            $dpeClosedHeader->setEtatValidation(['en_cours_redaction' => 1]);
            $em->flush();

            $client->request('GET', $pubAjax['url'], array_merge($pubAjax['data'] ?? [], [
                'draw' => 2,
                'start' => 0,
                'length' => 10,
                'filters' => [
                    'formationParcours' => 'Closed Timeline',
                ],
            ]));
            self::assertResponseIsSuccessful();
            $ineligiblePayload = json_decode((string)$client->getResponse()->getContent(), true);
            $ineligibleRow = $ineligiblePayload['data'][0] ?? [];
            self::assertMatchesRegularExpression('/\sdisabled(?:\s|>|=)/', (string)($ineligibleRow['select'] ?? ''));

            /** @var \App\Workflow\Bulk\BulkWorkflowManager $bulkManager */
            $bulkManager = static::getContainer()->get(\App\Workflow\Bulk\BulkWorkflowManager::class);
            $adminUser = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-validation-pub']);
            self::assertInstanceOf(User::class, $adminUser);
            $bulkResult = $bulkManager->execute(
                \App\Workflow\Bulk\BulkWorkflowManager::DPE_PARCOURS_PUBLICATION,
                'programmer_publication_offre',
                [$dpeClosedHeaderId],
                ['datePublication' => new \DateTime('+1 day')],
                $adminUser,
                \Symfony\Component\HttpFoundation\Request::create('/'),
            );
            self::assertSame(0, $bulkResult->processedCount());
            self::assertSame(1, $bulkResult->rejectedCount());
            self::assertStringContainsString(
                'Parcours non éligible à la publication de l’offre dans son état de validation actuel (en_cours_redaction).',
                $bulkResult->rejected[0]['message'] ?? '',
            );
        } finally {
            $em->clear();
            foreach ($histoIds ?? [] as $hId) {
                if ($hId !== null && ($h = $em->find(\App\Entity\HistoriqueParcours::class, $hId)) !== null) {
                    $em->remove($h);
                }
            }
            foreach ([$dpeId, $dpeClosedHeaderId] as $id) {
                if ($id !== null && ($e = $em->find(DpeParcours::class, $id)) !== null) {
                    $em->remove($e);
                }
            }
            $em->flush();
            if ($closedTimelineParcoursId !== null && ($p = $em->find(\App\Entity\Parcours::class, $closedTimelineParcoursId)) !== null) {
                $em->remove($p);
                $em->flush();
            }
            if ($campagneId !== null && ($c = $em->find(CampagneCollecte::class, $campagneId)) !== null) {
                $em->remove($c);
                $em->flush();
            }
        }
    }
}
