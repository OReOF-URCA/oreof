<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification;

use App\Email\Vars\ChangeRfVariableProvider;
use App\Email\Vars\ContextVariableProvider;
use App\Email\Vars\DpeVariableProvider;
use App\Email\Vars\VariableProviderInterface;
use App\Entity\ChangeRf;
use App\Entity\DpeParcours;
use App\Entity\EmailTemplate;
use App\Entity\User;
use App\Enums\TypeModificationDpeEnum;
use App\Enums\TypeRfEnum;
use App\Service\DefaultEmailTemplateLoader;
use App\Service\EmailTemplateRenderer;
use App\Service\VariableRegistry;
use App\Workflow\WorkflowNotificationCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

final class EmailTemplateEnhancementsTest extends TestCase
{
    public function testRendererBaseLayoutAddsSignatureAndSupportsDisabling(): void
    {
        $twig = new Environment(new ArrayLoader([
            'mails/_signature_oreof.html.twig' => '<p>Cordialement,<br>Équipe ORéOF</p>',
        ]));
        $twig->addExtension(new SandboxExtension(new SecurityPolicy(['if'], ['escape', 'nl2br'], [], [], [])));

        $provider = new class () implements VariableProviderInterface {
            public function getNamespace(): string
            {
                return 'formation';
            }

            public function provide(array $context): array
            {
                return ['display' => 'Licence Info'];
            }

            public function describe(): array
            {
                return ['formation.display' => 'Formation'];
            }

            public function previewDefaults(): array
            {
                return ['display' => 'Licence Info'];
            }
        };

        $renderer = new EmailTemplateRenderer($twig, new VariableRegistry([$provider]));

        $tplWithLayout = (new EmailTemplate())
            ->setWorkflow('dpeParcours_valider_rf')
            ->setUseBaseLayout(true)
            ->setSubject('Sujet {{ formation.display }}')
            ->setBodyHtml('<p>Contenu</p>');

        $renderedWith = $renderer->render($tplWithLayout, mode: 'preview');
        self::assertStringContainsString('<p>Contenu</p>', $renderedWith['html']);
        self::assertStringContainsString('Équipe ORéOF', $renderedWith['html']);
        self::assertStringContainsString("--\nCordialement,\nÉquipe ORéOF", $renderedWith['text']);

        $tplWithLayout->setUseBaseLayout(false);
        $renderedWithout = $renderer->render($tplWithLayout, mode: 'preview');
        self::assertSame('<p>Contenu</p>', $renderedWithout['html']);
        self::assertSame('Contenu', $renderedWithout['text']);
    }

    public function testFindUnknownVariablesFlagsTyposAndIgnoresStringLiterals(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new SandboxExtension(new SecurityPolicy(['if'], ['escape'], [], [], [])));

        $provider = new class () implements VariableProviderInterface {
            public function getNamespace(): string
            {
                return 'formation';
            }

            public function provide(array $context): array
            {
                return ['display' => 'Licence'];
            }

            public function describe(): array
            {
                return ['formation.display' => 'Formation'];
            }

            public function previewDefaults(): array
            {
                return ['display' => 'Licence'];
            }
        };

        $renderer = new EmailTemplateRenderer($twig, new VariableRegistry([$provider]));

        $tpl = (new EmailTemplate())
            ->setWorkflow('dpeParcours_valider_rf')
            ->setSubject('Objet {{ formation.display }} {{ formaton.typo }}')
            ->setSubjects(['parcours' => 'Parcours {{ parcours.inexistant }}'])
            ->setBodyHtml('<p>{{ "contact.admin@univ.fr" }}</p>')
            ->setInAppTitle('Titre {{ context.inconnu }}');

        $warnings = $renderer->findUnknownVariables($tpl);
        $joined = implode(' | ', $warnings);

        self::assertStringContainsString('formaton.typo', $joined);
        self::assertStringContainsString('parcours.inexistant', $joined);
        self::assertStringContainsString('context.inconnu', $joined);
        self::assertStringNotContainsString('formation.display', $joined);
        self::assertStringNotContainsString('contact.admin', $joined);
    }

    public function testDefaultEmailTemplateLoaderExtractsProjectTemplate(): void
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn(dirname(__DIR__, 3));

        $workflow = $this->createMock(WorkflowInterface::class);
        $workflow->method('getName')->willReturn('changeRf');
        $def = new \Symfony\Component\Workflow\Definition(
            ['soumis_ses', 'valide'],
            [new Transition('valider_ses', ['soumis_ses'], ['valide'])]
        );
        $workflow->method('getDefinition')->willReturn($def);
        $workflow->method('getMetadataStore')->willReturn(new \Symfony\Component\Workflow\Metadata\InMemoryMetadataStore([], [
            'valider_ses' => ['label' => 'Valider SES'],
        ]));

        $registry = $this->createMock(Registry::class);
        $registry->method('all')->willReturn([$workflow]);
        $registry->method('get')->willReturn($workflow);

        $loader = new DefaultEmailTemplateLoader($kernel, new WorkflowNotificationCatalog($registry));
        $loaded = $loader->loadForKey('changeRf_valider_ses');

        self::assertStringContainsString('[ORéOF]', $loaded['subject']);
        self::assertStringContainsString('parcours.libelle', $loaded['subjectParcours']);
        self::assertStringContainsString('mails/workflow/', $loaded['source']);
        self::assertNotSame('', $loaded['bodyHtml']);
    }

    public function testNewVariableProvidersProvideExpectedValues(): void
    {
        $ancien = new User();
        $ancien->setNom('Durand');
        $ancien->setPrenom('Paul');

        $nouveau = new User();
        $nouveau->setNom('Martin');
        $nouveau->setPrenom('Claire');

        $actor = new User();
        $actor->setNom('Admin');
        $actor->setPrenom('Alice');

        $changeRf = (new ChangeRf())
            ->setTypeRf(TypeRfEnum::RF)
            ->setAncienResponsable($ancien)
            ->setNouveauResponsable($nouveau)
            ->setDateDemande(new \DateTime('2026-05-10'))
            ->setDatePriseFonction(new \DateTime('2026-09-01'))
            ->setCommentaire('Motif RF');

        $changeRfData = (new ChangeRfVariableProvider())->provide(['changeRf' => $changeRf]);
        self::assertSame('RF', $changeRfData['type']);
        self::assertSame('DURAND Paul', $changeRfData['ancienResponsable']);
        self::assertSame('MARTIN Claire', $changeRfData['nouveauResponsable']);
        self::assertSame('10/05/2026', $changeRfData['dateDemande']);
        self::assertSame('01/09/2026', $changeRfData['datePriseFonction']);
        self::assertSame('Motif RF', $changeRfData['commentaire']);

        $dpe = (new DpeParcours())
            ->setEtatValidation(['soumis_conseil' => 1])
            ->setEtatPublication(['publie' => 1])
            ->setVersion('2.1')
            ->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION);

        $dpeData = (new DpeVariableProvider())->provide(['dpeParcours' => $dpe]);
        self::assertSame('soumis_conseil', $dpeData['etatValidation']);
        self::assertSame('publie', $dpeData['etatPublication']);
        self::assertSame('2.1', $dpeData['version']);
        self::assertSame(TypeModificationDpeEnum::MODIFICATION->value, $dpeData['etatReconduction']);

        $contextData = (new ContextVariableProvider())->provide(['actor' => $actor]);
        self::assertSame('ADMIN Alice', $contextData['actor']);
    }
}
