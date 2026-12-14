<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/MyDomPdf.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 28/08/2023 15:54
 */

namespace App\Classes;

use App\Entity\Parcours;
use App\Service\Export\ExportBranding;
use App\Service\ProjectDirProvider;
use App\Utils\Tools;
use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Enumeration\EmulatedMediaType;
use Sensiolabs\GotenbergBundle\Exception\ClientException as GotenbergClientException;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Sensiolabs\GotenbergBundle\Processor\FileProcessor;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;

class MyGotenbergPdf
{
    protected array $options;
    private string $basePath;
    private readonly ExportBranding $branding;

    private array $paperSizes = [
        'A4' => [8.3, 11.7],
        'A3' => [11.7, 16.5],
        'A2' => [16.5, 23.4],
    ];

    public function __construct(
        private readonly GotenbergPdfInterface $gotenberg,
        KernelInterface $kernel,
        ?ExportBranding $branding = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $projectDir = $kernel->getProjectDir();
        $this->basePath = $projectDir . '/public';
        $this->branding = $branding ?? new ExportBranding(new ProjectDirProvider($projectDir));
    }

    public function render(string $template, array $context = [], string $name = 'fichier', array $options = []): Response
    {
        try {
            $result = $this->buildBuilder($template, $context, $name, $options)
                ->fileName($this->valideName($name))
                ->generate();
        } catch (GotenbergClientException|HttpClientExceptionInterface $e) {
            $this->logger?->warning('Échec de la génération PDF via Gotenberg.', [
                'template' => $template,
                'name' => $name,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw new ServiceUnavailableHttpException(
                30,
                'Le service de génération PDF (Gotenberg) est temporairement indisponible. Veuillez réessayer dans quelques instants.',
                $e
            );
        }

        $disposition = (array_key_exists('attachment', $this->options) && $this->options['attachment'] === false)
            ? HeaderUtils::DISPOSITION_INLINE
            : HeaderUtils::DISPOSITION_ATTACHMENT;
        $result->setDisposition($disposition);

        return $result->stream();
    }

    /**
     * @return HtmlPdfBuilder
     */
    private function buildBuilder(string $template, array $context, string $name, array $options): object
    {
        $resolver = new OptionsResolver();
        $this->configureOptions($resolver);
        $this->options = $resolver->resolve($options);

        $title = $this->resolveTitle($context);

        if ($this->options['withTemplate'] === true) {
            if (array_key_exists('composante', $context) && $context['composante'] !== null) {
                $this->options['composante'] = $context['composante'];
            }
        }

        [$width, $height] = $this->paperSizes[$this->options['paperSize']];

        $contentContext = array_merge($context, $this->options, [
            'oreofBranding' => $this->branding->getPalette(),
        ]);

        $builder = $this->gotenberg->html()
            ->content($template, $contentContext)
            ->header('pdf/header.html.twig', $this->getHeader($title, $context))
            ->footer('pdf/footer.html.twig', $this->getFooter($context))
            ->emulatedMediaType(EmulatedMediaType::Print)
            ->printBackground()
            ->paperSize($width, $height)
            ->margins(
                (float)$this->options['marginTop'],
                (float)$this->options['marginBottom'],
                (float)$this->options['marginLeft'],
                (float)$this->options['marginRight']
            )
        ;

        if ($this->options['landscape']) {
            $builder->landscape();
        }

        return $builder;
    }

    public function renderAndSave(string $template, string $dir, array $context = [], string $name = 'fichier', array $options = []): string
    {
        $validName = $this->valideName($name);

        try {
            $this->buildBuilder($template, $context, $name, $options)
                ->generate()
                ->processor(new FileProcessor(new Filesystem(), $dir))
                ->process();
        } catch (GotenbergClientException|HttpClientExceptionInterface $e) {
            $this->logger?->warning('Échec de la génération PDF (sauvegarde) via Gotenberg.', [
                'template' => $template,
                'name' => $name,
                'dir' => $dir,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw new ServiceUnavailableHttpException(
                30,
                'Le service de génération PDF (Gotenberg) est temporairement indisponible. Veuillez réessayer dans quelques instants.',
                $e
            );
        }

        return $validName;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'isRemoteEnabled' => true,
            'attachment' => true,
            'baseUrl' => $this->basePath,
            'withTemplate' => false,
            'official' => true,
            'campagne' => null,
            'kicker' => null,
            'final' => null,
            'landscape' => false,
            'paperSize' => 'A4',
            'composante' => null,
            'marginTop' => 1.3,
            'marginBottom' => 1.3,
            'marginLeft' => 0.8,
            'marginRight' => 0.8,
        ]);
        $resolver->setAllowedTypes('official', 'bool');
        $resolver->setAllowedTypes('kicker', ['null', 'string']);
        $resolver->setAllowedTypes('final', ['null', 'bool']);
        $resolver->setAllowedTypes('marginTop', ['float', 'int']);
        $resolver->setAllowedTypes('marginBottom', ['float', 'int']);
        $resolver->setAllowedTypes('marginLeft', ['float', 'int']);
        $resolver->setAllowedTypes('marginRight', ['float', 'int']);
    }

    private function valideName(string $name): string
    {
        if (!str_contains($name, '.pdf')) {
            $name .= '.pdf';
        }

        return Tools::FileName($name);
    }

    private function resolveTitle(array $context): string
    {
        if (array_key_exists('parcours', $context) && $context['parcours'] instanceof Parcours) {
            $parcours  = $context['parcours'];
            $formation = $parcours->getFormation();

            if (array_key_exists('titre', $context)) {
                return ($formation ? $formation->getDisplayLong() . ' &bull; ' : '')
                    . 'Parcours : ' . $parcours->getDisplay()
                    . ' &bull; ' . $context['titre'];
            }

            return ($formation ? $formation->getDisplayLong() . ' &bull; ' : '')
                . 'Parcours : ' . $parcours->getDisplay();
        }

        if (array_key_exists('titre', $context)) {
            return (string) $context['titre'];
        }

        return '';
    }

    private function resolveImagePath(?string $filename, string $fallback): string
    {
        if ($filename !== null && $filename !== '') {
            $candidates = [
                $this->basePath . '/uploads/plaquettes/' . $filename,
                $this->basePath . '/uploads/logos/' . $filename,
                $this->basePath . '/images/' . $filename,
            ];
            foreach ($candidates as $candidate) {
                if (is_file($candidate) && is_readable($candidate)) {
                    return $candidate;
                }
            }
        }

        if ($fallback === '') {
            return '';
        }

        return $this->basePath . '/images/' . $fallback;
    }

    private function resolveHeaderKicker(array $context, bool $isOfficial): string
    {
        if (is_string($this->options['kicker']) && trim($this->options['kicker']) !== '') {
            return trim($this->options['kicker']);
        }

        if (isset($context['kicker']) && is_string($context['kicker']) && trim($context['kicker']) !== '') {
            return trim($context['kicker']);
        }

        $campagne = $this->options['campagne'] ?? $context['campagne'] ?? null;
        $campagneLabel = null;
        if (is_string($campagne) && trim($campagne) !== '') {
            $campagneLabel = trim($campagne);
        } elseif (is_object($campagne) && method_exists($campagne, 'getLibelle')) {
            $libelle = $campagne->getLibelle();
            if (is_string($libelle) && trim($libelle) !== '') {
                $campagneLabel = trim($libelle);
            }
        }

        if ($isOfficial) {
            return $campagneLabel !== null
                ? $this->branding->getInstitutionShort() . ' • Campagne ' . $campagneLabel
                : $this->branding->getInstitutionName();
        }

        if ($campagneLabel !== null) {
            return ExportBranding::APP_NAME . ' • Campagne ' . $campagneLabel;
        }

        return ExportBranding::APP_NAME . ' • Offre de formation';
    }

    private function getHeader(string $titre = '', array $context = []): array
    {
        $isOfficial = (bool)($this->options['official'] || ($context['official'] ?? false));

        $logoComposanteContent = '';
        $logoComposanteUri = '';
        if (array_key_exists('composante', $context)
            && $context['composante'] !== null
            && method_exists($context['composante'], 'getLogo')
            && $context['composante']->getLogo() !== null
        ) {
            $logoPath = $this->resolveImagePath($context['composante']->getLogo(), '');
            if ($logoPath !== '' && is_file($logoPath) && is_readable($logoPath)) {
                $logoComposanteContent = $this->branding->encodeFileBase64($logoPath);
                $logoComposanteUri = $this->branding->encodeFileDataUri($logoPath);
            }
        }

        if ($this->options['withTemplate']) {
            $headerFile = (array_key_exists('composante', $context) && $context['composante'] !== null)
                ? $context['composante']->getHeaderPlaquette()
                : null;
            $imagePath = $this->resolveImagePath($headerFile, 'header.jpg');
            $imageContent = $this->branding->encodeFileBase64($imagePath);
        } else {
            $imageContent = $this->branding->getUniversityLogoBase64();
        }

        return [
            'baseUrl' => $this->basePath,
            'titre' => $titre,
            'kicker' => $this->resolveHeaderKicker($context, $isOfficial),
            'image' => $imageContent,
            'logoUrcaUri' => $this->branding->getUniversityLogoDataUri(),
            'logoOreofUri' => (!$this->options['withTemplate'] && !$isOfficial) ? $this->branding->getOreofLogoLightDataUri() : '',
            'logoComposante' => $logoComposanteContent,
            'logoComposanteUri' => $logoComposanteUri,
            'withTemplate' => $this->options['withTemplate'],
            'official' => $isOfficial,
            'institutionName' => $this->branding->getInstitutionName(),
            'institutionShort' => $this->branding->getInstitutionShort(),
            'branding' => $this->branding->getPalette(),
        ];
    }

    private function getFooter(array $context = []): array
    {
        $isOfficial = (bool)($this->options['official'] || ($context['official'] ?? false));
        $imageContent = '';
        $contacts = [];

        if ($this->options['withTemplate']) {
            $contacts = ($context['composante'] ?? null)?->getPlaquetteContacts() ?? [];
            $footerFile = (array_key_exists('composante', $context) && $context['composante'] !== null)
                ? $context['composante']->getFooterPlaquette()
                : null;
            $imagePath = $this->resolveImagePath($footerFile, 'vague_urca.jpg');
            $imageContent = $this->branding->encodeFileBase64($imagePath);
        }

        $isFinal = $this->options['final'] ?? ($context['final'] ?? false);

        return array_merge($this->options, [
            'image' => $imageContent,
            'contacts' => $contacts,
            'final' => (bool)$isFinal,
            'official' => $isOfficial,
            'oreofIconUri' => (!$this->options['withTemplate'] && !$isOfficial) ? $this->branding->getOreofIconDataUri() : '',
            'institutionName' => $this->branding->getInstitutionName(),
            'institutionShort' => $this->branding->getInstitutionShort(),
            'appName' => ExportBranding::APP_NAME,
            'branding' => $this->branding->getPalette(),
            'dateGeneration' => $context['dateGeneration'] ?? $context['date_generation'] ?? null,
        ]);
    }
}

