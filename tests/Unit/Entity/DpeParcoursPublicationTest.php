<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DpeParcours;
use App\Entity\Formation;
use DateTime;
use PHPUnit\Framework\TestCase;

final class DpeParcoursPublicationTest extends TestCase
{
    public function testEtatPublicationDefaultsAndFallback(): void
    {
        $dpe = new DpeParcours();

        self::assertSame(['non_publie' => 1], $dpe->getEtatPublication());
        self::assertSame('non_publie', $dpe->getEtatPublicationPlace());

        $dpe->setEtatPublication([]);
        self::assertSame(['non_publie' => 1], $dpe->getEtatPublication());
        self::assertSame('non_publie', $dpe->getEtatPublicationPlace());

        $dpe->setEtatPublication(['publie_offre' => 1]);
        self::assertSame('publie_offre', $dpe->getEtatPublicationPlace());
    }

    public function testIsEligiblePublicationOffreForClassique(): void
    {
        $formation = new Formation();
        $formation->setClassique(true);

        $dpe = (new DpeParcours())->setFormation($formation);

        foreach (['tacite_reconduction', 'valide_sans_cfvu', 'valide_cfvu'] as $place) {
            $dpe->setEtatValidation([$place => 1]);
            self::assertTrue($dpe->isEligiblePublicationOffre(), "Expected {$place} to be eligible for offer publication");
        }

        foreach (['en_cours_redaction', 'soumis_cfvu', 'valide_ses', 'non_ouverture_cfvu'] as $place) {
            $dpe->setEtatValidation([$place => 1]);
            self::assertFalse($dpe->isEligiblePublicationOffre(), "Expected {$place} not to be eligible for offer publication");
        }
    }

    public function testIsEligiblePublicationOffreForNonClassique(): void
    {
        $formation = new Formation();
        $formation->setClassique(false);

        $dpe = (new DpeParcours())->setFormation($formation);

        foreach (['tacite_reconduction', 'valide_ses', 'valide_cfvu'] as $place) {
            $dpe->setEtatValidation([$place => 1]);
            self::assertTrue($dpe->isEligiblePublicationOffre(), "Expected {$place} to be eligible for non-classical offer publication");
        }

        foreach (['en_cours_redaction', 'en_cours_redaction_ss_cfvu', 'soumis_central', 'valide_sans_cfvu'] as $place) {
            $dpe->setEtatValidation([$place => 1]);
            self::assertFalse($dpe->isEligiblePublicationOffre(), "Expected {$place} not to be eligible for non-classical offer publication");
        }
    }

    public function testIsEligiblePublicationMaquettes(): void
    {
        $classique = new Formation();
        $classique->setClassique(true);
        $dpeClassique = (new DpeParcours())->setFormation($classique);

        $dpeClassique->setEtatValidation(['valide_cfvu' => 1]);
        self::assertTrue($dpeClassique->isEligiblePublicationMaquettes());

        foreach (['tacite_reconduction', 'valide_sans_cfvu', 'soumis_cfvu', 'valide_ses'] as $place) {
            $dpeClassique->setEtatValidation([$place => 1]);
            self::assertFalse($dpeClassique->isEligiblePublicationMaquettes());
        }

        $nonClassique = new Formation();
        $nonClassique->setClassique(false);
        $dpeNonClassique = (new DpeParcours())->setFormation($nonClassique);

        foreach (['valide_ses', 'valide_cfvu'] as $place) {
            $dpeNonClassique->setEtatValidation([$place => 1]);
            self::assertTrue($dpeNonClassique->isEligiblePublicationMaquettes());
        }

        foreach (['en_cours_redaction', 'soumis_central', 'tacite_reconduction'] as $place) {
            $dpeNonClassique->setEtatValidation([$place => 1]);
            self::assertFalse($dpeNonClassique->isEligiblePublicationMaquettes());
        }
    }

    public function testPublicationStatusHelpers(): void
    {
        $dpe = new DpeParcours();

        $dpe->setEtatPublication(['non_publie' => 1]);
        self::assertFalse($dpe->isPubliable());
        self::assertFalse($dpe->isOffrePubliee());
        self::assertFalse($dpe->isMaquettesPubliees());
        self::assertFalse($dpe->isPublie());

        $dpe->setEtatPublication(['a_publier_offre' => 1]);
        self::assertTrue($dpe->isPubliable());
        self::assertFalse($dpe->isOffrePubliee());
        self::assertFalse($dpe->isPublie());

        $dpe->setEtatPublication(['publie_offre' => 1]);
        self::assertFalse($dpe->isPubliable());
        self::assertTrue($dpe->isOffrePubliee());
        self::assertFalse($dpe->isMaquettesPubliees());
        self::assertTrue($dpe->isPublie());

        $dpe->setEtatPublication(['a_republier_offre' => 1]);
        self::assertTrue($dpe->isPubliable());
        self::assertTrue($dpe->isOffrePubliee());
        self::assertFalse($dpe->isMaquettesPubliees());

        // a_publier_maquettes keeps offer published only when datePublicationOffre is set
        $dpe->setEtatPublication(['a_publier_maquettes' => 1]);
        $dpe->setDatePublicationOffre(null);
        self::assertTrue($dpe->isPubliable());
        self::assertFalse($dpe->isOffrePubliee());
        self::assertFalse($dpe->isMaquettesPubliees());

        $dpe->setDatePublicationOffre(new DateTime('2026-06-01'));
        self::assertTrue($dpe->isOffrePubliee());
        self::assertFalse($dpe->isMaquettesPubliees());

        $dpe->setEtatPublication(['publie_maquettes' => 1]);
        self::assertFalse($dpe->isPubliable());
        self::assertTrue($dpe->isOffrePubliee());
        self::assertTrue($dpe->isMaquettesPubliees());
        self::assertTrue($dpe->isPublie());
    }
}
