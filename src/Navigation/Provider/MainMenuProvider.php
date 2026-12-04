<?php
/*
 * Copyright (c) 2026. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/oreofv2/src/Navigation/Provider/MainMenuProvider.php
 * @author davidannebicque
 * @project oreofv2
 * @lastUpdate 07/06/2026 15:51
 */

namespace App\Navigation\Provider;

use App\Navigation\MenuItem;
use App\Navigation\MenuProviderInterface;

final class MainMenuProvider implements MenuProviderInterface
{
    public function getMenu(): array
    {
        return [
            MenuItem::section(
                key: 'offre',
                label: 'menu.offre_formation',
                route: 'app_section_offre_formation',
                icon: 'mdi:book-open-page-variant-outline',
                children: [
                    MenuItem::link(
                        key: 'offre.detail_mentions',
                        label: 'menu.detail_mentions',
                        route: 'app_formation_index',
                        icon: 'mdi:format-list-bulleted'
                    ),
                    MenuItem::link(
                        key: 'offre.detail_fiches',
                        label: 'menu.detail_fiches',
                        route: 'structure_fiche_matiere_index',
                        icon: 'mdi:file-document-outline'
                    ),
                    MenuItem::link(
                        key: 'offre.detail_fiches_hd',
                        label: 'menu.detail_fiches_hd',
                        route: 'structure_fiche_matiere_index_hd',
                        icon: 'mdi:file-lock-outline'
                    ),
                    MenuItem::link(
                        key: 'offre.exports',
                        label: 'menu.exports',
                        route: 'app_export_index',
                        icon: 'icon:download'
                    )->requires('SHOW', [
                        'route' => 'app_etablissement',
                        'subject' => 'etablissement',
                    ]),
                    MenuItem::link(
                        key: 'offre.etablissement_index',
                        label: 'menu.offre_etablissement_index',
                        route: 'app_offre_etablissement_index',
                        icon: 'icon:home'
                    )->requires('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'),
                ]
            )->withPosition(10),
        ];
    }
}
