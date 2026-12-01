<?php

namespace App\MessageHandler;

use App\Classes\Mailer;
use App\Message\WorkflowEmailNotification;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler(fromTransport: 'async_email')]
readonly class WorkflowEmailNotificationHandler
{
    public function __construct(private MailerInterface $mailer)
    {
    }

    public function __invoke(WorkflowEmailNotification $message): void
    {
        $recipients = array_values(array_filter(
            array_map(
                static fn(mixed $recipient): string => is_string($recipient) ? trim($recipient) : '',
                $message->getRecipients()
            ),
            static fn(string $recipient): bool => $recipient !== ''
        ));

        if ($recipients === []) {
            return;
        }

        $email = (new Email())
            ->from(Mailer::MAIL_GENERIC)
            ->replyTo(Mailer::MAIL_GENERIC)
            ->to(...$recipients)
            ->subject($message->getSubject())
            ->html($message->getHtml());

        $this->mailer->send($email);
    }
}
