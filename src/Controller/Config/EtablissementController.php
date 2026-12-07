<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/Config/EtablissementController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/03/2023 22:08
 */

namespace App\Controller\Config;

use App\Controller\BaseController;
use App\Controller\Traits\CsrfDeleteTrait;
use App\DataTable\EtablissementDataTable;
use App\DTO\TranslatableKey;
use App\Entity\Etablissement;
use App\Exception\FileUploadException;
use App\Form\EtablissementApiKeysType;
use App\Form\EtablissementBrandingType;
use App\Form\EtablissementType;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\EtablissementRepository;
use App\Service\DetailBuilder;
use App\Service\Export\ExportBranding;
use App\Service\SecureUploadService;
use App\Utils\TurboStreamResponseFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/administration/etablissement')]
class EtablissementController extends BaseController
{
    use CsrfDeleteTrait;

    #[Route('/', name: 'app_etablissement_index', methods: ['GET', 'POST'])]
    public function index(
        EtablissementDataTable $table,
    ): Response {
        return $this->render('config/etablissement/index.html.twig', [
            'table' => $table,
        ]);
    }

    #[Route('/new', name: 'app_etablissement_new', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.etablissement')]
    #[Breadcrumb(label: 'Création')]
    public function new(
        Request                 $request,
        EtablissementRepository $etablissementRepository,
        SecureUploadService     $secureUploadService,
    ): Response
    {
        $etablissement = new Etablissement();
        $form = $this->createForm(EtablissementType::class, $etablissement, [
            'action' => $this->generateUrl('app_etablissement_new'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->handleLogoUpload($form->get('logoFile')->getData(), $etablissement, $secureUploadService);
                $etablissementRepository->save($etablissement, true);

                $this->addFlashBag('success', 'Établissement créé avec succès');

                return $this->redirectToRoute('app_etablissement_index');
            } catch (FileUploadException $e) {
                $this->addFlashBag('danger', 'Erreur lors du téléversement du logo : ' . $e->getMessage());
            }
        }

        return $this->render('config/etablissement/new.html.twig', [
            'etablissement' => $etablissement,
            'form' => $form->createView(),
            'titre' => "Création d'un établissement"
        ]);
    }

    #[Route('/{id}', name: 'app_etablissement_show', methods: ['GET'])]
    public function show(
        TurboStreamResponseFactory $turboStream,
        DetailBuilder              $builder,
        Etablissement              $etablissement
    ): Response
    {
        $detail = $builder
            ->setEntity(Etablissement::class)
            ->addField('libelle', ['label' => 'Libellé'])
            ->addField('sigle', ['label' => 'Sigle', 'empty_text' => 'Par défaut (URCA)'])
            ->addField('logo', ['label' => 'Logo (fichier)', 'empty_text' => 'Par défaut'])
            ->addField('couleurPrimaire', ['label' => 'Couleur principale', 'empty_text' => 'Par défaut (' . ExportBranding::COLOR_INDIGO_DARK . ')'])
            ->addField('couleurAccent', ['label' => "Couleur d'accent", 'empty_text' => 'Par défaut (' . ExportBranding::COLOR_COPPER . ')'])
            ->addField('adresse.display', [
                'label' => 'Adresse',
                'format' => 'html',
                'empty_text' => 'Non définie',
            ])
            ->addField('numeroSIRET', ['label' => 'Numéro SIRET', 'empty_text' => 'Non renseigné'])
            ->addField('numeroActivite', ['label' => 'Numéro d\'activité', 'empty_text' => 'Non renseigné'])
            ->addField('emailCentral', ['label' => 'Email central', 'empty_text' => 'Non renseigné'])
            ->addField('emailOreof', ['label' => 'Email contact ORéOF', 'empty_text' => 'Non renseigné'])
            ->addField('domaine', ['label' => 'Domaine email', 'empty_text' => Etablissement::DEFAULT_DOMAINE])
            ->addField('etablissementInformation.calendrierUniversitaire', [
                'label' => 'Calendrier universitaire',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.calendrierInscription', [
                'label' => 'Calendrier d\'inscription',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.informationsPratiques', [
                'label' => 'Informations pratiques',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.restauration', [
                'label' => 'Restauration',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.hebergement', [
                'label' => 'Hébergement',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.transport', [
                'label' => 'Transport',
                'format' => 'html',
                'empty_text' => 'Non renseigné',
            ])
            ->addField('etablissementInformation.mentionHandicap', [
                'label' => 'Mention Handicap (LHEO v2)',
                'format' => 'html',
                'empty_text' => 'Non renseigné'
            ])
            ->addField('etablissementInformation.savoirPlusOrientationInsertion', [
                'label' => "En savoir plus sur l'orientation et l'insertion (LHEO v2)",
                'format' => 'html',
                'empty_text' => 'Non renseigné'
            ])
            ->addField('etablissementInformation.relationsInternationales', [
                'label' => 'Relations internationales (LHEO v2)',
                'format' => 'html',
                'empty_text' => 'Non renseigné'
            ])
            ->addField('etablissementInformation.associationsEtudiantes', [
                'label' => 'Associations Étudiantes (LHEO v2)',
                'format' => 'html',
                'empty_text' => 'Non renseigné'
            ])
            ->addField('apiPlatformsList', [
                'label' => 'APIs tierces configurées',
                'empty_text' => 'Aucune API configurée',
            ])
            ->build();

        return $turboStream->streamOpenModalFromTemplates(
            new TranslatableKey('etablissement.show.title', [], 'modal'),
            'Établissement : ' . $etablissement->getLibelle(),
            '_ui/_modal_show_generic.html.twig',
            [
                'entity' => $etablissement,
                'detail' => $detail,
            ],
            '_ui/_footer_cancel.html.twig',
            []
        );
    }

    #[Route('/{id}/edit', name: 'app_etablissement_edit', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.etablissement')]
    #[Breadcrumb(label: 'Modification')]
    public function edit(
        Request                 $request,
        Etablissement           $etablissement,
        EtablissementRepository $etablissementRepository,
        SecureUploadService     $secureUploadService,
    ): Response {
        $form = $this->createForm(
            EtablissementType::class,
            $etablissement,
            [
                'action' => $this->generateUrl('app_etablissement_edit', ['id' => $etablissement->getId()]),
            ]
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Etablissement $etablissement */
            $etablissement = $form->getData();
            try {
                $this->handleLogoUpload($form->get('logoFile')->getData(), $etablissement, $secureUploadService);
                $etablissementRepository->save($etablissement, true);

                $this->addFlashBag('success', 'Établissement modifié avec succès');

                return $this->redirectToRoute('app_etablissement_index');
            } catch (FileUploadException $e) {
                $this->addFlashBag('danger', 'Erreur lors du téléversement du logo : ' . $e->getMessage());
            }
        }

        return $this->render('config/etablissement/new.html.twig', [
            'etablissement' => $etablissement,
            'form' => $form->createView(),
            'titre' => "Modification d'un établissement"
        ]);
    }

    #[Route('/{id}/api-keys', name: 'app_etablissement_api_keys', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.etablissement')]
    #[Breadcrumb(label: 'APIs tierces')]
    public function apiKeys(
        Request                 $request,
        Etablissement           $etablissement,
        EtablissementRepository $etablissementRepository
    ): Response {
        $form = $this->createForm(
            EtablissementApiKeysType::class,
            $etablissement,
            [
                'action' => $this->generateUrl('app_etablissement_api_keys', ['id' => $etablissement->getId()]),
            ]
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $etablissementRepository->save($etablissement, true);

            $this->addFlashBag('success', 'Configuration des clés d\'API tierces enregistrée avec succès.');
            return $this->redirectToRoute('app_etablissement_api_keys', ['id' => $etablissement->getId()]);
        }

        return $this->render('config/etablissement/api_keys.html.twig', [
            'etablissement' => $etablissement,
            'form' => $form->createView(),
            'titre' => 'APIs tierces — ' . $etablissement->getLibelle(),
        ]);
    }

    #[Route('/{id}/identite', name: 'app_etablissement_branding', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.etablissement')]
    #[Breadcrumb(label: 'Identité visuelle & Exports')]
    public function branding(
        Request                 $request,
        Etablissement           $etablissement,
        EtablissementRepository $etablissementRepository,
        SecureUploadService     $secureUploadService,
        ExportBranding          $exportBranding,
    ): Response
    {
        $form = $this->createForm(
            EtablissementBrandingType::class,
            $etablissement,
            [
                'action' => $this->generateUrl('app_etablissement_branding', ['id' => $etablissement->getId()]),
            ]
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $logoFile = $form->get('logoFile')->getData();
                $removeLogo = (bool)$form->get('removeLogo')->getData();

                if ($removeLogo && !$logoFile instanceof UploadedFile) {
                    $previousLogo = $etablissement->getLogo();
                    if ($previousLogo !== null) {
                        try {
                            $secureUploadService->delete('logos', $previousLogo);
                        } catch (FileUploadException) {
                            // Ignore si l'ancien chemin ne correspond pas à un fichier géré dans uploads/logos
                        }
                    }
                    $etablissement->setLogo(null);
                }

                $this->handleLogoUpload($logoFile, $etablissement, $secureUploadService);
                $etablissementRepository->save($etablissement, true);

                $this->addFlashBag('success', 'Identité visuelle et couleurs des exports enregistrées avec succès.');

                return $this->redirectToRoute('app_etablissement_branding', ['id' => $etablissement->getId()]);
            } catch (FileUploadException $e) {
                $this->addFlashBag('danger', 'Erreur lors du téléversement du logo : ' . $e->getMessage());
            }
        }

        return $this->render('config/etablissement/branding.html.twig', [
            'etablissement' => $etablissement,
            'form' => $form->createView(),
            'titre' => 'Identité visuelle & Exports — ' . $etablissement->getLibelle(),
            'palette' => $exportBranding->getPalette($etablissement),
            'logoDataUri' => $exportBranding->getUniversityLogoDataUri($etablissement),
            'oreofLogoDataUri' => $exportBranding->getOreofLogoLightDataUri(),
            'institutionName' => $exportBranding->getInstitutionName($etablissement),
            'institutionShort' => $exportBranding->getInstitutionShort($etablissement),
            'defaultPrimary' => ExportBranding::COLOR_INDIGO_DARK,
            'defaultAccent' => ExportBranding::COLOR_COPPER,
        ]);
    }

