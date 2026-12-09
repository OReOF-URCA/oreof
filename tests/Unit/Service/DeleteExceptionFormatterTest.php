<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\DeleteExceptionFormatter;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityNotFoundException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class DeleteExceptionFormatterTest extends TestCase
{
    public function testFormatsLogicExceptionDirectly(): void
    {
        $msg = DeleteExceptionFormatter::format(
            'Parcours Test',
            new LogicException('Des dépendances bloquent cette suppression.')
        );

        $this->assertSame('Des dépendances bloquent cette suppression.', $msg);
    }

    public function testFormatsForeignKeyConstraintViolationWithConcreteTableDetails(): void
    {
        $driverException = new PdoDriverException(
            'SQLSTATE[23000]: Integrity constraint violation: 1451 Cannot delete or update a parent row: a foreign key constraint fails (`oreof_v2`.`ue`, CONSTRAINT `FK_2E490A9B9E56669E` FOREIGN KEY (`ue_raccrochee_id`) REFERENCES `ue_mutualisable` (`id`))',
            '23000',
            1451
        );
        $fkException = new ForeignKeyConstraintViolationException($driverException, null);

        $msg = DeleteExceptionFormatter::format('LLCER Anglais', $fkException);

        $this->assertStringContainsString('LLCER Anglais', $msg);
        $this->assertStringContainsString('table « ue »', $msg);
        $this->assertStringContainsString('colonne « ue_raccrochee_id »', $msg);
        $this->assertStringContainsString('référençant « ue_mutualisable »', $msg);
        $this->assertStringContainsString('FK_2E490A9B9E56669E', $msg);
    }

    public function testFormatsGenericThrowableWithClassAndMessage(): void
    {
        $msg = DeleteExceptionFormatter::format(
            'Parcours X',
            EntityNotFoundException::noIdentifierFound('App\\Entity\\FicheMatiere')
        );

        $this->assertStringContainsString('Parcours X', $msg);
        $this->assertStringContainsString('EntityNotFoundException', $msg);
        $this->assertStringContainsString('FicheMatiere', $msg);
    }
}
