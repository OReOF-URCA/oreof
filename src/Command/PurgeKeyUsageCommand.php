<?php

namespace App\Command;

use App\Service\Api\PersonalKeys;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'app:cles:purger', description: 'Supprime les compteurs API hors fenêtre de 24 h.')]
final class PurgeKeyUsageCommand
{
    public function __construct(private readonly PersonalKeys $keys)
    {
    }

    public function __invoke(): int
    {
        $this->keys->purge();

        return 0;
    }
}
