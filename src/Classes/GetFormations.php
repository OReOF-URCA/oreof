<?php
/*
 * Copyright (c) 2024. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/GetFormations.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 14/02/2024 08:57
 */

namespace App\Classes;

use App\Entity\CampagneCollecte;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Repository\FormationRepository;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

readonly class GetFormations
{

    public function __construct(
        private FormationRepository $formationRepository,
        private AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    public function isEtablissement(): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_ADMIN') ||
            $this->authorizationChecker->isGranted('SHOW', ['route' => 'app_etablissement', 'subject' => 'etablissement']);
    }

    /**
     * @return array<int, \App\Entity\Formation>
     */
    public function getBaseFormations(
        User|UserInterface|null $user,
        CampagneCollecte $campagneCollecte
    ): array {
        if ($this->isEtablissement()) {
            $formations = $this->formationRepository->findBySearch('', $campagneCollecte, []);
            $tFormations = [];
            foreach ($formations as $formation) {
                $tFormations[$formation->getId()] = $formation;
            }
            return $tFormations;
        }

        $formations = [];
        if ($user instanceof User) {
            $centres = $user->getUserProfils();
            $tempFormation = [];
            /** @var UserProfil $centre */
            foreach ($centres as $centre) {
                if (
                    $centre->getComposante() !== null &&
                    $this->authorizationChecker->isGranted('SHOW', ['route' => 'app_composante', 'subject' => $centre->getComposante()])) {
                    $formations[] = $this->formationRepository->findByComposante(
                        $centre->getComposante(),
                        $campagneCollecte
                    );
                }

                if ($centre->getFormation() !== null) {
                    $formation = $centre->getFormation();
                    if ($formation->getDpe()?->getId() === $campagneCollecte->getId()) {
                        $tempFormation[] = $formation;
                    }
                }
            }

            $formations[] = $tempFormation;

            $formations[] = $this->formationRepository->findByComposanteDpe(
                $user,
                $campagneCollecte
            );
            $formations[] = $this->formationRepository->findByResponsableOuCoResponsable(
                $user,
                $campagneCollecte
            );
            $formations[] = $this->formationRepository->findByResponsableOuCoResponsableParcours(
                $user,
                $campagneCollecte,
                []
            );

            if ($this->authorizationChecker->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION')) {
                $formations[] = $this->formationRepository->findBySearch(
                    null,
                    $campagneCollecte,
                    ['classique' => '0']
                );
            }
        }

        $merged = array_merge(...$formations);
        $tFormations = [];
        foreach ($merged as $formation) {
            $tFormations[$formation->getId()] = $formation;
        }

        return $tFormations;
    }

    /**
     * @param array<\App\Entity\Formation> $formations
     * @return array{
     *     composantes: array<int, \App\Entity\Composante>,
     *     mentions: array<int, \App\Entity\Mention>,
     *     typeDiplomes: array<int, \App\Entity\TypeDiplome>,
     *     responsables: array<int, \App\Entity\User>
     * }
     */
    public function getFilterOptions(array $formations): array
    {
        $composantes = [];
        $mentions = [];
        $typeDiplomes = [];
        $responsables = [];

        foreach ($formations as $formation) {
            if ($formation->getComposantePorteuse() !== null) {
                $composantes[$formation->getComposantePorteuse()->getId()] = $formation->getComposantePorteuse();
            }

            if ($formation->getMention() !== null) {
                $mentions[$formation->getMention()->getId()] = $formation->getMention();
            }

            if ($formation->getTypeDiplome() !== null) {
                $typeDiplomes[$formation->getTypeDiplome()->getId()] = $formation->getTypeDiplome();
            }

            if ($formation->getResponsableMention() !== null) {
                $responsables[$formation->getResponsableMention()->getId()] = $formation->getResponsableMention();
            }

            if ($formation->getCoResponsable() !== null) {
                $responsables[$formation->getCoResponsable()->getId()] = $formation->getCoResponsable();
            }

            foreach ($formation->getParcours() as $parcours) {
                if ($parcours->getRespParcours() !== null) {
                    $responsables[$parcours->getRespParcours()->getId()] = $parcours->getRespParcours();
                }
                if ($parcours->getCoResponsable() !== null) {
                    $responsables[$parcours->getCoResponsable()->getId()] = $parcours->getCoResponsable();
                }
            }
        }

        uasort($composantes, fn($a, $b) => strcmp((string) $a->getLibelle(), (string) $b->getLibelle()));
        uasort($mentions, fn($a, $b) => strcmp((string) $a->getLibelle(), (string) $b->getLibelle()));
        uasort($typeDiplomes, fn($a, $b) => strcmp((string) $a->getLibelle(), (string) $b->getLibelle()));
        uasort($responsables, fn($a, $b) => strcmp((string) $a->getDisplay(), (string) $b->getDisplay()));

        return [
            'composantes' => array_values($composantes),
            'mentions' => array_values($mentions),
            'typeDiplomes' => array_values($typeDiplomes),
            'responsables' => array_values($responsables),
        ];
    }

    /**
     * @return array<int, \App\Entity\Formation>
     */
    public function getFormations(
        User|UserInterface|null $user,
        CampagneCollecte $campagneCollecte,
        array $options = [],
        bool $isCfvu = false
    ): array {
        $sort = $options['sort'] ?? 'default';
        if ($sort === '') {
            $sort = 'default';
        }
        $direction = strtolower($options['direction'] ?? 'asc');
        $q = $options['q'] ?? null;

        if ($isCfvu) {
            $formations = $this->formationRepository->findBySearchAndCfvu($q, $campagneCollecte, $options);
            $tFormations = [];
            foreach ($formations as $formation) {
                $tFormations[(int) $formation->getId()] = $formation;
            }
            return $this->sortFormations($tFormations, $sort, $direction);
        }

        if ($this->isEtablissement()) {
            $formations = $this->formationRepository->findBySearch($q, $campagneCollecte, $options);
            $tFormations = [];
            foreach ($formations as $formation) {
                if (isset($options['remplissage']) && $options['remplissage'] !== 'all' && $options['remplissage'] !== '') {
                    $remplissageVal = (int) $options['remplissage'];
                    $calcul = $formation->getRemplissage()->calcul();
                    if ($remplissageVal === 100 && $calcul < 100) {
                        continue;
                    }
                    if ($remplissageVal === 0 && $calcul >= 100) {
                        continue;
                    }
                }
                $tFormations[(int) $formation->getId()] = $formation;
            }
            return $this->sortFormations($tFormations, $sort, $direction);
        }

        $baseFormations = $this->getBaseFormations($user, $campagneCollecte);
        return $this->filterAndSortFormations($baseFormations, $options);
    }

    /**
     * @param array<int, \App\Entity\Formation> $baseFormations
     * @param array<string, mixed> $options
     * @return array<int, \App\Entity\Formation>
     */
    public function filterAndSortFormations(array $baseFormations, array $options): array
    {
        $sort = $options['sort'] ?? 'default';
        if ($sort === '') {
            $sort = 'default';
        }
        $direction = strtolower($options['direction'] ?? 'asc');
        $q = $options['q'] ?? null;
        $filtered = [];

        foreach ($baseFormations as $formation) {
            // Recherche textuelle (q)
            if ($q !== null && trim($q) !== '') {
                $needle = mb_strtolower(trim($q));
                $found = false;

                $mentionLibelle = mb_strtolower((string) $formation->getMention()?->getLibelle());
                $mentionSigle = mb_strtolower((string) $formation->getMention()?->getSigle());
                $formationSigle = mb_strtolower((string) $formation->getSigle());
                $display = mb_strtolower((string) $formation->getDisplay());

                if (
                    str_contains($mentionLibelle, $needle) ||
                    str_contains($mentionSigle, $needle) ||
                    str_contains($formationSigle, $needle) ||
                    str_contains($display, $needle)
                ) {
                    $found = true;
                } else {
                    foreach ($formation->getParcours() as $parcours) {
                        $parcoursLibelle = mb_strtolower((string) $parcours->getLibelle());
                        $parcoursSigle = mb_strtolower((string) $parcours->getSigle());
                        if (str_contains($parcoursLibelle, $needle) || str_contains($parcoursSigle, $needle)) {
                            $found = true;
                            break;
                        }
                    }
                }

                if (!$found) {
                    continue;
                }
            }

            // Filtre par classique / accréditation
            $classiqueFilter = $options['classique'] ?? $options['accreditation'] ?? null;
            if ($classiqueFilter !== null && '' !== $classiqueFilter) {
                $isCl = filter_var($classiqueFilter, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $targetClassique = !($isCl === false || $classiqueFilter === '0' || $classiqueFilter === 0);
                $isFormationClassique = $formation->isClassique();
                if ($isFormationClassique !== $targetClassique) {
                    continue;
                }
            }

            // Filtre par composante porteuse
            if (!empty($options['composantePorteuse'])) {
                if ($formation->getComposantePorteuse()?->getId() !== (int) $options['composantePorteuse']) {
                    continue;
                }
            }

            // Filtre par type diplôme
            if (!empty($options['typeDiplome'])) {
                if ($formation->getTypeDiplome()?->getId() !== (int) $options['typeDiplome']) {
                    continue;
                }
            }

            // Filtre par mention
            if (!empty($options['mention'])) {
                if ($formation->getMention()?->getId() !== (int) $options['mention']) {
                    continue;
                }
            }

            // Filtre par responsable
            if (!empty($options['responsable'])) {
                $respId = (int) $options['responsable'];
                $isResp = ($formation->getResponsableMention()?->getId() === $respId)
                    || ($formation->getCoResponsable()?->getId() === $respId);

                if (!$isResp) {
                    foreach ($formation->getParcours() as $parcours) {
                        if ($parcours->getRespParcours()?->getId() === $respId || $parcours->getCoResponsable()?->getId() === $respId) {
                            $isResp = true;
                            break;
                        }
                    }
                }

                if (!$isResp) {
                    continue;
                }
            }

            // Filtre par remplissage
            if (isset($options['remplissage']) && $options['remplissage'] !== 'all' && $options['remplissage'] !== '') {
                $remplissageVal = (int) $options['remplissage'];
                $calcul = $formation->getRemplissage()->calcul();
                if ($remplissageVal === 100 && $calcul < 100) {
                    continue;
                }
                if ($remplissageVal === 0 && $calcul >= 100) {
                    continue;
                }
            }

            $filtered[(int) $formation->getId()] = $formation;
        }

        return $this->sortFormations($filtered, $sort, $direction);
    }

    /**
     * @param array<int, \App\Entity\Formation> $formations
     * @return array<int, \App\Entity\Formation>
     */
    public function sortFormations(array $formations, string $sort, string $direction): array
    {
        if ($sort === '' || $sort === 'default') {
            $sort = 'default';
        }

        uasort($formations, function ($a, $b) use ($sort, $direction) {
            $compA = (string) ($a->getComposantePorteuse()?->getLibelle() ?? '');
            $compB = (string) ($b->getComposantePorteuse()?->getLibelle() ?? '');

            $tdA = (string) ($a->getTypeDiplome()?->getLibelle() ?? '');
            $tdB = (string) ($b->getTypeDiplome()?->getLibelle() ?? '');

            $mentionA = (string)($a->getMention()?->getLibelle() ?? $a->getDisplay() ?? '');
            $mentionB = (string)($b->getMention()?->getLibelle() ?? $b->getDisplay() ?? '');

            if ($sort === 'typeDiplome') {
                $cmp = $this->compareStrings($tdA, $tdB);
                if ($cmp !== 0) {
                    return $direction === 'desc' ? -$cmp : $cmp;
                }
                $cmp = $this->compareStrings($compA, $compB);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return $this->compareStrings($mentionA, $mentionB);
            }

            if ($sort === 'mention') {
                $cmp = $this->compareStrings($mentionA, $mentionB);
                if ($cmp !== 0) {
                    return $direction === 'desc' ? -$cmp : $cmp;
                }
                $cmp = $this->compareStrings($compA, $compB);
                if ($cmp !== 0) {
                    return $cmp;
                }
                return $this->compareStrings($tdA, $tdB);
            }

            // 'default' ou 'composantePorteuse' :
            // 1. Composante (valeur texte)
            $cmp = $this->compareStrings($compA, $compB);
            if ($cmp !== 0) {
                return $direction === 'desc' ? -$cmp : $cmp;
            }

            // 2. Type de diplôme (valeur texte)
            $cmp = $this->compareStrings($tdA, $tdB);
            if ($cmp !== 0) {
                return $cmp;
            }

            // 3. Mention (valeur texte)
            return $this->compareStrings($mentionA, $mentionB);
        });

        return $formations;
    }

    private function compareStrings(string $a, string $b): int
    {
        static $collator = null;
        if ($collator === null && class_exists(\Collator::class)) {
            $collator = new \Collator('fr_FR');
        }

        if ($collator instanceof \Collator) {
            $res = $collator->compare($a, $b);
            if ($res !== false) {
                return $res;
            }
        }

        if (function_exists('transliterator_transliterate')) {
            $cleanA = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $a) ?: $a;
            $cleanB = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $b) ?: $b;
            return strcasecmp($cleanA, $cleanB);
        }

        return strcasecmp($a, $b);
    }
}
