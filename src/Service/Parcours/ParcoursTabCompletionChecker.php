<?php
/*
 * Copyright (c) 2026. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Service/Parcours/ParcoursTabCompletionChecker.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 23/01/2026 09:13
 */

namespace App\Service\Parcours;

use App\DTO\TabIssue;
use App\Entity\Parcours;
use App\Enums\RegimeInscriptionEnum;
use App\Service\AbstractChecker;
use App\TypeDiplome\TypeDiplomeResolver;

class ParcoursTabCompletionChecker extends AbstractChecker
{
    public function __construct(
        private readonly TypeDiplomeResolver $typeDiplomeResolver,
    )
    {
    }

    public function isTabComplete(Parcours $p, string $tabKey): bool
    {
        return count($this->getTabIssues($p, $tabKey)) === 0;
    }

    /** @return TabIssue[] */
    public function getTabIssues(Parcours $p, string $tabKey): array
    {
        return match ($tabKey) {
            'presentation' => $this->presentationIssues($p),
            'descriptif' => $this->descriptifIssues($p),
            'competences' => $this->competencesIssues($p),
            'maquette' => $this->maquetteIssues($p), //structure semestre début/fin uniquement
            'admission' => $this->admissionIssues($p),
            'et_apres' => $this->etApresIssues($p),
            default => [],
        };
    }

    /** @return TabIssue[] */
    private function presentationIssues(Parcours $p): array
    {
        $issues = [];

        if ($p->getRespParcours() === null) {
            $issues[] = new TabIssue('parcours_step1[respParcours]', 'Responsable du parcours', 'Sélectionnez un responsable.');
        }
        if ($p->getLocalisation() === null) {
            $issues[] = new TabIssue('parcours_step1[localisation]', 'Localisation', 'Choisissez une ville.');
        }
        if (!$this->filled($p->getObjectifsParcours())) {
            $issues[] = new TabIssue('parcours_step1[objectifsParcours]', 'Objectifs du parcours', 'Renseignez les objectifs.');
        }
        if (!$this->filled($p->getMotsCles())) {
            $issues[] = new TabIssue('parcours_step1[motsCles]', 'Mots clés', 'Renseignez des mots clés.');
        }
        if (!$this->filled($p->getResultatsAttendus())) {
            $issues[] = new TabIssue('parcours_step1[resultatsAttendus]', 'Résultats attendus', 'Renseignez les résultats attendus.');
        }
        if (!$this->filled($p->getContenuFormation())) {
            $issues[] = new TabIssue('parcours_step1[contenuFormation]', 'Contenu de la formation', 'Décrivez le contenu.');
        }

        $hasRythme = $p->getRythmeFormation() !== null || $this->filled($p->getRythmeFormationTexte());
        if (!$hasRythme) {
            $issues[] = new TabIssue('parcours_step1[rythmeFormation]', 'Rythme de formation', 'Choisissez un rythme ou précisez le texte.');
        }

        return $issues;
    }

    /** @return TabIssue[] */
    private function descriptifIssues(Parcours $p): array
    {
        $issues = [];
        $typeDiplome = $p->getTypeDiplome();

        if (!\App\Referentiel\ModaliteEnseignement::isDefined($p->getModalitesEnseignementValue())) {
            $issues[] = new TabIssue('parcours_step2[modalitesEnseignement]', 'Modalités d’enseignement', 'Choisissez une modalité.');
        }
        // Stage
        if ($typeDiplome?->isHasStage() === true) {
            if ($p->isHasStage() === null) {
                $issues[] = new TabIssue('parcours_step2[hasStage]', 'Stage', 'Indiquez si un stage est prévu.');
            } elseif ($p->isHasStage() === true) {
                if (!$this->filled($p->getStageText())) {
                    $issues[] = new TabIssue('parcours_step2[stageText]', 'Texte du stage', 'Obligatoire si stage = oui.');
                }
                if ($p->getNbHeuresStages() === null || $p->getNbHeuresStages() <= 0) {
                    $issues[] = new TabIssue('parcours_step2[nbHeuresStages]', 'Heures de stage', 'Indiquez un volume horaire (>= 0).');
                }
            }
        }

        // Projet
        if ($typeDiplome?->isHasProjet()) {
            if ($p->isHasProjet() === null) {
                $issues[] = new TabIssue('parcours_step2[hasProjet]', 'Projet', 'Indiquez si un projet est prévu.');
            } elseif ($p->isHasProjet() === true) {
                if (!$this->filled($p->getProjetText())) {
                    $issues[] = new TabIssue('parcours_step2[projetText]', 'Texte du projet', 'Obligatoire si projet = oui.');
                }
                if ($p->getNbHeuresProjet() === null || $p->getNbHeuresProjet() <= 0) {
                    $issues[] = new TabIssue('parcours_step2[nbHeuresProjet]', 'Heures de projet', 'Indiquez un volume horaire.');
                }
            }
        }

        // Mémoire
        if ($typeDiplome?->isHasMemoire()) {
            if ($p->isHasMemoire() === null) {
                $issues[] = new TabIssue('parcours_step2[hasMemoire]', 'Mémoire', 'Indiquez si un mémoire est prévu.');
            } elseif ($p->isHasMemoire() === true) {
                if (!$this->filled($p->getMemoireText())) {
                    $issues[] = new TabIssue('parcours_step2[memoireText]', 'Texte du mémoire', 'Obligatoire si mémoire = oui.');
                }
            }
        }

        // Situation pro
        if ($typeDiplome?->isHasSituationPro() === true) {
            if ($p->isHasSituationPro() === null) {
                $issues[] = new TabIssue('parcours_step2[hasSituationPro]', 'Situation professionnelle', 'Indiquez si une situation pro est prévue.');
            } elseif ($p->isHasSituationPro() === true) {
                if (!$this->filled($p->getSituationProText())) {
                    $issues[] = new TabIssue('parcours_step2[situationProText]', 'Texte situation pro', 'Obligatoire si situation pro = oui.');
                }
                if ($p->getNbHeuresSituationPro() === null || $p->getNbHeuresSituationPro() <= 0) {
                    $issues[] = new TabIssue('parcours_step2[nbHeuresSituationPro]', 'Heures situation pro', 'Indiquez un volume horaire.');
                }
            }
        }

        return $issues;
    }

