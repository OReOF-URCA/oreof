<?php

declare(strict_types=1);

namespace App\Enums;

enum EtatPublicationEnum: string implements BadgeEnumInterface
{
    case non_publie = 'non_publie';
    case a_publier_offre = 'a_publier_offre';
    case publie_offre = 'publie_offre';
    case a_republier_offre = 'a_republier_offre';
    case a_publier_maquettes = 'a_publier_maquettes';
    case publie_maquettes = 'publie_maquettes';

    public function libelle(): string
    {
        return match ($this) {
            self::non_publie => 'Non publié',
            self::a_publier_offre => 'Offre à publier',
            self::publie_offre => 'Offre publiée',
            self::a_republier_offre => 'Offre à republier',
            self::a_publier_maquettes => 'Maquettes à publier',
            self::publie_maquettes => 'Maquettes publiées',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::non_publie => 'secondary',
            self::a_publier_offre, self::a_republier_offre, self::a_publier_maquettes => 'warning',
            self::publie_offre => 'info',
            self::publie_maquettes => 'success',
        };
    }

    public function getLibelle(): string
    {
        return $this->libelle();
    }

    public function getBadgeVariant(): string
    {
        return $this->badge();
    }

    public function isOffrePubliee(): bool
    {
        return match ($this) {
            self::publie_offre, self::a_republier_offre, self::publie_maquettes => true,
            default => false,
        };
    }

    public function isMaquettesPubliees(): bool
    {
        return $this === self::publie_maquettes;
    }

    public function isPlanifie(): bool
    {
        return match ($this) {
            self::a_publier_offre, self::a_republier_offre, self::a_publier_maquettes => true,
            default => false,
        };
    }
}
