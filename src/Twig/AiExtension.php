<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Ai\LlmClient;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class AiExtension extends AbstractExtension
{
    private ?bool $configuredCache = null;

    public function __construct(
        private readonly LlmClient $llmClient,
    )
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ai_is_configured', $this->isAiConfigured(...)),
        ];
    }

    public function isAiConfigured(): bool
    {
        if ($this->configuredCache === null) {
            $this->configuredCache = $this->llmClient->isConfigured();
        }

        return $this->configuredCache;
    }
}
