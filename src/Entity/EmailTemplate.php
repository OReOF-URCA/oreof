<?php

namespace App\Entity;

use App\Entity\Traits\LifeCycleTrait;
use App\Repository\EmailTemplateRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EmailTemplateRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_email_template_workflow', columns: ['workflow'])]
#[UniqueEntity(fields: ['workflow'], message: 'Un template existe déjà pour cette clé fonctionnelle.')]
class EmailTemplate
{
    use LifeCycleTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Veuillez sélectionner une clé fonctionnelle.')]
    private string $workflow = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Veuillez renseigner un sujet.')]
    private string $subject = '';

    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $subjects = []; // ex: {"parcours":"Sujet {{ parcours.display }}", "parcours_par_defaut":"..."}

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Veuillez renseigner le corps HTML.')]
    private string $bodyHtml = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $bodyText = null;

    #[ORM\Column(type: 'json')]
    private array $availableVariables = []; // clé => description (pour UI)

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $useBaseLayout = true;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $inAppTitle = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $inAppBody = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWorkflow(): ?string
    {
        return $this->workflow;
    }

    public function setWorkflow(?string $workflow): static
    {
        $this->workflow = (string)$workflow;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = (string)$subject;

        return $this;
    }

    public function getSubjects(): array
    {
        return $this->subjects;
    }

    public function setSubjects(array $subjects): self
    {
        $this->subjects = $subjects;
        return $this;
    }

    public function getBodyHtml(): ?string
    {
        return $this->bodyHtml;
    }

    public function setBodyHtml(?string $bodyHtml): static
    {
        $this->bodyHtml = (string)$bodyHtml;

        return $this;
    }

    public function getBodyText(): ?string
    {
        return $this->bodyText;
    }

    public function setBodyText(?string $bodyText): static
    {
        $this->bodyText = $bodyText;

        return $this;
    }

    public function getAvailableVariables(): array
    {
        return $this->availableVariables;
    }

    public function setAvailableVariables(array $availableVariables): static
    {
        $this->availableVariables = $availableVariables;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function isUseBaseLayout(): bool
    {
        return $this->useBaseLayout;
    }

    public function setUseBaseLayout(bool $useBaseLayout): static
    {
        $this->useBaseLayout = $useBaseLayout;

        return $this;
    }

    public function getInAppTitle(): ?string
    {
        return $this->inAppTitle;
    }

    public function setInAppTitle(?string $inAppTitle): static
    {
        $this->inAppTitle = $inAppTitle;

        return $this;
    }

    public function getInAppBody(): ?string
    {
        return $this->inAppBody;
    }

    public function setInAppBody(?string $inAppBody): static
    {
        $this->inAppBody = $inAppBody;

        return $this;
    }
}
