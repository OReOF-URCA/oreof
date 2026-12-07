<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\DpeParcours;
use App\Security\Voter\DpeWorkflowOperationVoter;
use Dannebicque\WorkflowOperationsBundle\Model\OperationAuthorizationSubject;
use Dannebicque\WorkflowOperationsBundle\Model\OperationContext;
use Dannebicque\WorkflowOperationsBundle\Model\WorkflowOperation;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class DpeWorkflowOperationVoterTest extends TestCase
{
    private Security&MockObject $security;
    private DpeWorkflowOperationVoter $voter;

    protected function setUp(): void
    {
        $this->security = $this->createMock(Security::class);
        $this->voter = new DpeWorkflowOperationVoter($this->security);
    }

    public function testSupportsOnlyDpeWorkflowsAndAttribute(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $dpe = new DpeParcours();

        $validAdmin = $this->createSubject($dpe, 'valider_cfvu', 'dpeParcours');
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->voter->vote($token, $validAdmin, ['OTHER_ATTR'])
        );

        $wrongWorkflow = $this->createSubject($dpe, 'rouvrir', 'fiche');
        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->voter->vote($token, $wrongWorkflow, [DpeWorkflowOperationVoter::APPLY])
        );

        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->voter->vote($token, new \stdClass(), [DpeWorkflowOperationVoter::APPLY])
        );
    }

    public function testPublicationWorkflowRequiresAdminRole(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $dpe = new DpeParcours();
        $subject = $this->createSubject($dpe, 'publier_offre', 'dpeParcoursPublication');

        $this->security
            ->method('isGranted')
            ->willReturnCallback(static fn(string $attribute): bool => 'MANAGE' === $attribute);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote($token, $subject, [DpeWorkflowOperationVoter::APPLY])
        );
    }

    public function testPublicationWorkflowGrantsAdminRole(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $dpe = new DpeParcours();
        $subject = $this->createSubject($dpe, 'publier_maquettes', 'dpeParcoursPublication');

        $this->security
            ->method('isGranted')
            ->willReturnCallback(static fn(string $attribute): bool => 'ROLE_ADMIN' === $attribute);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->voter->vote($token, $subject, [DpeWorkflowOperationVoter::APPLY])
        );
    }

    public function testAdministrativeWorkflowAllowsAdminOrScopedManage(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $dpe = new DpeParcours();
        $subject = $this->createSubject($dpe, 'soumettre_dpe_composante', 'dpeParcours');

        $this->security
            ->method('isGranted')
            ->willReturnCallback(static function (string $attribute, mixed $ctx): bool {
                return 'MANAGE' === $attribute
                    && is_array($ctx)
                    && ($ctx['route'] ?? null) === 'app_parcours';
            });

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->voter->vote($token, $subject, [DpeWorkflowOperationVoter::APPLY])
        );
    }

    public function testAdministrativeWorkflowDeniesWithoutAdminOrManage(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $dpe = new DpeParcours();
        $subject = $this->createSubject($dpe, 'soumettre_dpe_composante', 'dpeParcours');

        $this->security->method('isGranted')->willReturn(false);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->voter->vote($token, $subject, [DpeWorkflowOperationVoter::APPLY])
        );
    }

    private function createSubject(
        DpeParcours $dpe,
        string      $transitionName,
        string      $workflowName,
    ): OperationAuthorizationSubject
    {
        return new OperationAuthorizationSubject(
            $dpe,
            new WorkflowOperation($workflowName, $transitionName),
            OperationContext::empty(),
        );
    }
}
