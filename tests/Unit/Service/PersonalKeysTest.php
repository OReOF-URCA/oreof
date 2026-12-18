<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\Api\PersonalKeys;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class PersonalKeysTest extends TestCase
{
    public function testMalformedSecretNeverTriggersLookup(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('fetchAssociative');
        $keys = new PersonalKeys($db);
        foreach (['', 'invalid', 'oreof_pat_'.str_repeat('f', 63), 'oreof_pat_'.str_repeat('0', 64)."\n"] as $value) {
            self::assertFalse($keys->lookup($value));
        }
    }

    public function testIssueOnlyStoresDigest(): void
    {
        $db = $this->createMock(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (callable $fn) => $fn());
        $db->method('fetchOne')->willReturn(1, 0);
        $stored = [];
        $db->expects(self::once())->method('insert')->willReturnCallback(
            static function (string $table, array $data) use (&$stored): int {
                self::assertSame('pat_key', $table);
                $stored = $data;
                return 1;
            }
        );
        $secret = (new PersonalKeys($db))->issue(1, 42, 'Bureau', 7);
        self::assertNotNull($secret);
        self::assertMatchesRegularExpression('/^oreof_pat_[a-f0-9]{64}$/', $secret);
        self::assertSame(hash('sha256', $secret), $stored['digest']);
        self::assertNotContains($secret, $stored);
    }

    public function testLimitAndDenials(): void
    {
        $db = $this->createMock(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (callable $fn) => $fn());
        $db->method('fetchOne')->willReturn(30, 31, 1);
        $db->expects(self::once())->method('update')->willReturn(1);
        $db->expects(self::exactly(5))->method('executeStatement')->willReturn(1);
        $keys = new PersonalKeys($db);
        self::assertTrue($keys->record(1, true));
        self::assertFalse($keys->record(1, true));
        self::assertFalse($keys->record(0, false));
    }

    public function testOwnerCannotTargetAnotherAccount(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::once())->method('executeStatement')->with(
            self::stringContains('school = ? AND id = ? AND revoked IS NULL AND owner_id = ?'),
            self::callback(static fn (array $params): bool => array_slice($params, 1) === [42, 3, 10, 42])
        )->willReturn(0);
        (new PersonalKeys($db))->revoke(3, 42, 10, false);
    }
}
