<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Entity\Parcours;
use App\Entity\TypeDiplome;
use App\Form\Extension\FormTypeExtension;
use App\Form\ParcoursStep2Type;
use App\Form\Type\ModaliteEnseignementType;
use App\Referentiel\ReferentielManager;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Validation;

final class ParcoursStep2TypeTest extends TypeTestCase
{
    public function testBooleanFieldsStayUncheckedWhenNullInEntityEvenIfEnabledOnTypeDiplome(): void
    {
        $typeDiplome = (new TypeDiplome())
            ->setHasStage(true)
            ->setHasProjet(true)
            ->setHasMemoire(true)
            ->setHasSituationPro(true);

        $parcours = new Parcours();

        $form = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);

        foreach (['hasStage', 'hasProjet', 'hasMemoire', 'hasSituationPro'] as $fieldName) {
            self::assertNull($form->get($fieldName)->getData(), $fieldName . ' data should be null');

            $view = $form->get($fieldName)->createView();
            self::assertCount(2, $view->children);
            foreach ($view->children as $choiceView) {
                self::assertFalse(
                    $choiceView->vars['checked'],
                    sprintf('%s option "%s" should not be checked when value is null', $fieldName, (string)$choiceView->vars['label']),
                );
            }
        }
    }

    public function testBooleanFieldsReflectFalseValueEvenIfEnabledOnTypeDiplome(): void
    {
        $typeDiplome = (new TypeDiplome())
            ->setHasStage(true)
            ->setHasProjet(true)
            ->setHasMemoire(true)
            ->setHasSituationPro(true);

        $parcours = (new Parcours())
            ->setHasStage(false)
            ->setHasProjet(false)
            ->setHasMemoire(false)
            ->setHasSituationPro(false);

        $form = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);

        foreach (['hasStage', 'hasProjet', 'hasMemoire', 'hasSituationPro'] as $fieldName) {
            self::assertFalse($form->get($fieldName)->getData(), $fieldName . ' data should be false');

            $view = $form->get($fieldName)->createView();
            $checkedByValue = [];
            foreach ($view->children as $choiceView) {
                $checkedByValue[(string)$choiceView->vars['value']] = $choiceView->vars['checked'];
            }

            self::assertSame(['1' => false, '0' => true], $checkedByValue, $fieldName . ' should have "Non" checked');
        }
    }

    public function testBooleanFieldsReflectTrueValue(): void
    {
        $typeDiplome = (new TypeDiplome())
            ->setHasStage(true)
            ->setHasProjet(true)
            ->setHasMemoire(true)
            ->setHasSituationPro(true);

        $parcours = (new Parcours())
            ->setHasStage(true)
            ->setHasProjet(true)
            ->setHasMemoire(true)
            ->setHasSituationPro(true);

        $form = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);

        foreach (['hasStage', 'hasProjet', 'hasMemoire', 'hasSituationPro'] as $fieldName) {
            self::assertTrue($form->get($fieldName)->getData(), $fieldName . ' data should be true');

            $view = $form->get($fieldName)->createView();
            $checkedByValue = [];
            foreach ($view->children as $choiceView) {
                $checkedByValue[(string)$choiceView->vars['value']] = $choiceView->vars['checked'];
            }

            self::assertSame(['1' => true, '0' => false], $checkedByValue, $fieldName . ' should have "Oui" checked');
        }
    }

    public function testSubmitAcceptsNullAndBooleanValues(): void
    {
        $typeDiplome = (new TypeDiplome())
            ->setHasStage(true)
            ->setHasProjet(true)
            ->setHasMemoire(true)
            ->setHasSituationPro(true);

        $parcours = new Parcours();
        $form = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);

        $form->submit([
            'hasStage' => '1',
            'hasProjet' => '0',
            'hasMemoire' => '',
            'hasSituationPro' => '',
            'nbHeuresProjet' => '',
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($parcours->isHasStage());
        self::assertFalse($parcours->isHasProjet());
        self::assertNull($parcours->isHasMemoire());
        self::assertNull($parcours->isHasSituationPro());
        self::assertNull($parcours->getNbHeuresProjet());
    }

    public function testModalitesEnseignementIsRequiredAndNormalizesNonDefiniToNull(): void
    {
        $typeDiplome = new TypeDiplome();
        $parcours = new Parcours(); // defaults to ModaliteEnseignementEnum::NON_DEFINI (99)

        $form = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);

        $field = $form->get('modalitesEnseignement');
        self::assertTrue($field->getConfig()->getOption('required'));
        self::assertNull($field->getData());
        self::assertSame('', $field->createView()->vars['value']);

        $form->submit([
            'modalitesEnseignement' => '',
        ]);
        self::assertTrue($form->isSynchronized());
        self::assertNull($parcours->getModalitesEnseignementValue());

        $form2 = $this->factory->create(ParcoursStep2Type::class, $parcours, [
            'typeDiplome' => $typeDiplome,
        ]);
        $form2->submit([
            'modalitesEnseignement' => '0',
        ]);
        self::assertTrue($form2->isSynchronized());
        self::assertSame('0', $parcours->getModalitesEnseignementValue());
    }

    protected function getExtensions(): array
    {
        $referentielManager = $this->createStub(ReferentielManager::class);
        $referentielManager->method('choices')->willReturn([
            '99' => 'Choisissez une modalité d\'enseignement',
            '0' => 'Présentielle',
            '1' => 'Hybride',
            '2' => 'Distancielle',
        ]);
        $referentielManager->method('label')->willReturn(null);

        return [
            new PreloadedExtension([
                new ModaliteEnseignementType($referentielManager),
            ], [
                FormType::class => [new FormTypeExtension()],
            ]),
            new ValidatorExtension(Validation::createValidator()),
        ];
    }
}
