<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\User;

use App\Classes\Mailer;
use App\Entity\Etablissement;
use App\Entity\User;
use App\Repository\EtablissementRepository;
use App\Repository\UserRepository;
use App\Service\User\InlineUserCreator;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class InlineUserCreatorTest extends TestCase
{
    public function testGetEstablishmentDomainFallsBackToDefaultWhenMissing(): void
    {
        $etabRepo = $this->createStub(EtablissementRepository::class);
        $etabRepo->method('findOneBy')->willReturn(null);

        $service = $this->createService($etabRepo);

        self::assertSame('@univ-reims.fr', $service->getEstablishmentDomain());
        self::assertTrue($service->isEstablishmentEmail('Jean.Dupont@UNIV-REIMS.FR'));
        self::assertFalse($service->isEstablishmentEmail('jean.dupont@fake-univ-reims.fr'));
        self::assertFalse($service->isEstablishmentEmail('jean.dupont@gmail.com'));
        self::assertFalse($service->isEstablishmentEmail('not-an-email'));
    }

    private function createService(EtablissementRepository $etabRepo): InlineUserCreator
    {
        return new InlineUserCreator(
            $etabRepo,
            $this->createStubUserRepository(null),
            $this->createStub(UserPasswordHasherInterface::class),
            $this->createStub(Mailer::class),
        );
    }

    private function createStubUserRepository(?User $existingUser): UserRepository
    {
        $query = $this->createStub(Query::class);
        $query->method('getOneOrNullResult')->willReturn($existingUser);

        $qb = $this->createStub(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('createQueryBuilder')->willReturn($qb);

        return $userRepo;
    }

    public function testIsEstablishmentEmailUsesConfiguredDomain(): void
    {
        $etablissement = (new Etablissement())->setDomaine('partenaire.fr');

        $etabRepo = $this->createStub(EtablissementRepository::class);
        $etabRepo->method('findOneBy')->willReturn($etablissement);

        $service = $this->createService($etabRepo);

        self::assertSame('@partenaire.fr', $service->getEstablishmentDomain());
        self::assertTrue($service->isEstablishmentEmail('alice@partenaire.fr'));
        self::assertFalse($service->isEstablishmentEmail('alice@univ-reims.fr'));
    }

    public function testDeduceNameFromEmailHandlesCommonPatterns(): void
    {
        $service = $this->createService($this->createStub(EtablissementRepository::class));

        self::assertSame(
            ['nom' => 'DUPONT', 'prenom' => 'Jean'],
            $service->deduceNameFromEmail('jean.dupont@gmail.com')
        );

        self::assertSame(
            ['nom' => 'DE-LA FONTAINE', 'prenom' => 'Jean-Luc'],
            $service->deduceNameFromEmail('jean-luc.de-la.fontaine@ext.fr')
        );

        self::assertSame(
            ['nom' => 'CURIE', 'prenom' => 'Marie'],
            $service->deduceNameFromEmail('marie_curie@ext.fr')
        );

        self::assertSame(
            ['nom' => 'DUPONT', 'prenom' => 'Jean'],
            $service->deduceNameFromEmail('jean.dupont42+oreof@ext.fr')
        );

        self::assertSame(
            ['nom' => 'DUPONT', 'prenom' => 'Jean'],
            $service->deduceNameFromEmail('jean-dupont@ext.fr')
        );

        self::assertSame(
            ['nom' => 'CONTACT', 'prenom' => ''],
            $service->deduceNameFromEmail('contact@ext.fr')
        );
    }

    public function testCreateExternalUserWithoutAccessEmailDoesNotSendMail(): void
    {
        $userRepo = $this->createMockUserRepository(null);
        $userRepo->expects(self::once())->method('save')->with(self::isInstanceOf(User::class), true);

        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects(self::never())->method('hashPassword');

        $mailer = $this->createMock(Mailer::class);
        $mailer->expects(self::never())->method('sendMessage');

        $service = new InlineUserCreator(
            $this->createStub(EtablissementRepository::class),
            $userRepo,
            $hasher,
            $mailer,
        );

        $user = $service->createExternalUser('Jean.Externe@gmail.com', 'Externe', 'Jean', false);

        self::assertSame('jean.externe@gmail.com', $user->getEmail());
        self::assertSame('jean.externe@gmail.com', $user->getUsername());
        self::assertSame('EXTERNE', $user->getNom());
        self::assertSame('Jean', $user->getPrenom());
        self::assertNull($user->getPassword());
        self::assertFalse($user->isEnable());
    }

    private function createMockUserRepository(?User $existingUser): UserRepository&\PHPUnit\Framework\MockObject\MockObject
    {
        $query = $this->createStub(Query::class);
        $query->method('getOneOrNullResult')->willReturn($existingUser);

        $qb = $this->createStub(QueryBuilder::class);
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('setMaxResults')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('createQueryBuilder')->willReturn($qb);

        return $userRepo;
    }

    public function testCreateExternalUserWithAccessEmailHashesPasswordAndSendsMail(): void
    {
        $userRepo = $this->createMockUserRepository(null);
        $userRepo->expects(self::once())->method('save')->with(self::isInstanceOf(User::class), true);

        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects(self::once())
            ->method('hashPassword')
            ->with(self::isInstanceOf(User::class), self::callback(static fn(string $pwd): bool => strlen($pwd) === 12))
            ->willReturn('hashed_temp_pwd');

        $mailer = $this->createMock(Mailer::class);
        $mailer->expects(self::once())->method('initEmail');
        $mailer->expects(self::once())
            ->method('setTemplate')
            ->with(
                'mails/user/acces_ajoute_externe.html.twig',
                self::callback(static fn(array $ctx): bool => ($ctx['user'] ?? null) instanceof User && is_string($ctx['password'] ?? null) && strlen($ctx['password']) === 12)
            );
        $mailer->expects(self::once())
            ->method('sendMessage')
            ->with(['jean.externe@gmail.com'], '[ORéOF] Vos accès ORéOF');

        $service = new InlineUserCreator(
            $this->createStub(EtablissementRepository::class),
            $userRepo,
            $hasher,
            $mailer,
        );

        $user = $service->createExternalUser('jean.externe@gmail.com', 'Externe', 'Jean', true);

        self::assertSame('hashed_temp_pwd', $user->getPassword());
        self::assertTrue($user->isEnable());
        self::assertTrue($user->isIsValideAdministration());
        self::assertNotNull($user->getDateValideAdministration());
    }
}
