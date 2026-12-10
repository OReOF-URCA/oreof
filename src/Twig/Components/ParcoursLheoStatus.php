<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Parcours;
use App\Service\LheoXMLv2;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;
use Symfony\UX\TwigComponent\Attribute\PostMount;

#[AsTwigComponent]
final class ParcoursLheoStatus
{
    public Parcours $parcours;

    public bool $valideLheo = false;

    public float $percent = 0.0;

    public function __construct(
        private readonly LheoXMLv2 $lheoXML,
    )
    {
    }

    #[PostMount]
    public function postMount(): void
    {
        $remplissage = $this->parcours->getRemplissage();
        $this->percent = $remplissage->calcul();

        libxml_clear_errors();
        try {
            $this->valideLheo = $this->lheoXML->isValidLHEO($this->parcours);
        } catch (\Throwable) {
            $this->valideLheo = false;
        } finally {
            libxml_clear_errors();
        }
    }
}
