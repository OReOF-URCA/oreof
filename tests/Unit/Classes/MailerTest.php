<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classes;

use App\Classes\Mailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

final class MailerTest extends TestCase
{
    public function testSendMessageSkipsEmptyRecipientsAndLogsWarning(): void
    {
        $symfonyMailer = $this->createMock(MailerInterface::class);
        $symfonyMailer->expects(self::never())->method('send');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(
                'Envoi email ignoré : aucun destinataire valide (To, Cc ou Bcc).',
                ['subject' => 'Test sans destinataire']
            );

        $mailer = new Mailer($symfonyMailer, $logger);
        $mailer->initEmail();
        $mailer->sendMessage([null, '', '   '], 'Test sans destinataire', [
            'cc' => [null, ''],
            'replyTo' => null,
        ]);
    }

    public function testSendMessageAcceptsStringCcAndValidTo(): void
    {
        $sentEmail = null;
        $symfonyMailer = $this->createMock(MailerInterface::class);
        $symfonyMailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(static function (TemplatedEmail $message) use (&$sentEmail): void {
                $sentEmail = $message;
            });

        $mailer = new Mailer($symfonyMailer);
        $mailer->initEmail();
        $mailer->sendMessage(['user@univ-reims.fr', null], 'Sujet test', [
            'cc' => 'cc@univ-reims.fr',
        ]);

        self::assertInstanceOf(TemplatedEmail::class, $sentEmail);
        self::assertCount(1, $sentEmail->getTo());
        self::assertSame('user@univ-reims.fr', $sentEmail->getTo()[0]->getAddress());
        self::assertCount(1, $sentEmail->getCc());
        self::assertSame('cc@univ-reims.fr', $sentEmail->getCc()[0]->getAddress());
    }
}
