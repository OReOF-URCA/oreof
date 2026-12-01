<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Classes/Mailer.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 10/02/2023 22:12
 */

namespace App\Classes;

use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

class Mailer
{
    protected TemplatedEmail $mail;
    public const MAIL_GENERIC = 'oreof@univ-reims.fr';

    protected Address $from;

    /**
     * MyMailer constructor.
     */
    public function __construct(
        protected MailerInterface         $mailer,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->from = new Address(self::MAIL_GENERIC, 'ORéOF');
    }

    public function initEmail(): void
    {
        $this->mail = new TemplatedEmail();
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function sendMessage(array $to, string $subject, array $options = []): void
    {
        $this->mail->from($this->from)
            ->subject($subject);

        $this->getReplyTo($options);

        $this->checkTo($to);
        $this->checkCc($options);

        if ($this->mail->getTo() === [] && $this->mail->getCc() === [] && $this->mail->getBcc() === []) {
            $this->logger?->warning('Envoi email ignoré : aucun destinataire valide (To, Cc ou Bcc).', [
                'subject' => $subject,
            ]);

            return;
        }

        $this->mailer->send($this->mail);
    }

    private function getReplyTo(array $options): void
    {
        if (array_key_exists('replyTo', $options) && '' !== $options['replyTo'] && null !== $options['replyTo']) {
            if (is_array($options['replyTo'])) {
                foreach ($options['replyTo'] as $email) {
                    $address = $this->getEmail($email);
                    if (null !== $address) {
                        $this->mail->addReplyTo($address);
                    }
                }
            } else {
                $address = $this->getEmail($options['replyTo']);
                if (null !== $address) {
                    $this->mail->replyTo($address);
                }
            }
        } else {
            $this->mail->replyTo($this->from);
        }
    }

    private function getEmail(string|Address|null $email): ?Address
    {
        if ($email instanceof Address) {
            return $email;
        }
        if (null !== $email && '' !== trim($email)) {
            return new Address(trim($email));
        }

        return null;
    }

    private function checkTo(array $mails): void
    {
        foreach ($mails as $m) {
            $address = $this->getEmail($m);
            if (null !== $address) {
                $this->mail->addTo($address);
            }
        }
    }

    private function checkCc(array $options): void
    {
        if (!array_key_exists('cc', $options) || null === $options['cc']) {
            return;
        }

        $ccs = is_iterable($options['cc']) ? $options['cc'] : [$options['cc']];
        foreach ($ccs as $cc) {
            $address = $this->getEmail($cc);
            if (null !== $address) {
                $this->mail->addCc($address);
            }
        }
    }

    public function attachFile(string $file): void
    {
        $this->mail->attachFromPath($file);
    }

    public function setTemplate(?string $template, ?array $data): void
    {
        if (!str_contains((string)$template, 'html')) {
            $this->mail->textTemplate($template)
                ->context($data);
        } else {
            $this->mail->htmlTemplate($template)
                ->context($data);
        }
    }
}
