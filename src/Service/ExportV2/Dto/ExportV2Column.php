<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

final readonly class ExportV2Column
{
    public function __construct(
        public string $key,
        public string $label,
        public string $align = 'left',
        public string $type = 'string',
        public bool   $wrap = false,
    )
    {
    }
}
