<?php

declare(strict_types=1);

namespace App\DTO\Coherence;

final readonly class CoherenceToleratedIssue
{
    public function __construct(
        public int                 $toleranceId,
        public CoherenceIssue      $issue,
        public ?string             $reason = null,
        public ?string             $createdByLabel = null,
        public ?\DateTimeImmutable $createdAt = null,
    )
    {
    }
}