    #[Route('/{id}', name: 'app_etablissement_delete', methods: ['DELETE', 'POST'])]
    public function delete(
        TurboStreamResponseFactory $turboStream,
        Request                 $request,
        Etablissement           $etablissement,
        EtablissementRepository $etablissementRepository
    ): Response {
        if ($this->isDeleteTokenValid($etablissement, $this->getCsrfTokenFromRequest($request))) {
            $etablissementRepository->remove($etablissement, true);
            return $turboStream->streamToastSuccess('Établissement supprimé avec succès', true);
        }

        return $turboStream->streamToastError('Erreur lors de la suppression', true);
    }

    private function handleLogoUpload(
        mixed               $logoFile,
        Etablissement       $etablissement,
        SecureUploadService $secureUploadService,
    ): void
    {
        if (!$logoFile instanceof UploadedFile) {
            return;
        }

        $previousLogo = $etablissement->getLogo();
        $metadata = $secureUploadService->upload($logoFile, 'logos');
        $etablissement->setLogo($metadata->getStoredFilename());

        if ($previousLogo !== null && $previousLogo !== $metadata->getStoredFilename()) {
            try {
                $secureUploadService->delete('logos', $previousLogo);
            } catch (FileUploadException) {
                // Ignore si l'ancien chemin ne correspond pas à un fichier géré dans uploads/logos
            }
        }
    }
}
