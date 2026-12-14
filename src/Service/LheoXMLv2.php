<?php

namespace App\Service;

use App\Classes\GetDpeParcours;
use App\Entity\Etablissement;
use App\Entity\EtablissementInformation;
use App\Entity\Parcours;
use App\Entity\Ville;
use App\Enums\CampagnePublicationTagEnum;
use App\Enums\ModaliteEnseignementEnum;
use App\Enums\TypeModificationDpeEnum;
use App\Enums\TypeParcoursEnum;
use App\Referentiel\ModaliteEnseignement;
use App\Referentiel\NiveauFormation;
use App\Repository\ElementConstitutifRepository;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Encoder\XmlEncoder;

class LheoXMLv2 extends LheoXML {

    public function __construct(
        protected EntityManagerInterface $em,
        protected TypeDiplomeResolver $tdResolver,
        protected UrlGeneratorInterface $router,
        protected ElementConstitutifRepository $ecRepo,
        ?LheoErrorTranslator $errorTranslator = null,
    ) {
        parent::__construct($em, $tdResolver, $router, $ecRepo, $errorTranslator);
    }

    #[Override]
    public function generateLheoXMLFromParcours(Parcours $parcours, bool $with_extras = false): string
    {
        // Paramètres de l'encodeur
        $contextOptions = [
            'xml_root_node_name' => 'lheo',
            'xml_format_output' => true,
            'xml_encoding' => 'utf-8'
        ];

        //Récupération des valeurs
        // Codes ROME
        $codesRome = [];
        foreach ($parcours->getCodesRome() as $code) {
            $codeRomeData = (string)($code['code'] ?? '');
            // Si la saisie comporte des tabulations
            if (preg_match_all('/\\t/m', $codeRomeData)) {
                $codeRomeData = preg_replace('/\\t/m', '', $codeRomeData);
            }
            preg_match_all('/([A-Za-z][0-9]{4})/m', $codeRomeData, $matches);
            if (isset($matches[1][0])) {
                $codesRome[] = $matches[1][0];
            }
        }

        // 5 codes ROME max
        $codesRomeLheo = array_slice($codesRome, 0, 5);

        // LHEO exige au moins un code ROME : valeur par défaut au bon format (lettre + 4 chiffres).
        if (count($codesRomeLheo) === 0) {
            $codesRomeLheo = ['R0000'];
        }

        // Intitulé de la formation
        $intituleFormation = 'Non renseigné.';
        if ($typeDiplomeLibelle = $parcours->getFormation()?->getTypeDiplome()?->getLibelle()) {
            $mention = $parcours->getFormation()?->getMention()?->getLibelle() ?? "";
            $intituleFormation = $typeDiplomeLibelle . " " . $mention;
            if ($parcours->isParcoursDefaut() === false) {
                $intituleFormation .= "<br>parcours " . $parcours->getDisplay();
            }

            if ($parcours->getTypeParcours() === TypeParcoursEnum::TYPE_PARCOURS_LAS1) {
                $intituleFormation .= " - LAS 1";
            }

            if ($parcours->getTypeParcours() === TypeParcoursEnum::TYPE_PARCOURS_LAS23) {
                $intituleFormation .= " - LAS 2 et 3";
            }

            if ($parcours->getTypeParcours() === TypeParcoursEnum::TYPE_PARCOURS_LAS123) {
                $intituleFormation .= " - L.AS 1, 2 et 3";
            }
        }

        // Niveau d'entree
        $niveauEntree = -1;
        if (($niveauVal = $parcours->getFormation()?->getNiveauEntreeValue()) !== null) {
            $legacy = NiveauFormation::legacyCase($niveauVal);
            $niveauEntree = $legacy !== null ? $legacy->value : (is_numeric($niveauVal) ? (int) $niveauVal : -1);
        }

        // Adresses de la composante d'inscription
        $composantesInscription = [];

        if ($composante = $parcours->getComposanteInscription() ?? $parcours->getFormation()?->getComposantePorteuse()) {
            $adresse = [
                'denomination' => '',
                'ligne' => '',
                'codepostal' => '',
                'ville' => '',
            ];
            // Adresse de l'accueil
            $adresseComp = $composante->getAdresse();
            if ($adresseComp !== null) {
                $adresse['denomination'] = $composante->getLibelle();
                $adresse['ligne'] = $adresseComp->getAdresse1() . " " . ($adresseComp->getAdresse2() ?? '');
                $adresse['codepostal'] = $adresseComp->getCodePostal();
                $adresse['ville'] = $adresseComp->getVille();
            }
            // Téléphone
            $telephone = ['numtel' => $composante->getTelStandard() ?? $composante->getTelComplementaire() ?? 'Non renseigné'];
            // Résultat
            $result = [
                'type-contact' => 4,
                'coordonnees' => [
                    'adresse' => $adresse,
                    'telfixe' => $telephone,
                    'courriel' => $composante->getMailContact(),
                    'web' => ['urlweb' => $composante->getUrlSite()]
                ]
            ];

            $composantesInscription[] = $result;
        }

        $contactsOrganismes = [];

        foreach ($parcours->getContacts() as $contacts) {

                $adresse = [
                    'denomination' => '',
                    'ligne' => '',
                    'codepostal' => '',
                    'ville' => '',
                ];
                // Adresse de l'accueil
                $adresseComp = $contacts->getAdresse();

            if ($adresseComp !== null) {
                $adresse['denomination'] = $contacts->getDenomination();
                $adresse['ligne'] = $adresseComp->getAdresse1() . " " . ($adresseComp->getAdresse2() ?? '');
                $adresse['codepostal'] = $adresseComp->getCodePostal();
                $adresse['ville'] = $adresseComp->getVille();
            }

                // Téléphone
                $telephone = ['numtel' => $contacts->getTelephone() ?? 'Non renseigné'];
                // Résultat
                $result = [
                    'type-contact' => 4,
                    'coordonnees' => [
                        'adresse' => $adresse,
                        'telfixe' => $telephone,
                        'courriel' =>  $contacts->getEmail() ?? 'Non renseigné',
                    ]
                ];

                $contactsOrganismes[] = $result;

        }

        // Durée de la formation (durée cycle)
        $dureeCycle = 0;

        foreach ($parcours->getSemestreParcours() as $semestre) {
            if ($semestre->getSemestre()?->isNonDispense() === false && $semestre->isOuvert() === true) {
                ++$dureeCycle;
            }
        }

        $dureeCycle /= 2;
        //arrondi supérieur
        $dureeCycle = ceil($dureeCycle);

        // code RNCP
        // On prend le RNCP du parcours, et sinon celui de la formation
        $rncp = 'RNCP';
        $rncp .= $parcours->getCodeRNCP() ?? $parcours->getFormation()?->getCodeRNCP();

        // Coordonnées Organisme (composante)
        $coordonneesComposante = [];
        if ($composante = $parcours->getComposanteInscription() ?? $parcours->getFormation()?->getComposantePorteuse()) {
            if ($adresse = $composante->getAdresse()) {
                $coordonneesComposante['adresse'] = [
                    'denomination' => $composante->getLibelle(),
                    'ligne' => trim(($adresse->getAdresse1() ?? '') . " " . ($adresse->getAdresse2() ?? '')),
                    'codepostal' => $adresse->getCodePostal(),
                    'ville' => $adresse->getVille(),
                ];
            }
            $coordonneesComposante['telfixe'] = ['numtel' => $composante->getTelStandard() ?? $composante->getTelComplementaire() ?? 'Non renseigné'];
            $coordonneesComposante['courriel'] = $composante->getMailContact();
            $coordonneesComposante['web'] = ['urlweb' => $composante->getUrlSite()];
        }

        //Adresse du siège de l'URCA
        $adresseSiegeURCA = [
            'denomination' => 'Université de Reims Champagne-Ardenne',
            'ligne' => '2 Avenue Robert Schuman',
            'codepostal' => '51724',
            'ville' => 'REIMS CEDEX'
        ];

        // Référentiel de compétences
        $competencesAcquisesExtra = "Non renseigné.";
        $competencesAcquisesExtraTitre = "<h3>Compétences acquises</h3><br>";

        // Si Parcours NON BUT
        if ($parcours->getTypeDiplome()?->getLibelleCourt() !== "BUT") {
            if ($parcours->getBlocCompetences()->count() > 0) {
                $blocCompetences = $parcours->getBlocCompetences();
                $competencesAcquisesExtra = $competencesAcquisesExtraTitre . "<ul>";
                foreach ($blocCompetences as $bloc) {
                    $competencesHTML = "";
                    foreach ($bloc->getCompetences() as $competence) {
                        $competencesHTML .= "<li>{$competence->display()}</li>";
                    }
                    $competencesAcquisesExtra .= <<<HTML
                    <li>
                        {$bloc->display()}
                        <ul>
                            {$competencesHTML}
                        </ul>
                    </li>
HTML;
                }
                $competencesAcquisesExtra .= "</ul>";
            }
        }
        // Si le Parcours EST un BUT
        if ($parcours->getTypeDiplome()?->getLibelleCourt() === "BUT") {
            $typeDiplomeBut = $parcours->getFormation()?->getTypeDiplome();
            $competences = $typeDiplomeBut !== null
                ? $this->typeDiplomeResolver->get($typeDiplomeBut)->getStructureCompetences($parcours)
                : null;
            if ($competences) {
                $competencesAcquisesExtra = $competencesAcquisesExtraTitre . "<ul>";
                foreach ($competences as $comp) {
                    $competencesHTML = "";
                    foreach ($comp->getButNiveaux() as $niveau) {
                        $acHTML = "";
                        if ($niveau->getButApprentissageCritiques()->count() > 0) {
                            $acHTML = "<ul>";
                            foreach ($niveau->getButApprentissageCritiques() as $ac) {
                                $acLibelle = $ac->getCode() !== null && $ac->getCode() !== ''
                                    ? "{$ac->getCode()} - {$ac->getLibelle()}"
                                    : (string)$ac->getLibelle();
                                $acHTML .= "<li>{$acLibelle}</li>";
                            }
                            $acHTML .= "</ul>";
                        }
                        $competencesHTML .= "<li>Niveau {$niveau->getOrdre()} - {$niveau->getLibelle()}{$acHTML}</li>";
                    }
                    $competencesAcquisesExtra .= <<<HTML
                    <li>
                        {$comp->getLibelle()}
                        <ul>
                            {$competencesHTML}
                        </ul>
                    </li>
HTML;
                }
                $competencesAcquisesExtra .= "</ul>";
            }
        }

        $etablissementInformation = $this->entityManager->getRepository(Etablissement::class)
            ->find(1)?->getEtablissementInformation();

        // Élément Maquette Iframe
//         $UrlMaquetteIframe = $this->router->generate('app_parcours_maquette_iframe', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
//         $maquetteIframe = <<<HTML
//         <iframe
//             id="maquettePedagogiqueFormation"
//             width="800"
//             height="750"
//             src="{$UrlMaquetteIframe}"
//             style="max-height: auto;"
//             loading="eager"
//             >
//         </iframe>
// HTML;
        // Stage et projet tuteuré (Organisation pédagogique)
        $stage = "Non concerné";
        $projetTuteure = "Non concerné";
        $situationsPros = "Non concerné";
        $terMemoire = "Non concerné";
        $calendrierUniversitaire = $etablissementInformation?->getCalendrierUniversitaire() ?? "";
        if ($parcours->isHasStage()) {
            $stage = $parcours->getStageText();
        }
        if ($parcours->isHasProjet()) {
            $projetTuteure = $parcours->getProjetText();
        }

        if ($parcours->isHasMemoire()) {
            $terMemoire = $parcours->getMemoireText();
        }

        if ($parcours->isHasSituationPro()) {
            $situationsPros = $parcours->getSituationProText();
        }

        $maquettePdf = $this->router->generate(
            'app_parcours_mccc_export',
            [
                'parcours' => $parcours->getId(),
                '_format' => 'pdf'
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // Est séparé pour pouvoir le réunir avec le rythme de formation (temps plein / partiel)
        $rythmeFormationTexte = "";
        if ($parcours->isParcoursDefaut() === false && !empty($parcours->getRythmeFormationTexte())) {
            $rythmeFormationTexte .= $parcours->getRythmeFormationTexte();
        }
        elseif ($parcours->isParcoursDefaut() === true && !empty($parcours->getFormation()?->getRythmeFormationTexte())) {
            $rythmeFormationTexte .= $parcours->getFormation()->getRythmeFormationTexte();
        }
                
        $organisationPedagogique = '';
        $organisationPedagogique
            /* ---- Différence V2 --------
                Déplacé dans une balise extra
               ---------------------------
            .= "<h3>Stages</h3>"
            . $stage
            . "<br>"
            . "<h3>Projets tuteurés</h3>"
            . $projetTuteure
            . "<br>"
            . "<h3>Mise(s) en situations professionnelles</h3>"
            . $situationsPros
            . "<br>"
            . "<h3>TER/Mémoire de recherche</h3>"
            . $terMemoire
            . "<br><br>"
            */
            .= "<h3>Calendrier universitaire</h3>"
            . $calendrierUniversitaire;

        $maquetteLienPublication = "";

        $dpeParcours = GetDpeParcours::getFromParcours($parcours);
        if ($dpeParcours !== null
            && ($dpeParcours->getEtatReconduction() !== TypeModificationDpeEnum::NON_OUVERTURE
                && $dpeParcours->getEtatReconduction() !== TypeModificationDpeEnum::NON_OUVERTURE_SES
                && $dpeParcours->getEtatReconduction() !== TypeModificationDpeEnum::NON_OUVERTURE_CFVU
                )
            // N'afficher le lien que sur l'année valide en cours (N)
            && $dpeParcours->getCampagneCollecte()?->getPublicationTag() === CampagnePublicationTagEnum::ANNEE_COURANTE->value
            ) {
            $maquetteLienPublication = "<h3>Maquette de la formation</h3>"
            . "<a href=\"$maquettePdf\" target=\"_blank\">Maquette et modalités de contrôle de la formation au format PDF</a>";

            // Affichage déplacé dans une balise distincte en V2
            // $organisationPedagogique .= $maquetteLienPublication
        }

        /**
         *
         * --- Différence V2 ---
         *  Modifications des informations pratiques
         * ---------------------
         */

        // Informations pratiques
        $tdPresentationF = null;
        $presentationFormation = $parcours->getFormation()?->getTypeDiplome()?->getPresentationFormation();
        if ($presentationFormation) {
            $tdPresentationF = "<h3>Pour en savoir plus sur ce type de formation :</h3>"
                . $presentationFormation;
        }

        $devenirEtudiants = null;
        $insertionProfessionnelle = $parcours->getTypeDiplome()?->getInsertionProfessionnelle();
        if ($insertionProfessionnelle) {
            $devenirEtudiants .= "<br><h3>Devenir des étudiants</h3>"
                . $insertionProfessionnelle;
        }

        $commonData = $this->getBasicInformationDataV2([
            'devenir_etudiants' => $devenirEtudiants,
            'type_diplome_presentation_formation' => $tdPresentationF
        ], $etablissementInformation);

        // Déplacé dans une balise en <extra> pour être en-dessous de la maquette dynamique
        // $organisationPedagogique .= $commonData['handicap'];

        /*
        if($etablissementInformation->getInformationsPratiques()){
            $informationsPratiques .= "<br>" . $etablissementInformation->getInformationsPratiques();
        }
        */

        $informationsPratiques = implode("", [
            $commonData['savoir_plus_sur_ce_type_formation'],
            $commonData['savoir_plus_sur_orientation_insertion'],
            $commonData['savoir_plus_relations_internationales'],
            $commonData['associations_etudiantes']
        ]);
        $informationsPratiques = preg_replace("/<h1>/m", "<h3>", $informationsPratiques);
        $informationsPratiques = preg_replace("/<\/h1>/m", "</h3>", $informationsPratiques);

        // Modalités d'admission
        $admissionTypeDiplome = $parcours->getTypeDiplome()?->getModalitesAdmission() ?? "";
        $admissionTypeDiplome = preg_replace('/<h1>/m', "<h4>", $admissionTypeDiplome);
        $admissionTypeDiplome = preg_replace('/<\/h1>/m', "</h4>", $admissionTypeDiplome);

        $admissionParcours = "<h3>Modalités d'admission</h3><br>";
        $admissionParcours .= $admissionTypeDiplome;
        $admissionParcours .= "<h3>Calendrier d'inscription</h3>";
        $admissionParcours .= $etablissementInformation?->getCalendrierInscription() ?? "";
        $admissionParcours .= "<h3>Tarifs d'inscription</h3>";
        $admissionParcours .= $commonData['tarif_inscription'];

        // Poursuite d'études
        $poursuiteEtudes = $parcours->getPoursuitesEtudes() ?? '';
        $poursuiteEtudes = $this->updateHeadingLevel($poursuiteEtudes);
        $poursuiteEtudes .= "<br><h3>Débouchés</h3>";
        $poursuiteEtudes .= $parcours->getDebouches() ?? '-';
        $poursuiteEtudes .= "<br><h3>Codes ROME</h3>";
        $poursuiteEtudes .= "<ul>";
        foreach ($codesRome as $code) {
            $poursuiteEtudes .= "<li>{$code}</li>";
        }
        $poursuiteEtudes .= "</ul>";
        $poursuiteEtudes .= "<br><p>Le ROME est le répertoire des métiers et d'emplois de Pôle Emploi.</p>";

        $poursuiteEtudes .= "<br>" . ($this->updateHeadingLevel($commonData['devenir_des_etudiants'] ?? ""));

        // Poursuite d'études L.As (Licence Accès Santé)
        // Si LAS 1
        if ($parcours->getTypeParcours()?->name === "TYPE_PARCOURS_LAS1") {
            $poursuiteEtudes .= "<br><h2>Accès Santé</h2>";
            $poursuiteEtudes .=
                "<h3>Après la 1ère année de licence \"Sciences pour la Santé\" - Accès santé </h3>"
                . $etablissementInformation?->getTextLas1()
                . "<h3>Licence - Accès santé 2ème année (L.As 2)</h3>"
                . "<br>" . $etablissementInformation?->getTextLas2()
                . "<h3>Licence - Accès santé 3ème année (L.As 3)</h3>"
                . $etablissementInformation?->getTextLas3()
                . "<h3>Droit à la 2nde chance</h3>"
                . $etablissementInformation?->getSecondeChance();
        }
        // Si LAS 2 ou 3
        if ($parcours->getTypeParcours()?->name === "TYPE_PARCOURS_LAS23") {
            $poursuiteEtudes .= "<br><h2>Accès Santé</h2>";
            $poursuiteEtudes .=
                "<h3>Licence - Accès santé 2ème année (L.As 2)</h3>"
                . $etablissementInformation?->getTextLas2()
                . "<h3>Licence - Accès santé 3ème année (L.As 3)</h3>"
                . $etablissementInformation?->getTextLas3()
                . "<h3>Droit à la 2nde chance</h3>"
                . $etablissementInformation?->getSecondeChance();
        }


        // Prérequis
        $prerequis = "";
        $prerequisObligatoires = $parcours->getTypeDiplome()?->getPrerequisObligatoires();
        if ($prerequisObligatoires) {
            $prerequis .= '<h4>Prérequis obligatoires :</h4><br>';
            $prerequis .= $this->cleanString($prerequisObligatoires);
        }
        $prerequis .= '<br><h4>Niveau de français requis :</h4><br>';
        $prerequis .= $parcours->getNiveauFrancais()?->libelle() ?? 'Aucune condition spécifique.';

        $prerequis .= '<br><br><h4>Prérequis recommandés :</h4><br>';
        $prerequis .= $this->cleanString($parcours->getPrerequis()) ?? 'Aucune condition spécifique.';

        // Rythme de la formation
        $rythmeFormation = 'Non renseigné.';

        // On dispose déjà des objectifs de formation si c'est un parcours par défaut
        // ---> XML 'objectif-formation'
        $modalitesAlternance = "La formation n'est pas dispensée en alternance";

        $referentsPedagogiques = [];
        $formation = $parcours->getFormation();
        $localisation = null;
        if ($parcours->isParcoursDefaut()) { // si par défaut ou parcours uniquement alors RF et CO-RF
            // Contact de la formation
            if ($formation?->getResponsableMention()) {
                $resp = $formation->getResponsableMention();
                $referentPedagogique = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $resp->getNom() ?? 'Non renseigné.',
                        'prenom' => $resp->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $resp->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[] = $referentPedagogique;
            }
            if ($formation?->getCoResponsable()) {
                $coResp = $formation->getCoResponsable();
                $coReferentPedagogique = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $coResp->getNom() ?? 'Non renseigné.',
                        'prenom' => $coResp->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $coResp->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[] = $coReferentPedagogique;
            }
            //gestion du parcours par défaut, il faut reprendre les infs de la formation dans ce cas
            $resultatsAttendus = $this->cleanString($formation?->getResultatsAttendus()) ?? 'Non renseigné.';
            $contenuFormation = $this->cleanString($formation?->getContenuFormation()) ?? 'Non renseigné.';
            $objectifFormation = $this->cleanString($formation?->getObjectifsFormation()) ?? 'Non renseigné.';
            if ($formation?->getRythmeFormation() !== null && $formation->getRythmeFormation()->getLibelle() !== null) {
                $rythmeFormation = $formation->getRythmeFormation()->getLibelle();
            }
            $localisation = $formation?->getLocalisationMention()->first();
            if (!empty($formation?->getModalitesAlternance())) {
                $modalitesAlternance = $this->cleanString($formation->getModalitesAlternance());
            }
        } else {
            // Contact de la formation
            if ($formation?->getResponsableMention()) {
                $resp = $formation->getResponsableMention();
                $referentPedagogique = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $resp->getNom() ?? 'Non renseigné.',
                        'prenom' => $resp->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $resp->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[$resp->getId()] = $referentPedagogique;
            }
            if ($formation?->getCoResponsable()) {
                $coResp = $formation->getCoResponsable();
                $coReferentPedagogique = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $coResp->getNom() ?? 'Non renseigné.',
                        'prenom' => $coResp->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $coResp->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[$coResp->getId()] = $coReferentPedagogique;
            }
            if ($parcours->getRespParcours()) {
                $respParcours = $parcours->getRespParcours();
                $referentPedagogiqueParcours = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $respParcours->getNom() ?? 'Non renseigné.',
                        'prenom' => $respParcours->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $respParcours->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[$respParcours->getId()] = $referentPedagogiqueParcours;
            }
            if ($parcours->getCoResponsable()) {
                $coRespParcours = $parcours->getCoResponsable();
                $coReferentPedagogiqueParcours = [
                    // Référent pédagogique
                    'type-contact' => 3,
                    'coordonnees' => [
                        'nom' => $coRespParcours->getNom() ?? 'Non renseigné.',
                        'prenom' => $coRespParcours->getPrenom() ?? 'Non renseigné.',
                        'courriel' => $coRespParcours->getEmail() ?? 'Non renseigné.',
                    ]
                ];
                $referentsPedagogiques[$coRespParcours->getId()] = $coReferentPedagogiqueParcours;
            }
            // }


            $resultatsAttendus = $this->cleanString($parcours->getResultatsAttendus()) ?? 'Non renseigné.';
            $contenuFormation = $this->cleanString($parcours->getContenuFormation()) ?? 'Non renseigné.';
            $objectifFormation = $this->cleanString($parcours->getObjectifsParcours()) ?? 'Non renseigné.';
            $localisation = $parcours->getLocalisation();
            if ($parcours->getRythmeFormation() !== null && $parcours->getRythmeFormation()->getLibelle() !== null) {
                $rythmeFormation = $parcours->getRythmeFormation()->getLibelle();
            }
            // Modalités de l'alternance

            if (!empty($parcours->getModalitesAlternance())) {
                $modalitesAlternance = $this->cleanString($parcours->getModalitesAlternance());
            }
        }

        $libelleMillesimeCatalogue = GetDpeParcours::getFromParcours($parcours)?->getCampagneCollecte()?->getLibelle() ?? '';
        $libelleMillesimeCatalogue = "Rentrée " . $libelleMillesimeCatalogue;

        // EXTRAS
        $extraArray = [
            'description-haut' => $this->cleanString($libelleMillesimeCatalogue . " " . $parcours->getDescriptifHautPageAffichage()),
            'description-bas' => $this->cleanString($parcours->getDescriptifBasPageAffichage() ?? $etablissementInformation?->getDescriptifBasPage()),
            'competences-acquises' => $this->cleanString($competencesAcquisesExtra),
            'organisation-pedagogique' => $this->cleanString($organisationPedagogique),
            'poursuite-etudes' => $this->cleanString($poursuiteEtudes),
            'informations-pratiques' => $this->cleanString($informationsPratiques),
            'admission' => $this->cleanString($admissionParcours),
            'formation-continue-et-apprentissage' => [],
            // 'niveau-entree-code' => $parcours->getFormation()->getNiveauEntreeValue(), pour éviter le doublons
            'niveau-entree-libelle' => NiveauFormation::legacyCase($parcours->getFormation()?->getNiveauEntreeValue())?->libelle() ?? "0",
            // 'niveau-sortie-code' => $parcours->getFormation()->getNiveauSortieValue(), pour éviter le doublons
            'niveau-sortie-libelle' => NiveauFormation::legacyCase($parcours->getFormation()?->getNiveauSortieValue())?->libelle() ?? "0",
            'rythme-formation-texte' => $this->updateHeadingLevel($rythmeFormationTexte),
            'maquette-mccc-pdf' => $maquetteLienPublication,
            'mention-handicap' => $this->updateHeadingLevel($commonData['handicap'])
        ];

        // Nouvelle balise extra - organisation pédagogique
        $extraContenuFormation =
            "<h3>Stages</h3>"
            . $stage
            . "<br>"
            . "<h3>Projets tuteurés</h3>"
            . $projetTuteure
            . "<br>"
            . "<h3>Mise(s) en situations professionnelles</h3>"
            . $situationsPros
            . "<br>"
            . "<h3>TER/Mémoire de recherche</h3>"
            . $terMemoire
            . "<br><br>";

        $extraArray['extra-contenu-formation'] = $extraContenuFormation;

        // Description de la mention
        if($parcours->isParcoursDefaut() === false){
            $extraArray['description-mention'] = $this->cleanString($parcours->getFormation()?->getObjectifsFormation());
        }

        if(!($localisation instanceof Ville)){
            // Si null, on affiche 'Non renseigné' plus bas.
            // Utile pour les parcours en construction
            $localisation = null;
        }

        $niveauSortie = $parcours->getFormation()?->getNiveauSortie();

        // Génération du XML
        $encoder = new XmlEncoder([
        ]);
        $xml = $encoder->encode([
            // Attribut de l'élément racine
            '@xmlns' => 'http://lheo.gouv.fr/2.3',
            '@xmlns:xsi' => 'http://www.w3.org/2001/XMLSchema-instance',
            '@xsi:schemaLocation' => 'http://lheo.gouv.fr/2.3/lheo.xsd',
            'offres' => [
                'formation' => [
                    'domaine-formation' => [
                        // Formacode et code nsf optionnels
                        // 'code-FORMACODE' => '',
                        // 'code-NSF' => '',
                        'code-ROME' => $codesRomeLheo,
                    ],
                    'intitule-formation' => $this->cleanString($intituleFormation),
                    'objectif-formation' => $objectifFormation,
                    'resultats-attendus' => $resultatsAttendus,
                    'contenu-formation' => $contenuFormation,
                    'certifiante' => 1,
                    'contact-formation' => $referentsPedagogiques,
                    'parcours-de-formation' => 1,
                    'code-niveau-entree' => $niveauEntree,
                    'objectif-general-formation' => 6, // (Certification) A CHANGER OU FAIRE EVOLUER
                    'certification' => [
                        'code-RNCP' => $rncp
                    ],
                    'code-niveau-sortie' => $niveauSortie !== null ? $niveauSortie->value : 0, // A CHANGER
                    'action' => [

                        'rythme-formation' => $rythmeFormation,
                        'code-public-vise' => '00000',
                        'niveau-entree-obligatoire' => 1,
                        'modalites-alternance' => $this->updateHeadingLevel($modalitesAlternance),
                        'modalites-enseignement' => ModaliteEnseignement::isDefined($parcours->getModalitesEnseignementValue())
                            ? (ModaliteEnseignement::legacyCase($parcours->getModalitesEnseignementValue()) ?? ModaliteEnseignementEnum::HYBRIDE)->value
                            : ModaliteEnseignementEnum::NON_DEFINI->value,
                        'conditions-specifiques' => $prerequis,
                        'prise-en-charge-frais-possible' => 1, // A CHANGER - 1 oui | 0 non
                        'modalites-entrees-sorties' => 0,
                        'duree-cycle' => $dureeCycle,
                        'session' => [
                            'periode' => [
                                'debut' => '00000000',
                                'fin' => '00000000'
                            ],
                            'adresse-inscription' => [
                                'adresse' => [
                                    $adresseSiegeURCA
                                ]
                            ],
                            'modalites-inscription' => $localisation?->getEtablissement()?->getEtablissementInformation()?->getTarifInscription() ?? "Non renseigné."
                        ],
                        'adresse-information' => ['adresse' => $adresseSiegeURCA],
                        'restauration' => $localisation?->getEtablissement()?->getEtablissementInformation()?->getRestauration() ?? "Non renseigné.",
                        'hebergement' => $localisation?->getEtablissement()?->getEtablissementInformation()?->getHebergement() ?? "Non renseigné.",
                        'transport' => $localisation?->getEtablissement()?->getEtablissementInformation()?->getTransport() ?? "Non renseigné"

                    ],
                    'organisme-formation-responsable' => [
                        'numero-activite' => $localisation?->getEtablissement()?->getNumeroActivite() ?? '00000000000',
                        'SIRET-organisme-formation' => ['SIRET' => $localisation?->getEtablissement()?->getNumeroSIRET() ?? '00000000000000'],
                        'nom-organisme' => 'Université de Reims Champagne-Ardenne',
                        'raison-sociale' => 'Université de Reims Champagne-Ardenne',
                        'coordonnees-organisme' => [
                            // Coordonnées de l'URCA
                            'coordonnees' => $coordonneesComposante
                        ],
                        'contact-organisme' => $contactsOrganismes
                    ],
                    'sous-modules' => [
                        'sous-module' => [
                            'reference-module' => "<p>/</p>",
                            'type-module' => 0
                        ]
                    ],
                    'extras' => [
                        'extra' => $extraArray,
                    ]
                ]
            ]

        ], 'xml', $contextOptions);

        return $xml;
    }

    #[Override]
    public function isValidLHEO(Parcours $parcours) : bool {
        return parent::validateLheoSchema($this->generateLheoXMLFromParcours($parcours));
    }

    public function getBasicInformationDataV2(array $linkedData, ?EtablissementInformation $infoEtabV2): array
    {
        return [
            // à mettre dans : <extras><extra><organisation-pedagogique>
            'handicap' => $infoEtabV2?->getMentionHandicap() ?? "",
            // à mettre dans : <extras><extra><admission>
            'tarif_inscription' => $infoEtabV2?->getTarifInscription() ?? "",
            // à mettre dans <extras><extra><informations-pratiques>
            'devenir_des_etudiants' => $linkedData['devenir_etudiants'] ?? "",
            // à mettre dans <extras><extra><informations-pratiques>
            'savoir_plus_sur_ce_type_formation' => $linkedData['type_diplome_presentation_formation'] ?? "",
            // à mettre dans <extras><extra><informations-pratiques>
            'savoir_plus_sur_orientation_insertion' => $infoEtabV2?->getSavoirPlusOrientationInsertion() ?? "",
            'savoir_plus_relations_internationales' => $infoEtabV2?->getRelationsInternationales() ?? "",
            'associations_etudiantes' => $infoEtabV2?->getAssociationsEtudiantes() ?? "",
        ];
    }

    private function updateHeadingLevel(string $content) {
        $result = preg_replace("/<h1>/m", "<h3>", $content);
        $result = preg_replace("/<\/h1>/m", "</h3>", $result);

        return $result;
    }
}
