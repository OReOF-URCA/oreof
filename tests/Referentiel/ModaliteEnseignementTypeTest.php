<?php

declare(strict_types=1);

namespace App\Tests\Referentiel;

use App\Entity\Referentiel;
use App\Entity\ReferentielValeur;
use App\Form\Type\ModaliteEnseignementType;
use App\Referentiel\ReferentielManager;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;

final class ModaliteEnseignementTypeTest extends TypeTestCase
{
    private ReferentielManager $referentielManager;

    protected function setUp(): void
    {
        $this->referentielManager = $this->createMock(ReferentielManager::class);
        parent::setUp();
    }

    protected function getExtensions(): array
    {
        $type = new ModaliteEnseignementType($this->referentielManager);

        return [
            new PreloadedExtension([$type], []),
        ];
    }

    public function testActiveChoicesAreProvidedAndSubmitted(): void
    {
        $this->referentielManager->method('choices')
            ->with('modalite_enseignement')
            ->willReturn([
                '0' => 'Présentielle',
                '1' => 'Hybride',
                '2' => 'Distancielle',
                'classe_virtuelle' => 'Classe virtuelle',
            ]);

        $form = $this->factory->create(ModaliteEnseignementType::class);
        $form->submit('classe_virtuelle');

        self::assertTrue($form->isSynchronized());
        self::assertSame('classe_virtuelle', $form->getData());
    }

    public function testInactiveChoiceIsIncludedWhenAlreadySetOnData(): void
    {
        $this->referentielManager->method('choices')
            ->with('modalite_enseignement')
            ->willReturn([
                '0' => 'Présentielle',
            ]);

        $this->referentielManager->method('label')
            ->with('modalite_enseignement', 'ancienne_modalite')
            ->willReturn('Ancienne modalité (désactivée)');

        $form = $this->factory->create(ModaliteEnseignementType::class, null, [
            'data' => 'ancienne_modalite',
        ]);

        $choices = $form->getConfig()->getOption('choices');
        self::assertArrayHasKey('Ancienne modalité (désactivée)', $choices);
        self::assertSame('ancienne_modalite', $choices['Ancienne modalité (désactivée)']);
    }

    public function testNonDefiniChoicesAreExcludedAndPlaceholderIsConfigured(): void
    {
        $this->referentielManager->method('choices')
            ->with('modalite_enseignement')
            ->willReturn([
                '99' => 'Choisissez une modalité d\'enseignement',
                'non_defini' => 'Non défini',
                '0' => 'Présentielle',
                '1' => 'Hybride',
            ]);

        $form = $this->factory->create(ModaliteEnseignementType::class, null, [
            'data' => '99',
        ]);

        $choices = $form->getConfig()->getOption('choices');
        self::assertNotContains('99', $choices);
        self::assertNotContains('non_defini', $choices);
        self::assertSame('Choisissez une modalité d\'enseignement', $form->getConfig()->getOption('placeholder'));
    }

    public function testFallbackEnumChoicesExcludeNonDefini(): void
    {
        $this->referentielManager->method('choices')
            ->with('modalite_enseignement')
            ->willReturn([]);

        $form = $this->factory->create(ModaliteEnseignementType::class);
        $choices = $form->getConfig()->getOption('choices');

        self::assertNotContains('99', $choices);
        self::assertContains('0', $choices);
        self::assertContains('1', $choices);
        self::assertContains('2', $choices);
    }
}
