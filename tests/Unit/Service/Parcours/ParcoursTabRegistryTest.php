<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Parcours;

use App\Form\ParcoursStep1Type;
use App\Service\Parcours\ParcoursTabRegistry;
use PHPUnit\Framework\TestCase;

final class ParcoursTabRegistryTest extends TestCase
{
    public function testCompetencesTabIsKnownAndReturnsNullFormType(): void
    {
        self::assertContains('competences', ParcoursTabRegistry::TABS);
        ParcoursTabRegistry::assertTab('competences');
        self::assertNull(ParcoursTabRegistry::formTypeFor('competences'));
    }

    public function testStandardTabReturnsExpectedFormType(): void
    {
        self::assertSame(ParcoursStep1Type::class, ParcoursTabRegistry::formTypeFor('presentation'));
    }

    public function testUnknownTabThrowsInvalidArgumentException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown tab: invalid_tab');

        ParcoursTabRegistry::assertTab('invalid_tab');
    }
}
