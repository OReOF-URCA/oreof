<?php

namespace App\Twig;

use App\Entity\CampagneCollecte;
use App\Enums\CampagneModuleEnum;
use App\Service\CampagneAccessibilityService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class CampagneAccessibilityExtension extends AbstractExtension
{
    public function __construct(
        private readonly CampagneAccessibilityService $accessibilityService
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_module_open', [$this, 'isModuleOpen']),
            new TwigFunction('can_edit_module', [$this, 'canEditModule']),
            new TwigFunction('is_timeline_open', [$this, 'isTimelineOpen']),
            new TwigFunction('can_edit_timeline', [$this, 'canEditTimeline']),
            new TwigFunction('module_status', [$this, 'getModuleStatus']),
            new TwigFunction('can_execute_transition', [$this, 'canExecuteTransition']),
            new TwigFunction('transition_disabled_reason', [$this, 'getTransitionDisabledReason']),
            new TwigFunction('should_hide_transition', [$this, 'shouldHideTransition']),
        ];
    }

    public function canExecuteTransition(string $transitionName, array $metadata = [], ?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->canExecuteTransition($transitionName, $metadata, $campagne);
    }

    public function getTransitionDisabledReason(string $transitionName, array $metadata = [], ?CampagneCollecte $campagne = null): ?string
    {
        return $this->accessibilityService->getTransitionDisabledReason($transitionName, $metadata, $campagne);
    }

    public function shouldHideTransition(string $transitionName, array $metadata = [], ?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->shouldHideTransition($transitionName, $metadata, $campagne);
    }

    public function isTimelineOpen(?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->isTimelineOpen($campagne);
    }

    public function canEditTimeline(?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->canUserEditTimeline($campagne);
    }

    public function isModuleOpen(string|CampagneModuleEnum $module, ?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->isModuleOpen($module, $campagne);
    }

    public function canEditModule(string|CampagneModuleEnum $module, ?CampagneCollecte $campagne = null): bool
    {
        return $this->accessibilityService->canUserEditModule($module, $campagne);
    }

    public function getModuleStatus(string|CampagneModuleEnum $module, ?CampagneCollecte $campagne = null): array
    {
        return $this->accessibilityService->getModuleStatus($module, $campagne);
    }
}
