<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification;

use App\Message\WorkflowEmailNotification;
use App\MessageHandler\WorkflowEmailNotificationHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class WorkflowEmailNotificationHandlerTest extends TestCase
{
    public function testSkipsSendingWhenRecipientsAreEmpty(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $handler = new WorkflowEmailNotificationHandler($mailer);
        $handler(new WorkflowEmailNotification(['', '   '], 'Sujet', '<p>Body</p>'));
    }

    public function testSendsEmailWithValidTrimmedRecipients(): void
    {
        $sentEmail = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(static function (Email $email) use (&$sentEmail): void {
                $sentEmail = $email;
            });

        $handler = new WorkflowEmailNotificationHandler($mailer);
        $handler(new WorkflowEmailNotification(['', ' dest@univ-reims.fr '], 'Notification', '<p>Ok</p>'));

        self::assertInstanceOf(Email::class, $sentEmail);
        self::assertCount(1, $sentEmail->getTo());
        self::assertSame('dest@univ-reims.fr', $sentEmail->getTo()[0]->getAddress());
        self::assertNull($sentEmail->getTextBody());
    }

    public function testAttachesPlainTextBodyWhenProvided(): void
    {
        $sentEmail = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->willReturnCallback(static function (Email $email) use (&$sentEmail): void {
                $sentEmail = $email;
            });

        $handler = new WorkflowEmailNotificationHandler($mailer);
        $handler(new WorkflowEmailNotification(['dest@univ-reims.fr'], 'Notification', '<p>Ok</p>', [], 'Texte brut OK'));

        self::assertInstanceOf(Email::class, $sentEmail);
        self::assertSame('Texte brut OK', $sentEmail->getTextBody());
    }
}
