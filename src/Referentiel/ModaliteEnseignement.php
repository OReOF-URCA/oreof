<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Enums\ModaliteEnseignementEnum;

/**
 * Stable persistence keys for teaching modalities.
 *
 * Historical numeric keys are preserved as strings; newly configured values
 * use their referential code. No integer coercion is performed for custom keys.
 */
final class ModaliteEnseignement
{
    public const PRESENTIELLE = '0';
    public const HYBRIDE = '1';
    public const DISTANCIELLE = '2';
    public const NON_DEFINI = '99';

    public static function key(string|int|ModaliteEnseignementEnum $value): string
    {
        return $value instanceof ModaliteEnseignementEnum
            ? (string) $value->value
            : (string) $value;
    }

    /**
     * Returns a historical enum only when the key matches exactly.
     * Custom codes are never cast to integers.
     */
    public static function legacyCase(string|int|ModaliteEnseignementEnum|null $value): ?ModaliteEnseignementEnum
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof ModaliteEnseignementEnum) {
            return $value;
        }

        $key = self::key($value);
        if (!in_array($key, array_map(static fn (ModaliteEnseignementEnum $case): string => (string) $case->value, ModaliteEnseignementEnum::cases()), true)) {
            return null;
        }

        return ModaliteEnseignementEnum::tryFrom((int) $key);
    }

    public static function isDefined(string|int|ModaliteEnseignementEnum|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        $key = trim(self::key($value));

        return $key !== '' && $key !== self::NON_DEFINI && $key !== 'non_defini';
    }

    public static function normalize(string|int|ModaliteEnseignementEnum|null $value): ?string
    {
        if (!self::isDefined($value)) {
            return null;
        }

        return trim(self::key($value));
    }
}
