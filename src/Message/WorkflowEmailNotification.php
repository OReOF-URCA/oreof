<?php

namespace App\Message;

readonly class WorkflowEmailNotification
{
    /**
     * @param list<string> $recipients
     * @param list<string> $cc
     */
    public function __construct(
        private array $recipients,
        private string $subject,
        private string $html,
        private array   $cc = [],
        private ?string $text = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function getRecipients(): array
    {
        return $this->recipients;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getHtml(): string
    {
        return $this->html;
    }

    /**
     * @return list<string>
     */
    public function getCc(): array
    {
        return $this->cc;
    }

    public function getText(): ?string
    {
        return $this->text;
    }
}
