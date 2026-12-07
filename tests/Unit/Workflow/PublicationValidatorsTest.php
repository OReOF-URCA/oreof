<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\ElementConstitutif;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\Semestre;
use App\Entity\SemestreParcours;
use App\Entity\TypeDiplome;
use App\Entity\Ue;
use App\Enums\NiveauFormationEnum;
use App\Service\LheoXMLv2;
use App\TypeDiplome\TypeDiplomeResolver;
use App\Workflow\Validator\PublicationMaquettesValidator;
use App\Workflow\Validator\PublicationOffreValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class PublicationValidatorsTest extends TestCase
{
    public function testPublicationOffreFailsWhenWorkflowIneligible(): void
    {
        $validator = $this->createOffreValidator();
        $dpe = $this->createMinimalDpeParcours(classique: true, withNiveaux: true);
        $dpe->setEtatValidation(['en_cours_redaction' => 1]);

        $result = $validator->validate($dpe);

        self::assertFalse($result->isValid());
        self::assertSame('publication.offre.workflow_ineligible', $result->getErrors()[0]->getCode());
    }

    public function testPublicationOffreFailsWhenNiveauxMissing(): void
    {
        $validator = $this->createOffreValidator();
        $dpe = $this->createMinimalDpeParcours(classique: true, withNiveaux: false);
        $dpe->setEtatValidation(['valide_sans_cfvu' => 1]);

        $result = $validator->validate($dpe);

        self::assertFalse($result->isValid());
        $codes = array_map(static fn($e): string => $e->getCode(), $result->getErrors());
        self::assertContains('publication.lheo.niveau_entree_missing', $codes);
        self::assertContains('publication.lheo.niveau_sortie_missing', $codes);
    }

    public function testPublicationOffreSucceedsWhenEligibleAndValidLheo(): void
    {
        $lheo = $this->createMock(LheoXMLv2::class);
        $lheo->method('checkTextValuesAreLongEnough')->willReturn([]);
        $lheo->expects($this->once())->method('isValidLHEO')->willReturn(true);

        $validator = $this->createOffreValidator($lheo);
        $dpe = $this->createMinimalDpeParcours(classique: true, withNiveaux: true);
        $dpe->setEtatValidation(['tacite_reconduction' => 1]);

        $result = $validator->validate($dpe);

        self::assertTrue($result->isValid());
    }

    public function testPublicationMaquettesRequiresCfvuForClassiqueAndAllowsSesForNonClassique(): void
    {
        $lheo = $this->createStub(LheoXMLv2::class);
        $lheo->method('checkTextValuesAreLongEnough')->willReturn([]);
        $lheo->method('isValidLHEO')->willReturn(true);

        $validator = $this->createMaquettesValidator($lheo);

        $dpeClassique = $this->createMinimalDpeParcours(classique: true, withNiveaux: true);
        $dpeClassique->setEtatValidation(['valide_sans_cfvu' => 1]);
        $resClassique = $validator->validate($dpeClassique);
        self::assertFalse($resClassique->isValid());
        self::assertSame('publication.maquettes.workflow_ineligible', $resClassique->getErrors()[0]->getCode());

        $dpeNonClassique = $this->createMinimalDpeParcours(classique: false, withNiveaux: true);
        $dpeNonClassique->setEtatValidation(['valide_ses' => 1]);
        $resNonClassique = $validator->validate($dpeNonClassique);
        self::assertTrue($resNonClassique->isValid());
    }

    public function testPublicationMaquettesTreatsMissingMcccAsErrorForClassiqueAndWarningForNonClassique(): void
    {
        $lheo = $this->createStub(LheoXMLv2::class);
        $lheo->method('checkTextValuesAreLongEnough')->willReturn([]);
        $lheo->method('isValidLHEO')->willReturn(true);

        $validator = $this->createMaquettesValidator($lheo);

        $dpeClassique = $this->createMinimalDpeParcours(classique: true, withNiveaux: true, withEmptyEc: true);
        $dpeClassique->setEtatValidation(['valide_cfvu' => 1]);
        $resClassique = $validator->validate($dpeClassique);
        self::assertFalse($resClassique->isValid());
        $errorCodes = array_map(static fn($e): string => $e->getCode(), $resClassique->getErrors());
        self::assertContains('publication.maquettes.mccc_incomplete', $errorCodes);

        $dpeNonClassique = $this->createMinimalDpeParcours(classique: false, withNiveaux: true, withEmptyEc: true);
        $dpeNonClassique->setEtatValidation(['valide_ses' => 1]);
        $resNonClassique = $validator->validate($dpeNonClassique);
        self::assertTrue($resNonClassique->isValid());
        $warningCodes = array_map(static fn($w): string => $w->getCode(), $resNonClassique->getWarnings());
        self::assertContains('publication.maquettes.mccc_incomplete', $warningCodes);
    }

    private function createOffreValidator(?LheoXMLv2 $lheo = null): PublicationOffreValidator
    {
        return new PublicationOffreValidator(
            $this->createStub(EntityManagerInterface::class),
            new TypeDiplomeResolver($this->createStub(ContainerInterface::class)),
            $lheo ?? $this->createStub(LheoXMLv2::class),
        );
    }

    private function createMaquettesValidator(?LheoXMLv2 $lheo = null): PublicationMaquettesValidator
    {
        return new PublicationMaquettesValidator(
            $this->createStub(EntityManagerInterface::class),
            new TypeDiplomeResolver($this->createStub(ContainerInterface::class)),
            $lheo ?? $this->createStub(LheoXMLv2::class),
        );
    }

    private function createMinimalDpeParcours(
        bool $classique,
        bool $withNiveaux,
        bool $withEmptyEc = false,
    ): DpeParcours
    {
        $typeDiplome = new TypeDiplome();
        $typeDiplome->setLibelleCourt($classique ? 'Licence' : 'DU');
        $typeDiplome->setClassique($classique);

        $composante = new Composante();
        $composante->setLibelle('UFR Sciences');

        $formation = new Formation();
        $formation->setTypeDiplome($typeDiplome);
        $formation->setClassique($classique);
        $formation->setComposantePorteuse($composante);

        if ($withNiveaux) {
            $formation->setNiveauEntree(NiveauFormationEnum::NIVEAU_4);
            $formation->setNiveauSortie(NiveauFormationEnum::NIVEAU_6);
        }

        $parcours = new Parcours($formation);
        $parcours->setLibelle('Parcours Test');

        if ($withEmptyEc) {
            $semestre = new Semestre();
            $semestre->setNonDispense(false);
            $ue = new Ue();
            $ec = new ElementConstitutif();
            $fiche = new FicheMatiere();
            $ec->setFicheMatiere($fiche);
            $ue->addElementConstitutif($ec);
            $semestre->addUe($ue);

            $sp = new SemestreParcours($semestre, $parcours);
            $parcours->addSemestreParcour($sp);
        }

        $dpe = new DpeParcours();
        $dpe->setFormation($formation);
        $dpe->setParcours($parcours);

        return $dpe;
    }
}
