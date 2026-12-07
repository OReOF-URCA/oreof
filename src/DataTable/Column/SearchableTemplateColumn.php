<?php

declare(strict_types=1);

namespace App\DataTable\Column;

use Pentiminax\UX\DataTables\Column\TemplateColumn;

/**
 * TemplateColumn::new() désactive la recherche (colonne + globale) : la zone « Rechercher » du
 * datatable ignore alors la colonne. Ici, déclarer la colonne comme recherchable
 * (searchable(true) ou searchField()) la réintègre aussi dans la recherche globale.
 */
class SearchableTemplateColumn extends TemplateColumn
{
    public function searchable(bool $searchable = true): static
    {
        parent::searchable($searchable);
        $this->globalSearchable = $searchable;

        return $this;
    }

    public function searchField(string $searchField): static
    {
        parent::searchField($searchField);

        return $this->searchable();
    }
}
