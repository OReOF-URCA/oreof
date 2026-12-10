<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Parcours;

use App\Classes\LdapImporter;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Enums\ModaliteEnseignementEnum;
use App\Repository\ComposanteRepository;
use App\Repository\ProfilRepository;
use App\Repository\RythmeFormationRepository;
use App\Repository\UserRepository;
use App\Repository\VilleRepository;
use App\Service\Parcours\ParcoursFieldUpdater;
use App\Service\Parcours\ParcoursTabCompletionChecker;
use App\TypeDiplome\TypeDiplomeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class ParcoursTabDescriptifTest extends TestCase
{
    public function testDefaultAndUndefinedModalitesEnseignementFailDescriptifValidation(): void
    {
        $checker = $this->createChecker();

        // Default Parcours has ModaliteEnseignementEnum::NON_DEFINI (99)
        $parcours = $this->createParcours();
        $issues = $checker->getTabIssues($parcours, 'descriptif');
        self::assertCount(1, $issues);
        self::assertSame('parcours_step2[modalitesEnseignement]', $issues[0]->field);
        self::assertFalse($checker->isTabComplete($parcours, 'descriptif'));

        foreach ([null, '', '  ', '99', 'non_defini'] as $invalidValue) {
            $parcours->setModalitesEnseignementValue($invalidValue);
            $issues = $checker->getTabIssues($parcours, 'descriptif');
            self::assertCount(1, $issues, sprintf('Expected failure for value %s', var_export($invalidValue, true)));
            self::assertSame('parcours_step2[modalitesEnseignement]', $issues[0]->field);
        }
    }

    private function createChecker(): ParcoursTabCompletionChecker
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturn(false);

        return new ParcoursTabCompletionChecker(new TypeDiplomeResolver($container));
    }

    private function createParcours(): Parcours
    {
        $typeDiplome = (new TypeDiplome())
            ->setLibelleCourt('LIC')
            ->setHasStage(false)
            ->setHasProjet(false)
            ->setHasMemoire(false)
            ->setHasSituationPro(false);

        $formation = (new Formation(null))->setTypeDiplome($typeDiplome);

        $parcours = new Parcours();
        $formation->addParcour($parcours);

        return $parcours;
    }

    public function testDefinedLegacyAndCustomModalitesEnseignementPassDescriptifValidation(): void
    {
        $checker = $this->createChecker();
        $parcours = $this->createParcours();

        foreach (['0', '1', '2', 'classe_virtuelle'] as $validValue) {
            $parcours->setModalitesEnseignementValue($validValue);
            $issues = $checker->getTabIssues($parcours, 'descriptif');
            self::assertEmpty($issues, sprintf('Expected pass for value %s', $validValue));
            self::assertTrue($checker->isTabComplete($parcours, 'descriptif'));
        }

        $parcours->setModalitesEnseignement(ModaliteEnseignementEnum::PRESENTIELLE);
        self::assertEmpty($checker->getTabIssues($parcours, 'descriptif'));
    }

    public function testFieldUpdaterNormalizesUndefinedModalitesToNull(): void
    {
        $updater = new ParcoursFieldUpdater(
            $this->createStub(UserRepository::class),
            $this->createStub(VilleRepository::class),
            $this->createStub(RythmeFormationRepository::class),
            $this->createStub(ComposanteRepository::class),
            $this->createStub(LdapImporter::class),
            $this->createStub(ProfilRepository::class),
            $this->createStub(EventDispatcherInterface::class),
        );

        $parcours = $this->createParcours();

        $updater->applyForTab($parcours, 'descriptif', 'parcours_step2[modalitesEnseignement]', '0');
        self::assertSame('0', $parcours->getModalitesEnseignementValue());

        $updater->applyForTab($parcours, 'descriptif', 'parcours_step2[modalitesEnseignement]', '99');
        self::assertNull($parcours->getModalitesEnseignementValue());

        $updater->applyForTab($parcours, 'descriptif', 'parcours_step2[modalitesEnseignement]', '');
        self::assertNull($parcours->getModalitesEnseignementValue());

        $updater->applyForTab($parcours, 'descriptif', 'parcours_step2[modalitesEnseignement]', 'classe_virtuelle');
        self::assertSame('classe_virtuelle', $parcours->getModalitesEnseignementValue());
    }
}
