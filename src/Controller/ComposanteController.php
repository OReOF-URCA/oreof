<?php

namespace App\Controller;

use App\Classes\Json\ExtractTextFromJsonPatch;
use App\Classes\MyGotenbergPdf;
use App\Entity\Composante;
use App\Entity\Formation;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\ComposanteRepository;
use App\Repository\ParcoursRepository;
use App\Repository\ParcoursVersioningRepository;
use App\Service\VersioningParcours;
use DateTime;
use Swaggest\JsonDiff\JsonDiff;
use App\Service\SecureUploadService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ComposanteController extends BaseController
{
    #[Route('/composante/{composante<\d+>}', name: 'app_composante')]
    #[Breadcrumb(menuKey: 'pilotage')]
    public function index(
        \App\Navigation\Breadcrumb\Breadcrumb $breadcrumb,
        Composante $composante): Response
    {
        $breadcrumb->add('Composante : '.$composante->getLibelle());

        $formationsAccreditees = [];
        $formationsNonAccreditees = [];
        foreach ($composante->getFormations() as $formation) {
            if ($formation->isClassique()) {
                $formationsAccreditees[] = $formation;
            } else {
                $formationsNonAccreditees[] = $formation;
            }
        }

        $sortFn = static function (Formation $a, Formation $b): int {
            $tdA = $a->getTypeDiplome()?->getLibelle() ?? '';
            $tdB = $b->getTypeDiplome()?->getLibelle() ?? '';
            $cmp = strcasecmp($tdA, $tdB);
            if ($cmp !== 0) {
                return $cmp;
            }
            $mA = $a->getMention()?->getLibelle() ?? $a->getDisplay() ?? '';
            $mB = $b->getMention()?->getLibelle() ?? $b->getDisplay() ?? '';
            return strcasecmp($mA, $mB);
        };
        usort($formationsAccreditees, $sortFn);
        usort($formationsNonAccreditees, $sortFn);

        return $this->render('composante/index.html.twig', [
            'composante' => $composante,
            'formationsAccreditees' => $formationsAccreditees,
            'formationsNonAccreditees' => $formationsNonAccreditees,
        ]);
    }

    #[Route('/composante/{composante<\d+>}/logo', name: 'app_composante_logo', methods: ['POST'])]
    public function uploadLogo(
        Request $request,
        Composante $composante,
        SecureUploadService $secureUploadService,
        EntityManagerInterface $em,
    ): RedirectResponse {
        $this->denyUnlessCanModifyLogo($composante, $request);

        $file = $request->files->get('logo');
        if ($file instanceof UploadedFile) {
            try {
                $metadata = $secureUploadService->upload($file, 'logos');
                $composante->setLogo($metadata->getStoredFilename());
                $em->flush();

                $this->addFlash('toast', [
                    'type' => 'success',
                    'text' => 'Le logo de la composante a été mis à jour avec succès.',
                ]);
            } catch (\Throwable $e) {
                $this->addFlash('toast', [
                    'type' => 'danger',
                    'text' => 'Erreur lors du téléversement du logo : ' . $e->getMessage(),
                ]);
            }
        }

        return $this->redirectToRoute('app_composante', ['composante' => $composante->getId()]);
    }

    #[Route('/composante/{composante<\d+>}/logo/supprimer', name: 'app_composante_logo_delete', methods: ['POST'])]
    public function deleteLogo(
        Request $request,
        Composante $composante,
        EntityManagerInterface $em,
        Filesystem $filesystem,
    ): RedirectResponse {
        $this->denyUnlessCanModifyLogo($composante, $request);

        if ($composante->getLogo()) {
            $filePath = $this->getParameter('kernel.project_dir') . '/public/uploads/logos/' . $composante->getLogo();
            if ($filesystem->exists($filePath)) {
                $filesystem->remove($filePath);
            }
            $composante->setLogo(null);
            $em->flush();
            $this->addFlash('toast', [
                'type' => 'success',
                'text' => 'Le logo de la composante a été supprimé.',
            ]);
        }

        return $this->redirectToRoute('app_composante', ['composante' => $composante->getId()]);
    }

    private function denyUnlessCanModifyLogo(Composante $composante, Request $request): void
    {
        $this->denyAccessUnlessGranted('EDIT', $composante);

        if (!$this->isCsrfTokenValid('composante_logo_' . $composante->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }


    #[IsGranted("ROLE_PDF_DOWNLOADER")]
    #[Route('/composante/{composante_id}/synthese_modification/pdf', 'export_pdf_synthese_modification_composante')]
    public function exportSyntheseAsPdfForComposante(
        int $composante_id,
        VersioningParcours $versioningParcours,
        ParcoursRepository $parcoursRepository,
        ParcoursVersioningRepository $parcoursVersioningRepository,
        MyGotenbergPdf $myGotenbergPdf,
        ComposanteRepository $composanteRepository,
    ) : Response {

        /**
         *
         *     /!\ WARNING /!\
         *
         *     ENSURE YOU HAVE ENOUGH SYSTEM RESOURCES
         *     FOR THIS ROUTE
         *
         */
         ini_set('memory_limit', '2048M');
         ini_set('max_execution_time', '240');
         /**
          *
          *    END WARNING
          *
          */

        $cmp = $composanteRepository->find($composante_id);
        if ($cmp === null) {
            throw $this->createNotFoundException('Composante non trouvée.');
        }

        $hasPatch = false;
        $tDemandes = [];

        $patterns = [
            '\/heuresEctsFormation\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/heuresEctsEc\/',
            '\/semestres\/\d+\/heuresEctsSemestre\/',
            '\/semestres\/\d+\/ues\/\d+\/uesEnfants\/\d+',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/elementsConstitutifsEnfants\/\d+\/elementConstitutif\/ficheMatiere\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/elementsConstitutifsEnfants\/\d+\/heuresEctsEc\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/elementConstitutif\/natureUeEc\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/',
            '\/heuresEctsFormation\/',
        ];

        $patternsAIgnorer = [
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/mcccs\/\d+\/',
            '\/semestres\/\d+\/ues\/\d+\/heuresEctsUe\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/elementConstitutif\/mcccs\/\d+\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/elementRaccroche\/mcccs\/\d+\/',
            '\/semestres\/\d+\/ues\/\d+\/uesEnfants\/\d+\/elementConstitutifs\/\d+\/heuresEctsEc\/',
            '\/semestres\/\d+\/ues\/\d+\/uesEnfants\/\d+\/heuresEctsUe\/',
            '\/semestres\/\d+\/ues\/\d+\/heuresEctsUeEnfants\/\d+\/',
            '\/semestres\/\d+\/ues\/\d+\/elementConstitutifs\/\d+\/heuresEctsEcEnfants\/',
        ];


        $allparcours = $parcoursRepository->findByTypeValidationAttenteCfvuAndComposante($this->getCampagneCollecte(), 'soumis_central', $cmp->getId());

        foreach ($allparcours as $parcours) {
            //créer la sauvegarde JSON
            //récupère JSON CFVU
            $lastVersion = $parcoursVersioningRepository->findLastVersion($parcours);
            $lastVersion = count($lastVersion) > 0 ? $lastVersion[0] : null;

            //on fait une copie de la version courante en json
            $jsonCourant = $versioningParcours->saveVersionOfParcoursCourant($parcours);
            $jsonCfvu = $versioningParcours->loadJsonCfvu($parcours, $lastVersion);

            $comp = $parcours->getFormation()?->getComposantePorteuse();
            if ($comp !== null) {
                $idP = $parcours->getId();
                $idComp = $comp->getId();
                $tDemandes[$comp->getId()][$idP] = [];

                $r = new JsonDiff(json_decode($jsonCfvu), json_decode($jsonCourant));
                $tDemandes[$idComp][$idP]['parcours']['display'] = $parcours->getLibelle();
                $tDemandes[$idComp][$idP]['parcours']['formation'] = $parcours->getFormation()?->getDisplayLong();
                $tDemandes[$idComp][$idP]['nbDiff'] = $r->getDiffCnt();
                $result['modified'] = [];
                $result['added'] = [];
                $result['removed'] = [];
                foreach ($r->getPatch()->jsonSerialize() as $patch) {
                    if (ExtractTextFromJsonPatch::getLastItem($patch->path)) {
                        $key = $this->extractPatternsFromString($patterns, $patch->path, $patternsAIgnorer);
                        if ($key !== null) {
                            switch ($patch->op) {
                                case 'test':
                                    $hasPatch = true;
                                    $result['modified'][$key['path']][$key['key']]['libelle'] = ExtractTextFromJsonPatch::getLibelle($patch->path, $jsonCourant);
                                    $result['modified'][$key['path']][$key['key']]['texte'] = ExtractTextFromJsonPatch::getTextFromPath($patch);
                                    $result['modified'][$key['path']][$key['key']]['original'] = ExtractTextFromJsonPatch::getOriginalValueFromPatch($patch);
                                    break;
                                case 'replace':
                                    $hasPatch = true;
                                    $result['modified'][$key['path']][$key['key']]['nouveau'] = ExtractTextFromJsonPatch::getNewValueFromPatch($patch);
                                    break;
                                case 'add':
                                    $hasPatch = true;
                                    $result['added'][$key['path']][$key['key']]['nouveau'] = ExtractTextFromJsonPatch::getLibelle($patch->path, $jsonCourant);
                                    $result['added'][$key['path']][$key['key']]['libelle'] = ExtractTextFromJsonPatch::getTextFromPath($patch);
                                    break;
                                case 'remove':
                                    $hasPatch = true;
                                    $result['removed'][$key['path']][$key['key']]['origine'] = ExtractTextFromJsonPatch::getLibelle($patch->path, $jsonCfvu);
                                    $result['removed'][$key['path']][$key['key']]['libelle'] = ExtractTextFromJsonPatch::getTextFromPath($patch);
                                    break;
                            }
                        }
                    }
                }
                $tDemandes[$idComp][$idP]['patch'] = $result;
            }
        }
        if ($hasPatch) {
            $pdf = $myGotenbergPdf->render(
                template: "pdf/synthese_modifications_parcours.html.twig",
                context: [
                    'titre' => 'Liste des demandes de changement MCCC et maquettes',
                    'demandes' => $tDemandes,
                    'composante' => $cmp,
                    'dpe' => $this->getCampagneCollecte(),
                ],
                name: "synthese_changement_cfvu_" . $cmp->getSigle() . "_" . (new DateTime())->format('d-m-Y_H-i-s'),
            );

            return new Response(
                content: $pdf,
                status: 200,
                headers: [
                    'Content-Type' => 'application/pdf'
                ]
            );
        }else {
            $this->addFlash('toast', [
                'type' => 'success',
                'text' => "Aucune modification de détectée. Le rapport n'a pas été généré",
            ]);

            return new RedirectResponse($this->generateUrl("app_homepage"), 302);
        }
    }

    private function extractPatternsFromString(array $patterns, string $string, array $patternsAIgnorer = []): ?array
    {
        // on regarde si c'est un pattern à ignorer
        foreach ($patternsAIgnorer as $pattern) {
            preg_match("/^(".$pattern.")/", $string, $matches);
            if (!empty($matches[0])) {
                return null;
            }
        }


        foreach ($patterns as $pattern) {
            preg_match("/^(".$pattern.")/", $string, $matches);
            if (!empty($matches[0])) {
                return ['path' => $matches[0],
                    'key' => substr($string, strlen($matches[0]))
                    ];
            }
        }

        return null;
    }

    #[IsGranted("ROLE_ADMIN")]
    #[Route("/composante/cfvu/list", "app_composante_list_for_cfvu")]
    #[Breadcrumb(menuKey: 'pilotage')]
    public function listComposanteToDownloadCfvuChanges(
        \App\Navigation\Breadcrumb\Breadcrumb $breadcrumb,
        ComposanteRepository $composanteRepository
    ): Response
    {
        $breadcrumb->add('Liste des composantes pour CFVU');
        $composantes = $composanteRepository->findAll();

        return $this->render("composante/cfvu_composante_list.html.twig", [
            'composantes' => $composantes
        ]);
    }
}
