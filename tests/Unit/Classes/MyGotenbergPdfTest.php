<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classes;

use App\Classes\MyGotenbergPdf;
use App\Entity\Composante;
use App\Entity\Etablissement;
use App\Repository\EtablissementRepository;
use App\Service\Export\ExportBranding;
use App\Service\ProjectDirProvider;
use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Enumeration\EmulatedMediaType;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class MyGotenbergPdfTest extends TestCase
{
    private string $projectDir;
    private Environment $twig;

    public function testStandardPdfProfileInjectsDualLogosAndRendersHeaderFooterUnderStrictTwig(): void
    {
        $builder = $this->createRecordingBuilder();
        $pdf = $this->createPdfService($builder);

        $response = $pdf->render(
            'pdf/commentaires.html.twig',
            [
                'titre' => 'Liste des commentaires',
                'campagne' => '2027-2028',
            ],
            'commentaires',
            ['official' => false, 'final' => true],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('pdf/header.html.twig', $builder->headerTemplate);
        self::assertSame('pdf/footer.html.twig', $builder->footerTemplate);

        self::assertFalse($builder->headerContext['official']);
        self::assertFalse($builder->headerContext['withTemplate']);
        self::assertNotEmpty($builder->headerContext['logoUrcaUri']);
        self::assertNotEmpty($builder->headerContext['logoOreofUri']);
        self::assertSame('ORéOF • Campagne 2027-2028', $builder->headerContext['kicker']);
        self::assertNotEmpty($builder->footerContext['oreofIconUri']);
        self::assertTrue($builder->footerContext['final']);
        self::assertArrayHasKey('oreofBranding', $builder->contentContext);

        // Rendu réel des fragments header / footer / bandeau avec strict_variables = true
        $renderedHeader = $this->twig->render($builder->headerTemplate, $builder->headerContext);
        self::assertStringContainsString('class="logo-urca"', $renderedHeader);
        self::assertStringContainsString('class="logo-oreof"', $renderedHeader);
        self::assertLessThan(
            strpos($renderedHeader, 'class="logo-oreof"'),
            strpos($renderedHeader, 'class="logo-urca"')
        );

        $renderedFooter = $this->twig->render($builder->footerTemplate, $builder->footerContext);
        self::assertStringContainsString('ORéOF', $renderedFooter);
        self::assertStringContainsString('Document validé', $renderedFooter);

        $renderedBanner = $this->twig->render('pdf/_partials/_doc_banner.html.twig', [
            'kicker' => 'Synthèse',
            'title' => 'Titre document',
            'subtitle' => 'Sous-titre',
            'badge_label' => 'Validé',
            'badge_tone' => 'success',
        ]);
        self::assertStringContainsString('oreof-banner', $renderedBanner);
        self::assertStringContainsString('badge-success', $renderedBanner);
    }

    private function createRecordingBuilder(): object
    {
        $result = $this->createStub(GotenbergFileResult::class);
        $result->method('stream')->willReturn(new StreamedResponse(static fn() => null, 200));

        return new class ($result) implements BuilderInterface {
            public string $contentTemplate = '';
            /** @var array<string, mixed> */
            public array $contentContext = [];
            public string $headerTemplate = '';
            /** @var array<string, mixed> */
            public array $headerContext = [];
            public string $footerTemplate = '';
            /** @var array<string, mixed> */
            public array $footerContext = [];

            public function __construct(private readonly GotenbergFileResult $result)
            {
            }

            /** @param array<string, mixed> $context */
            public function content(string $template, array $context = []): self
            {
                $this->contentTemplate = $template;
                $this->contentContext = $context;
                return $this;
            }

            /** @param array<string, mixed> $context */
            public function header(string $template, array $context = []): self
            {
                $this->headerTemplate = $template;
                $this->headerContext = $context;
                return $this;
            }

            /** @param array<string, mixed> $context */
            public function footer(string $template, array $context = []): self
            {
                $this->footerTemplate = $template;
                $this->footerContext = $context;
                return $this;
            }

            public function emulatedMediaType(EmulatedMediaType $mediaType): self
            {
                return $this;
            }

            public function printBackground(): self
            {
                return $this;
            }

            public function paperSize(float $width, float $height): self
            {
                return $this;
            }

            public function margins(float $top, float $bottom, float $left, float $right): self
            {
                return $this;
            }

            public function landscape(): self
            {
                return $this;
            }

            public function fileName(string $fileName): self
            {
                return $this;
            }

            public function generate(): GotenbergFileResult
            {
                return $this->result;
            }
        };
    }

    private function createPdfService(object $builder, ?ExportBranding $branding = null): MyGotenbergPdf
    {
        $gotenberg = $this->createStub(GotenbergPdfInterface::class);
        $gotenberg->method('html')->willReturn($builder);

        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->projectDir);

        return new MyGotenbergPdf(
            $gotenberg,
            $kernel,
            $branding ?? new ExportBranding(new ProjectDirProvider($this->projectDir)),
        );
    }

    public function testOfficialPdfProfileIsDefaultAndOmitsOreofLogoAndBranding(): void
    {
        $builder = $this->createRecordingBuilder();
        $pdf = $this->createPdfService($builder);

        $pdf->render(
            'pdf/commentaires.html.twig',
            ['titre' => 'Document officiel CFVU'],
            'officiel',
            ['campagne' => '2027-2028'],
        );

        self::assertTrue($builder->headerContext['official']);
        self::assertSame('', $builder->headerContext['logoOreofUri']);
        self::assertSame('', $builder->footerContext['oreofIconUri']);
        self::assertSame('URCA • Campagne 2027-2028', $builder->headerContext['kicker']);

        $renderedHeader = $this->twig->render($builder->headerTemplate, $builder->headerContext);
        self::assertStringContainsString('class="logo-urca"', $renderedHeader);
        self::assertStringNotContainsString('class="logo-oreof"', $renderedHeader);

        $renderedFooter = $this->twig->render($builder->footerTemplate, $builder->footerContext);
        self::assertStringContainsString(ExportBranding::INSTITUTION_NAME, $renderedFooter);
        self::assertStringNotContainsString('class="footer-icon"', $renderedFooter);
        self::assertStringContainsString('Provisoire non validé', $renderedFooter);
    }

    public function testPlaquetteTemplateProfilePreservesCustomTemplateAndAddsDiscreetFooterMention(): void
    {
        $builder = $this->createRecordingBuilder();
        $pdf = $this->createPdfService($builder);
        $composante = new Composante();

        $pdf->render(
            'pdf/formation_plaquette.html.twig',
            ['titre' => 'Plaquette', 'composante' => $composante],
            'plaquette',
            ['withTemplate' => true],
        );

        self::assertTrue($builder->headerContext['withTemplate']);
        self::assertSame('', $builder->headerContext['logoOreofUri']);
        self::assertSame('', $builder->footerContext['oreofIconUri']);

        $renderedHeader = $this->twig->render($builder->headerTemplate, $builder->headerContext);
        self::assertStringContainsString('class="logo-urca"', $renderedHeader);
        self::assertStringNotContainsString('class="logo-oreof"', $renderedHeader);

        $renderedFooter = $this->twig->render($builder->footerTemplate, $builder->footerContext);
        self::assertStringContainsString('id="class_vague"', $renderedFooter);
        self::assertStringContainsString('Édité via ORéOF', $renderedFooter);
    }

    public function testCustomEtablissementBrandingPropagatesToPdfHeaderAndFooter(): void
    {
        $etablissement = (new Etablissement())
            ->setLibelle('Université Exemple')
            ->setSigle('UEX')
            ->setCouleurPrimaire('#112233')
            ->setCouleurAccent('#445566');

        $repo = $this->createStub(EtablissementRepository::class);
        $repo->method('findOneBy')->willReturn($etablissement);

        $branding = new ExportBranding(new ProjectDirProvider($this->projectDir), $repo);
        $builder = $this->createRecordingBuilder();
        $pdf = $this->createPdfService($builder, $branding);

        $pdf->render(
            'pdf/commentaires.html.twig',
            ['titre' => 'Arrêté CFVU'],
            'arrete',
            ['campagne' => '2027-2028', 'official' => false],
        );

        self::assertSame('ORéOF • Campagne 2027-2028', $builder->headerContext['kicker']);
        self::assertSame('Université Exemple', $builder->headerContext['institutionName']);
        self::assertSame('UEX', $builder->headerContext['institutionShort']);
        self::assertSame('#112233', $builder->contentContext['oreofBranding']['primary']);
        self::assertSame('#3C4A58', $builder->contentContext['oreofBranding']['primaryUi']);
        self::assertSame('#445566', $builder->contentContext['oreofBranding']['accent']);

        $renderedHeader = $this->twig->render($builder->headerTemplate, $builder->headerContext);
        self::assertStringContainsString('alt="Université Exemple"', $renderedHeader);
        self::assertStringContainsString('#112233', $renderedHeader);
        self::assertStringContainsString('#445566', $renderedHeader);

        $renderedFooter = $this->twig->render($builder->footerTemplate, $builder->footerContext);
        self::assertStringContainsString('ORéOF', $renderedFooter);
        self::assertStringContainsString('UEX', $renderedFooter);
        self::assertStringContainsString('#112233', $renderedFooter);
        self::assertStringContainsString('#445566', $renderedFooter);
    }

    public function testRenderThrowsServiceUnavailableWhenGotenbergFails(): void
    {
        $builder = new class implements BuilderInterface {
            public function content(string $template, array $context = []): self
            {
                return $this;
            }

            public function header(string $template, array $context = []): self
            {
                return $this;
            }

            public function footer(string $template, array $context = []): self
            {
                return $this;
            }

            public function emulatedMediaType(EmulatedMediaType $mediaType): self
            {
                return $this;
            }

            public function printBackground(): self
            {
                return $this;
            }

            public function paperSize(float $width, float $height): self
            {
                return $this;
            }

            public function margins(float $top, float $bottom, float $left, float $right): self
            {
                return $this;
            }

            public function landscape(): self
            {
                return $this;
            }

            public function fileName(string $fileName): self
            {
                return $this;
            }

            public function generate(): GotenbergFileResult
            {
                throw new \Sensiolabs\GotenbergBundle\Exception\ClientException('Gotenberg 503');
            }
        };

        $gotenberg = $this->createStub(GotenbergPdfInterface::class);
        $gotenberg->method('html')->willReturn($builder);

        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->projectDir);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $pdf = new MyGotenbergPdf(
            $gotenberg,
            $kernel,
            new ExportBranding(new ProjectDirProvider($this->projectDir)),
            $logger,
        );

        $this->expectException(\Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException::class);
        $pdf->render('pdf/commentaires.html.twig', ['titre' => 'Test'], 'test');
    }

    public function testRenderForcesAttachmentDispositionByDefaultAndInlineWhenRequested(): void
    {
        $dispositions = [];
        $makeBuilder = function () use (&$dispositions): BuilderInterface {
            $result = $this->createStub(GotenbergFileResult::class);
            $result->method('setDisposition')->willReturnCallback(function (string $disposition) use (&$dispositions, $result): GotenbergFileResult {
                $dispositions[] = $disposition;

                return $result;
            });
            $result->method('stream')->willReturn(new StreamedResponse(static fn() => null, 200));

            return new class ($result) implements BuilderInterface {
                public function __construct(private readonly GotenbergFileResult $result)
                {
                }

                public function content(string $template, array $context = []): self
                {
                    return $this;
                }

                public function header(string $template, array $context = []): self
                {
                    return $this;
                }

                public function footer(string $template, array $context = []): self
                {
                    return $this;
                }

                public function emulatedMediaType(EmulatedMediaType $mediaType): self
                {
                    return $this;
                }

                public function printBackground(): self
                {
                    return $this;
                }

                public function paperSize(float $width, float $height): self
                {
                    return $this;
                }

                public function margins(float $top, float $bottom, float $left, float $right): self
                {
                    return $this;
                }

                public function landscape(): self
                {
                    return $this;
                }

                public function fileName(string $fileName): self
                {
                    return $this;
                }

                public function generate(): GotenbergFileResult
                {
                    return $this->result;
                }
            };
        };

        $this->createPdfService($makeBuilder())->render('pdf/commentaires.html.twig', ['titre' => 'Test'], 'test');
        $this->createPdfService($makeBuilder())->render('pdf/commentaires.html.twig', ['titre' => 'Test'], 'test', ['attachment' => false]);

        self::assertSame([HeaderUtils::DISPOSITION_ATTACHMENT, HeaderUtils::DISPOSITION_INLINE], $dispositions);
    }

    protected function setUp(): void
    {
        $this->projectDir = dirname(__DIR__, 3);
        $this->twig = new Environment(new FilesystemLoader($this->projectDir . '/templates'), [
            'strict_variables' => true,
        ]);
    }
}