    /** @return TabIssue[] */
    private function admissionIssues(Parcours $p): array
    {
        $issues = [];

        if ($p->getNiveauFrancais() === null) {
            $issues[] = new TabIssue('parcours_step5[niveauFrancais]', 'Niveau de français', 'Choisissez un niveau.');
        }
        if (!$this->filled($p->getPrerequis())) {
            $issues[] = new TabIssue('parcours_step5[prerequis]', 'Prérequis', 'Renseignez les prérequis.');
        }
        if ($p->getComposanteInscription() === null) {
            $issues[] = new TabIssue('parcours_step5[composanteInscription]', 'Composante d’inscription', 'Choisissez une composante.');
        }

        if ($this->filled($p->getDisplayModalitesAlternance()) === false && $p->isAlternance()) {
            $issues[] = new TabIssue('parcours_step5[modalitesAlternance]', 'Modalités d\'alternance', 'Ce parcours propose de l\'alternance, vous devez préciser les modalités.');
        }

        if ($p->getContacts()->count() === 0) {
            $issues[] = new TabIssue('parcours_step5[coordSecretariat]', 'Coordonnées secrétariat', 'Renseignez les coordonnées.');
        }


        return $issues;
    }

    /** @return TabIssue[] */
    private function etApresIssues(Parcours $p): array
    {
        $issues = [];

        if (!$this->filled($p->getPoursuitesEtudes())) {
            $issues[] = new TabIssue('parcours_step6[poursuitesEtudes]', 'Poursuites d’études', 'Renseignez les poursuites d’études.');
        }
        if (!$this->filled($p->getDebouches())) {
            $issues[] = new TabIssue('parcours_step6[debouches]', 'Débouchés', 'Renseignez les débouchés.');
        }

        return $issues;
    }

    private function maquetteIssues(Parcours $p): array
    {
        $issues = [];

        if (!$this->filled($p->getSemestreDebut())) {
            $issues[] = new TabIssue('parcours_step3[semestreDebut]', 'Semestre de départ', 'Renseignez le semestre de départ du parcours (ex: S1 => 1, ...).');
        }
        if (!$this->filled($p->getSemestreFin())) {
            $issues[] = new TabIssue('parcours_step3[semestreFin]', 'Semestre de fin', 'Renseignez le semestre de fin du parcours (ex: S6 => 6, ...).');
        }

        return $issues;
    }

    /** @return TabIssue[] */
    private function competencesIssues(Parcours $p): array
    {
        if ($this->isCompetencesImposees($p)) {
            return [];
        }

        $issues = [];

        if ($p->getBlocCompetences()->count() === 0) {
            $issues[] = new TabIssue('competences', 'Compétences', 'Vous devez ajouter au moins un bloc de compétences.');
        } else {
            foreach ($p->getBlocCompetences() as $bloc) {
                if ($bloc->getCompetences()->count() === 0) {
                    $issues[] = new TabIssue('competences', 'Compétences', sprintf('Le bloc de compétences « %s » ne contient aucune compétence.', $bloc->getLibelle() ?? ''));
                }
            }
        }

        return $issues;
    }

    public function isCompetencesImposees(Parcours $p): bool
    {
        return $this->typeDiplomeResolver->fromParcours($p)->hasReferentielCompetencesImpose($p);
    }

    public function computeParcoursTabStatus(Parcours $p, string $tabKey, bool $isComplete, bool $done): string
    {
        if ($tabKey === 'competences' && $this->isCompetencesImposees($p)) {
            return 'green';
        }

        return $this->computeStatus($isComplete, $done);
    }
}
