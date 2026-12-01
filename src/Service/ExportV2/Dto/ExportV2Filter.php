<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dto;

final readonly class ExportV2Filter
{
    public const SCOPE_CURRENT = 'current';
    public const SCOPE_ALL = 'all';
    public const SCOPE_SELECTED = 'selected';

    /**
     * @param list<int> $composanteIds
     * @param list<int> $formationIds
     * @param list<int> $parcoursIds
     * @param list<int> $selectedDpeIds
     * @param list<int> $typeDiplomeIds
     * @param list<string> $columns
     * @param list<string> $blocks
     */
    public function __construct(
        public string  $preset = 'synthese',
        public ?int    $modeleId = null,
        public string  $composanteScope = self::SCOPE_ALL,
        public array   $composanteIds = [],
        public array   $formationIds = [],
        public array   $parcoursIds = [],
        public array   $selectedDpeIds = [],
        public array   $typeDiplomeIds = [],
        public ?string $etatOuverture = null,
        public ?string $etatValidation = null,
        public bool    $alternanceOnly = false,
        public ?string $search = null,
        public array   $columns = [],
        public array   $blocks = [],
    )
    {
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function fromArray(array $params, ?int $lockedComposanteId = null): self
    {
        $preset = isset($params['preset']) && is_string($params['preset']) && trim($params['preset']) !== ''
            ? trim($params['preset'])
            : 'synthese';

        $modeleId = null;
        if (str_starts_with($preset, 'modele_')) {
            $rawModele = substr($preset, 7);
            if (ctype_digit($rawModele) && (int)$rawModele > 0) {
                $modeleId = (int)$rawModele;
            }
        } elseif (isset($params['modeleId']) && (is_int($params['modeleId']) || (is_string($params['modeleId']) && ctype_digit(trim($params['modeleId']))))) {
            $parsedId = (int)trim((string)$params['modeleId']);
            if ($parsedId > 0) {
                $modeleId = $parsedId;
                if ($preset === 'synthese') {
                    $preset = 'modele_' . $parsedId;
                }
            }
        }

        if ($lockedComposanteId !== null) {
            $composanteScope = self::SCOPE_CURRENT;
            $composanteIds = [$lockedComposanteId];
        } else {
            $rawScope = isset($params['composanteScope']) && is_string($params['composanteScope'])
                ? $params['composanteScope']
                : self::SCOPE_ALL;
            $composanteScope = in_array($rawScope, [self::SCOPE_ALL, self::SCOPE_SELECTED], true)
                ? $rawScope
                : self::SCOPE_ALL;
            $composanteIds = self::normalizeIntList($params['composantes'] ?? []);
        }

        $formationIds = self::normalizeIntList($params['formations'] ?? []);
        $parcoursIds = self::normalizeIntList($params['parcoursIds'] ?? []);
        $selectedDpeIds = self::normalizeIntList($params['selectedDpeIds'] ?? []);
        $typeDiplomeIds = self::normalizeIntList($params['typeDiplomes'] ?? []);

        $rawOuverture = isset($params['etatOuverture']) && is_string($params['etatOuverture'])
            ? trim($params['etatOuverture'])
            : '';
        $etatOuverture = in_array($rawOuverture, ['ouvert', 'non_ouvert'], true) ? $rawOuverture : null;

        $rawValidation = isset($params['etatValidation']) && is_string($params['etatValidation'])
            ? trim($params['etatValidation'])
            : '';
        $etatValidation = $rawValidation !== '' ? $rawValidation : null;

        $alternanceOnly = filter_var($params['alternanceOnly'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $rawSearch = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        $search = $rawSearch !== '' ? $rawSearch : null;

        $columns = self::normalizeStringList($params['columns'] ?? []);
        $blocks = self::normalizeStringList($params['blocks'] ?? []);

        return new self(
            preset: $preset,
            modeleId: $modeleId,
            composanteScope: $composanteScope,
            composanteIds: $composanteIds,
            formationIds: $formationIds,
            parcoursIds: $parcoursIds,
            selectedDpeIds: $selectedDpeIds,
            typeDiplomeIds: $typeDiplomeIds,
            etatOuverture: $etatOuverture,
            etatValidation: $etatValidation,
            alternanceOnly: $alternanceOnly,
            search: $search,
            columns: $columns,
            blocks: $blocks,
        );
    }

    /**
     * @return list<int>
     */
    private static function normalizeIntList(mixed $values): array
    {
        if (!is_array($values)) {
            if (is_int($values) || (is_string($values) && ctype_digit($values))) {
                $values = [$values];
            } else {
                return [];
            }
        }

        $result = [];
        foreach ($values as $value) {
            if (is_int($value) && $value > 0) {
                $result[] = $value;
            } elseif (is_string($value) && ctype_digit(trim($value))) {
                $id = (int)trim($value);
                if ($id > 0) {
                    $result[] = $id;
                }
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @return list<string>
     */
    private static function normalizeStringList(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                $result[] = trim($value);
            }
        }

        return array_values(array_unique($result));
    }
}
