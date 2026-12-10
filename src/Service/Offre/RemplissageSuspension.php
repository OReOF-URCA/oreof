<?php

namespace App\Service\Offre;

use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Le remplissage des parcours, formations et fiches matières (updateRemplissage, PreFlush) parcourt toute la maquette.
 * Il n'est calculé que depuis les pages parcours / formation / fiche : les écritures faites depuis les pages
 * de l'offre ou les workflows administratifs (ex. changement de RF) ne doivent pas le déclencher.
 *
 * - suspendre() : suspend le recalcul pour les entités déjà chargées ou en cours de création, à appeler avant flush().
 * - sansRecalcul() : suspend tout recalcul pendant l'exécution du callback, y compris pour les entités
 *   chargées dynamiquement en cours de traitement (lignée de formations, notifications, etc.).
 */
final class RemplissageSuspension implements ResetInterface
{
    private static int $profondeurSuspensionGlobale = 0;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public static function estSuspenduGlobalement(): bool
    {
        return self::$profondeurSuspensionGlobale > 0;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function sansRecalcul(callable $callback): mixed
    {
        self::$profondeurSuspensionGlobale++;

        try {
            return $callback();
        } finally {
            self::$profondeurSuspensionGlobale = max(0, self::$profondeurSuspensionGlobale - 1);
        }
    }

    public function reset(): void
    {
        self::$profondeurSuspensionGlobale = 0;
    }

    public function suspendre(): void
    {
        $uow = $this->em->getUnitOfWork();

        $identityMap = $uow->getIdentityMap();
        $entites = [
            ...($identityMap[Parcours::class] ?? []),
            ...($identityMap[Formation::class] ?? []),
            ...($identityMap[FicheMatiere::class] ?? []),
            ...$uow->getScheduledEntityInsertions(),
        ];

        foreach ($entites as $entite) {
            if ($entite instanceof Parcours || $entite instanceof Formation || $entite instanceof FicheMatiere) {
                $entite->suspendreRecalculRemplissage();
            }
        }
    }
}
