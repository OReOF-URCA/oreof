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
        $recipients = $this->sanitizeEmails($message->getRecipients());
        $cc = $this->sanitizeEmails($message->getCc());

        if ($recipients === [] && $cc === []) {
            return;
        }

        $email = (new Email())
            ->from(Mailer::MAIL_GENERIC)
            ->replyTo(Mailer::MAIL_GENERIC)
            ->subject($message->getSubject())
            ->html($message->getHtml());

        $text = $message->getText();
        if (is_string($text) && trim($text) !== '') {
            $email->text($text);
        }

        if ($recipients !== []) {
            $email->to(...$recipients);
        }

        if ($cc !== []) {
            $email->cc(...$cc);
        }

        $this->mailer->send($email);
    }

    /**
     * @param list<mixed> $emails
     * @return list<string>
     */
    private function sanitizeEmails(array $emails): array
    {
        return array_values(array_filter(
            array_map(
                static fn(mixed $recipient): string => is_string($recipient) ? trim($recipient) : '',
                $emails
            ),
            static fn(string $recipient): bool => $recipient !== ''
        ));
    }
}
