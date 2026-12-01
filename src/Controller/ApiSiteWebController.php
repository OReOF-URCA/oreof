<?php

namespace App\Controller;

use App\Classes\GetHistorique;
use App\Entity\DpeParcours;
use App\Repository\FormationRepository;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ApiSiteWebController extends AbstractController
{
    #[Route('/api/site/web/doc', name: 'api_site_web_documentation', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function documentation(): Response
    {
        return $this->render('api/site_web/documentation.html.twig');
    }

    #[Route('/api/site/web', name: 'app_api_site_web')]
    public function index(
        FormationRepository $formatinRepository,
    ): JsonResponse
    {
        // DATE DE PUBLICATION : 30-09-2024
        $datePublication = new DateTime();
        $datePublication->setDate(2025, 9, 30);
        $datePublication->setTime(0, 0);

        $data = [];
        $formations = $formatinRepository->findAll();

        // COMPTEUR DES PARCOURS A ENVOYER
        $countParcours = 0;

        foreach ($formations as $formation) {
            /**
             *
             * NE PRENDRE QUE LES PARCOURS QUI SONT ÉTIQUETÉS COMME PUBLIÉS
             *  - Filtrer sur l'état de validation 'DpeParcours'
             *
             */
            $tParcours = [];
            foreach ($formation->getParcours() as $parcours) {
                $isPubliable = false;

                $lastDpe = $parcours->getDpeParcours()->last();
                if ($lastDpe instanceof DpeParcours) {
                    $etatValidation = $lastDpe->getEtatValidation();
                    $campagneCollecte = $lastDpe->getCampagneCollecte()?->getId();
                    if (($etatValidation === ['valide_a_publier' => 1] || $etatValidation === ['publie' => 1]) && $campagneCollecte === 2) {
                        $isPubliable = true;
                        ++$countParcours;
                    }
                }

                if($isPubliable){
                    $tParcours[] = [
                        'id' => $parcours->getId(),
                        'libelle' => $parcours->getDisplay(),
                        'url' => $this->generateUrl('app_parcours_export_json_urca', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL)
                    ];
                }
            }

            if(count($tParcours) > 0){
                $data[] = [
                    'id' => $formation->getId(),
                    'libelle' => $formation->getDisplayLong(),
                    'parcours' => $tParcours,
                    //todo: on pourrait ajouter la version. Le Lheo doit dépendre de la version
                    // 'dateValidation' => $getHistorique->getHistoriqueFormationLastStep($formation, 'publication')?->getDate()?->format('Y-m-d H:i:s') ?? null,
                    'dateValidation' => $datePublication->format('Y-m-d H:i:s'),
                ];
            }
        }

        // VERIFICATION NOMBRE DE PARCOURS ENVOYÉS
        // dump("Nombre de parcours envoyés : {$countParcours}.");exit;


        return new JsonResponse($data);
    }

    #[Route('/api/site/web/versioning_json/', name: 'api_site_web_versioning_json', methods: ['GET'])]
    public function indexVersioningJson(
        Filesystem $fs
    ) : Response {
        $filePath = __DIR__ . '/../../public/api_json/api_json_urca_versioning.json';

        return $this->serveJsonFile($fs, $filePath, 'API File does not exist.');
    }

    #[Route('/api/site/web/v2', name: 'api_site_web_v2_index', methods: ['GET'])]
    public function indexApiJsonV2(Filesystem $fs): Response
    {
        $filePath = __DIR__ . '/../../public/api_json_v2/api_json_urca_versioning_v2.json';

        return $this->serveJsonFile($fs, $filePath, 'API V2 File is not available.');
    }

    private function serveJsonFile(Filesystem $fs, string $filePath, string $notFoundMessage): JsonResponse
    {
        if (!$fs->exists($filePath) || !is_file($filePath) || !is_readable($filePath)) {
            return new JsonResponse(['error' => $notFoundMessage], Response::HTTP_NOT_FOUND);
        }

        $content = @file_get_contents($filePath);
        if (!is_string($content) || $content === '' || !json_validate($content)) {
            return new JsonResponse(['error' => 'API File is temporarily unavailable.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse($content, Response::HTTP_OK, [], true);
    }
}
