<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataTable;

use App\DataTable\UserValidationAttenteDataTable;
use App\Entity\Composante;
use App\Entity\User;
use App\Entity\UserProfil;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Pentiminax\UX\DataTables\DataTableRequest\Columns;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class UserValidationAttenteDataTableTest extends TestCase
{
    public function testRoleAdminSeesAllPendingRequestsIncludingNonValidatedDpe(): void
    {
        $admin = $this->createUserWithComposante(10);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($admin);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $attribute): bool => $attribute === 'ROLE_ADMIN');

        $table = new UserValidationAttenteDataTable($security);
        $qb = $this->createQueryBuilder();
        $request = new DataTableRequest(draw: 1, columns: new Columns([]));

        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        self::assertStringContainsString('e.isEnable = :isEnable', $dql);
        self::assertStringContainsString('e.dateDemande IS NOT NULL', $dql);
        self::assertStringContainsString('e.isDeleted = :isDeleted', $dql);
        self::assertStringContainsString('e.isValideAdministration = :isValideAdmin', $dql);
        self::assertStringNotContainsString('composanteDemande', $dql);
        self::assertStringNotContainsString('isValidDpe', $dql);
        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertFalse($qb->getParameter('isEnable')?->getValue());
        self::assertFalse($qb->getParameter('isDeleted')?->getValue());
        self::assertFalse($qb->getParameter('isValideAdmin')?->getValue());
    }

    private function createUserWithComposante(int $composanteId): User
    {
        $composante = new Composante();
        $ref = new \ReflectionProperty(Composante::class, 'id');
        $ref->setValue($composante, $composanteId);

        $userProfil = (new UserProfil())->setComposante($composante);
        $user = new User();
        $user->addUserProfil($userProfil);

        return $user;
    }

    private function createQueryBuilder(): QueryBuilder
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $qb->select('e')->from(User::class, 'e');

        return $qb;
    }

    public function testDpeUserOnlySeesRequestsForTheirComposantes(): void
    {
        $dpeUser = $this->createUserWithComposante(42);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($dpeUser);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $attribute): bool => $attribute === 'MANAGE');

        $table = new UserValidationAttenteDataTable($security);
        $qb = $this->createQueryBuilder();
        $request = new DataTableRequest(draw: 1, columns: new Columns([]));

        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        self::assertStringContainsString('IDENTITY(e.composanteDemande) IN (:composanteIds)', $dql);
        self::assertSame([42], $qb->getParameter('composanteIds')?->getValue());
        self::assertStringNotContainsString('isValideAdministration', $dql);
    }

    public function testDpeUserWithoutComposanteSeesNothing(): void
    {
        $dpeUser = new User();

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($dpeUser);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $attribute): bool => $attribute === 'MANAGE');

        $table = new UserValidationAttenteDataTable($security);
        $qb = $this->createQueryBuilder();
        $request = new DataTableRequest(draw: 1, columns: new Columns([]));

        $method = new \ReflectionMethod($table, 'customizeQueryBuilder');
        $method->invoke($table, $qb, $request);

        $dql = $qb->getDQL();
        self::assertStringContainsString('1 = 0', $dql);
    }
}
