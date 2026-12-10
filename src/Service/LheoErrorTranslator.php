<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Traduit les messages techniques d'erreur XML/XSD (libxml / LHEO 2.3)
 * en messages métier compréhensibles avec piste de correction dans ORéOF,
 * et expose le catalogue de référence pour la page de traduction.
 */
final class LheoErrorTranslator
{
    /**
     * @var array<string, array{
     *     label: string,
     *     rule: string,
     *     where: string,
     *     category: string,
     *     examples: list<string>
     * }>
     */
    private const array CATALOG = [
        'modalites-enseignement' => [
            'label' => "Modalités d'enseignement",
            'rule' => 'Valeur attendue : Présentielle (0), Hybride (1) ou Distancielle (2). La valeur 99 correspond à « Non défini ».',
            'where' => 'Onglet « Descriptif » du parcours → champ Modalités d\'enseignement.',
            'category' => 'Parcours',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}modalites-enseignement': [facet 'enumeration'] The value '99' is not an element of the set {'0', '1', '2'}.",
            ],
        ],
        'code-niveau-entree' => [
            'label' => "Code niveau d'entrée",
            'rule' => 'Un niveau de formation valide doit être sélectionné (code LHEO 0 à 18 ; -1 signifie non renseigné).',
            'where' => 'Fiche formation (Identité / paramétrage SES) → Niveau d\'entrée.',
            'category' => 'Formation',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}code-niveau-entree': [facet 'enumeration'] The value '-1' is not an element of the set {'0', ...}.",
            ],
        ],
        'code-niveau-sortie' => [
            'label' => 'Code niveau de sortie',
            'rule' => 'Un niveau de sortie valide doit être sélectionné (code LHEO 0 à 18).',
            'where' => 'Fiche formation (Identité / paramétrage SES) → Niveau de sortie.',
            'category' => 'Formation',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}code-niveau-sortie': [facet 'enumeration'] ...",
            ],
        ],
        'contact-formation' => [
            'label' => 'Référents pédagogiques (contact formation)',
            'rule' => 'Au moins un responsable pédagogique (responsable/co-responsable de mention ou de parcours) avec nom, prénom et courriel.',
            'where' => 'Onglet « Présentation parcours » (Responsable / Co-responsable du parcours) et/ou fiche formation (Responsable de mention).',
            'category' => 'Contacts & responsables',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}contact-formation': Missing child element(s). Expected is one of ( {http://lheo.gouv.fr/2.3}type-contact, {http://lheo.gouv.fr/2.3}coordonnees ).",
            ],
        ],
        'contact-organisme' => [
            'label' => 'Contacts du parcours (contact organisme)',
            'rule' => 'Au moins un contact administratif/scolarité associé au parcours avec ses coordonnées.',
            'where' => 'Onglet « Admission & inscription » du parcours → section Contacts du parcours.',
            'category' => 'Contacts & responsables',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}contact-organisme': Missing child element(s). Expected is one of ( {http://lheo.gouv.fr/2.3}type-contact, {http://lheo.gouv.fr/2.3}coordonnees ).",
            ],
        ],
        'coordonnees-organisme' => [
            'label' => 'Coordonnées de la composante responsable',
            'rule' => 'La composante d\'inscription (ou la composante porteuse) doit disposer de coordonnées complètes.',
            'where' => 'Onglet « Admission & inscription » → Composante d\'inscription (et fiche Composante).',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}coordonnees-organisme': Missing child element(s).",
            ],
        ],
        'courriel' => [
            'label' => 'Adresse courriel',
            'rule' => 'Obligatoire, entre 3 et 160 caractères.',
            'where' => 'Fiche Composante (Mail contact), Contacts du parcours (onglet « Admission & inscription ») ou fiche utilisateur du responsable.',
            'category' => 'Contacts & responsables',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}courriel': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '3'.",
            ],
        ],
        'urlweb' => [
            'label' => 'Adresse du site web (URL)',
            'rule' => 'Obligatoire sur les coordonnées de composante, entre 3 et 400 caractères.',
            'where' => 'Fiche de la composante d\'inscription (ou porteuse) → champ URL du site.',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}urlweb': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '3'.",
            ],
        ],
        'numtel' => [
            'label' => 'Numéro de téléphone',
            'rule' => 'Entre 1 et 25 caractères.',
            'where' => 'Fiche Composante (téléphone) ou Contacts du parcours (onglet « Admission & inscription »).',
            'category' => 'Contacts & responsables',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}numtel': [facet 'minLength'] ...",
            ],
        ],
        'adresse' => [
            'label' => 'Adresse postale complète',
            'rule' => 'Le bloc adresse (dénomination, ligne, code postal, ville) doit être renseigné.',
            'where' => 'Fiche de la composante ou Contacts du parcours (onglet « Admission & inscription »).',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}adresse': Missing child element(s).",
            ],
        ],
        'denomination' => [
            'label' => 'Dénomination (composante ou contact)',
            'rule' => 'Entre 1 et 255 caractères.',
            'where' => 'Libellé de la composante ou dénomination du contact (onglet « Admission & inscription »).',
            'category' => 'Composante & adresses',
            'examples' => [],
        ],
        'ligne' => [
            'label' => 'Ligne d\'adresse postale (rue / voie)',
            'rule' => 'Entre 1 et 50 caractères maximum.',
            'where' => 'Adresse de la composante ou d\'un contact du parcours (raccourcir si > 50 caractères).',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}ligne': [facet 'maxLength'] The value has a length of '62'; this exceeds the allowed maximum length of '50'.",
            ],
        ],
        'codepostal' => [
            'label' => 'Code postal',
            'rule' => 'Exactement 5 caractères.',
            'where' => 'Adresse de la composante ou d\'un contact du parcours.',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}codepostal': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '5'.",
            ],
        ],
        'ville' => [
            'label' => 'Ville',
            'rule' => 'Entre 1 et 50 caractères.',
            'where' => 'Adresse de la composante ou d\'un contact du parcours.',
            'category' => 'Composante & adresses',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}ville': [facet 'minLength'] ...",
            ],
        ],
        'nom' => [
            'label' => 'Nom du responsable pédagogique',
            'rule' => 'Entre 1 et 50 caractères.',
            'where' => 'Fiche utilisateur du responsable / co-responsable de formation ou de parcours.',
            'category' => 'Contacts & responsables',
            'examples' => [],
        ],
        'prenom' => [
            'label' => 'Prénom du responsable pédagogique',
            'rule' => 'Entre 1 et 50 caractères.',
            'where' => 'Fiche utilisateur du responsable / co-responsable de formation ou de parcours.',
            'category' => 'Contacts & responsables',
            'examples' => [],
        ],
        'code-ROME' => [
            'label' => 'Code(s) ROME',
            'rule' => 'Format attendu : 1 lettre suivie de 4 chiffres (ex. M1805), 1 à 5 codes.',
            'where' => 'Onglet « Et après... » du parcours → Codes ROME.',
            'category' => 'Parcours',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}code-ROME': [facet 'minLength'] ...",
            ],
        ],
        'intitule-formation' => [
            'label' => 'Intitulé de la formation / du parcours',
            'rule' => 'Entre 1 et 255 caractères.',
            'where' => 'Fiche formation (type de diplôme, mention) et libellé du parcours (onglet « Présentation parcours »).',
            'category' => 'Formation',
            'examples' => [],
        ],
        'objectif-formation' => [
            'label' => 'Objectifs de la formation / du parcours',
            'rule' => 'Obligatoire, entre 1 et 3 000 caractères (balises HTML incluses).',
            'where' => 'Onglet « Descriptif » du parcours (ou « Présentation formation » pour un parcours par défaut).',
            'category' => 'Textes descriptifs',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}objectif-formation': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '1'.",
            ],
        ],
        'resultats-attendus' => [
            'label' => 'Résultats attendus',
            'rule' => 'Obligatoire, entre 1 et 3 000 caractères (balises HTML incluses).',
            'where' => 'Onglet « Descriptif » du parcours (ou « Présentation formation » pour un parcours par défaut).',
            'category' => 'Textes descriptifs',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}resultats-attendus': [facet 'maxLength'] ...",
            ],
        ],
        'contenu-formation' => [
            'label' => 'Contenu de la formation / du parcours',
            'rule' => 'Obligatoire, entre 1 et 3 000 caractères (balises HTML incluses).',
            'where' => 'Onglet « Descriptif » du parcours (ou « Présentation formation » pour un parcours par défaut).',
            'category' => 'Textes descriptifs',
            'examples' => [
                "Element '{http://lheo.gouv.fr/2.3}contenu-formation': [facet 'maxLength'] ...",
            ],
        ],
        'conditions-specifiques' => [
            'label' => 'Prérequis (conditions spécifiques)',
            'rule' => 'Obligatoire, entre 1 et 3 000 caractères.',
            'where' => 'Onglet « Admission & inscription » du parcours → Prérequis recommandés / niveau de français.',
            'category' => 'Textes descriptifs',
            'examples' => [],
        ],
        'code-RNCP' => [
            'label' => 'Code RNCP',
            'rule' => 'Entre 1 et 10 caractères (ex. RNCP34045).',
            'where' => 'Fiche formation ou onglet « Présentation parcours » → Code RNCP.',
            'category' => 'Formation',
            'examples' => [],
        ],
        'rythme-formation' => [
            'label' => 'Rythme de la formation',
            'rule' => 'Entre 1 et 3 000 caractères.',
            'where' => 'Onglet « Descriptif » du parcours (ou fiche formation pour un parcours par défaut).',
            'category' => 'Parcours',
            'examples' => [],
        ],
        'modalites-alternance' => [
            'label' => "Modalités d'alternance",
            'rule' => 'Entre 1 et 3 000 caractères.',
            'where' => 'Onglet « Descriptif » du parcours (ou fiche formation pour un parcours par défaut).',
            'category' => 'Parcours',
            'examples' => [],
        ],
        'modalites-inscription' => [
            'label' => "Modalités / tarifs d'inscription",
            'rule' => 'Entre 1 et 255 caractères.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'restauration' => [
            'label' => 'Informations restauration',
            'rule' => 'Entre 1 et 250 caractères.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'hebergement' => [
            'label' => 'Informations hébergement',
            'rule' => 'Entre 1 et 250 caractères.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'transport' => [
            'label' => 'Informations transport',
            'rule' => 'Entre 1 et 250 caractères.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'numero-activite' => [
            'label' => "Numéro d'activité de l'organisme",
            'rule' => 'Exactement 11 caractères.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'SIRET' => [
            'label' => "Numéro SIRET de l'organisme",
            'rule' => 'Exactement 14 chiffres.',
            'where' => 'Paramètres généraux de l\'établissement (Administration → Établissement).',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'nom-organisme' => [
            'label' => "Nom de l'organisme",
            'rule' => 'Entre 1 et 250 caractères.',
            'where' => 'Paramètres généraux de l\'établissement.',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'raison-sociale' => [
            'label' => "Raison sociale de l'organisme",
            'rule' => 'Entre 1 et 250 caractères.',
            'where' => 'Paramètres généraux de l\'établissement.',
            'category' => 'Établissement',
            'examples' => [],
        ],
        'duree-cycle' => [
            'label' => 'Durée du cycle',
            'rule' => 'Nombre entier d\'années calculé à partir des semestres ouverts.',
            'where' => 'Onglet « Structure Maquette » du parcours (semestres ouverts).',
            'category' => 'Parcours',
            'examples' => [],
        ],
    ];

    /**
     * @return array<string, array{
     *     label: string,
     *     rule: string,
     *     where: string,
     *     category: string,
     *     examples: list<string>
     * }>
     */
    public function getCatalog(): array
    {
        return self::CATALOG;
    }

    public function translate(string $rawMessage, ?string $xml = null, ?int $line = null): string
    {
        $detail = $this->translateDetailed($rawMessage, $xml, $line);

        if ($detail['where'] !== null && $detail['where'] !== '') {
            return $detail['message'] . ' — Où corriger : ' . $detail['where'];
        }

        return $detail['message'];
    }

    /**
     * @return array{message: string, where: ?string, tag: ?string, raw: string}
     */
    public function translateDetailed(string $rawMessage, ?string $xml = null, ?int $line = null): array
    {
        $raw = trim($rawMessage);
        if ($raw === '') {
            return [
                'message' => 'Erreur de validation XML LHEO non précisée.',
                'where' => null,
                'tag' => null,
                'raw' => $raw,
            ];
        }

        $tag = $this->extractTagName($raw);
        $context = $this->detectParentContext($xml, $line);
        $entry = $tag !== null ? (self::CATALOG[$tag] ?? null) : null;
        $where = $this->resolveWhere($tag, $context, $entry['where'] ?? null);

        // 1. Cas métier spécifiques les plus fréquents et explicites
        if ($tag === 'modalites-enseignement') {
            if (preg_match("/The value '99'/", $raw)) {
                return [
                    'message' => "Les modalités d'enseignement ne sont pas choisies (valeur actuelle : « Non défini »). Sélectionnez Présentielle, Hybride ou Distancielle.",
                    'where' => $where,
                    'tag' => $tag,
                    'raw' => $raw,
                ];
            }

            if (preg_match("/The value '([^']*)'/", $raw, $m)) {
                return [
                    'message' => sprintf("Les modalités d'enseignement ont une valeur non reconnue (« %s »). Choisissez Présentielle, Hybride ou Distancielle.", $m[1]),
                    'where' => $where,
                    'tag' => $tag,
                    'raw' => $raw,
                ];
            }
        }

        if ($tag === 'code-niveau-entree' && preg_match("/The value '-1'/", $raw)) {
            return [
                'message' => "Le niveau d'entrée de la formation n'est pas renseigné.",
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        if ($tag === 'contact-formation' && str_contains($raw, 'Missing child element')) {
            return [
                'message' => 'Aucun référent pédagogique (responsable ou co-responsable de mention ou de parcours) n\'est renseigné.',
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        if ($tag === 'contact-organisme' && str_contains($raw, 'Missing child element')) {
            return [
                'message' => 'Aucun contact administratif / scolarité n\'est rattaché à ce parcours.',
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        if ($tag === 'code-ROME') {
            return [
                'message' => 'Un ou plusieurs codes ROME sont absents ou invalides (format attendu : une lettre suivie de 4 chiffres, ex. M1805).',
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // 2. Traduction générique des facettes XSD libxml
        $subject = $this->resolveSubject($tag, $context, $entry['label'] ?? null);

        // minLength (dont champ vide = 0)
        if (preg_match("/\[facet 'minLength'\].*length of '(\d+)'.*minimum length of '(\d+)'/", $raw, $m)) {
            $len = (int)$m[1];
            $min = (int)$m[2];
            $message = $len === 0
                ? sprintf('%s est manquant(e) (champ vide, minimum %d caractère%s requis).', $subject, $min, $min > 1 ? 's' : '')
                : sprintf('%s est trop court(e) (%d caractère%s, minimum %d requis).', $subject, $len, $len > 1 ? 's' : '', $min);

            return [
                'message' => $message,
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // maxLength
        if (preg_match("/\[facet 'maxLength'\].*length of '(\d+)'.*maximum length of '(\d+)'/", $raw, $m)) {
            $len = (int)$m[1];
            $max = (int)$m[2];

            return [
                'message' => sprintf('%s dépasse la taille maximale autorisée (%d caractères saisis pour %d maximum).', $subject, $len, $max),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // length exacte
        if (preg_match("/\[facet 'length'\].*length of '(\d+)'.*allowed length of '(\d+)'/", $raw, $m)) {
            $len = (int)$m[1];
            $req = (int)$m[2];

            return [
                'message' => sprintf('%s doit contenir exactement %d caractère%s (%d actuellement).', $subject, $req, $req > 1 ? 's' : '', $len),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // enumeration
        if (preg_match("/\[facet 'enumeration'\].*The value '([^']*)' is not an element of the set \{([^}]*)\}/", $raw, $m)) {
            return [
                'message' => sprintf('%s a une valeur non autorisée (« %s » ; valeurs acceptées : %s).', $subject, $m[1], str_replace("'", '', $m[2])),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // pattern
        if (preg_match("/\[facet 'pattern'\].*The value '([^']*)'/", $raw, $m)) {
            return [
                'message' => sprintf('%s ne respecte pas le format attendu (valeur actuelle : « %s »).', $subject, $m[1]),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // Missing child element(s)
        if (str_contains($raw, 'Missing child element')) {
            return [
                'message' => sprintf('%s est incomplet(e) : des informations obligatoires manquent.', $subject),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // Not a valid value / unexpected element
        if (preg_match("/'([^']*)' is not a valid value of the atomic type/", $raw, $m)) {
            return [
                'message' => sprintf('%s a une valeur invalide (« %s »).', $subject, $m[1]),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        if (str_contains($raw, 'This element is not expected')) {
            return [
                'message' => sprintf('Structure XML inattendue autour de « %s ».', $subject),
                'where' => $where,
                'tag' => $tag,
                'raw' => $raw,
            ];
        }

        // Fallback lisible sans URI XML brute
        $cleaned = preg_replace('/\{http:\/\/lheo\.gouv\.fr\/2\.3\}/', '', $raw) ?? $raw;

        return [
            'message' => $tag !== null
                ? sprintf('%s : %s', $subject, $cleaned)
                : $cleaned,
            'where' => $where,
            'tag' => $tag,
            'raw' => $raw,
        ];
    }

    private function extractTagName(string $rawMessage): ?string
    {
        if (preg_match("/Element '(?:\{[^}]+\})?([^']+)'/", $rawMessage, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function detectParentContext(?string $xml, ?int $line): ?string
    {
        if ($xml === null || $xml === '' || $line === null || $line <= 0) {
            return null;
        }

        $lines = preg_split('/\R/', $xml);
        if ($lines === false || $line > count($lines)) {
            return null;
        }

        $contextTags = [
            'contact-formation',
            'coordonnees-organisme',
            'contact-organisme',
            'adresse-inscription',
            'adresse-information',
        ];
        $stack = [];
        $limit = min($line, count($lines));

        for ($i = 0; $i < $limit; $i++) {
            $content = $lines[$i];
            if (preg_match_all('/<(\/?)([A-Za-z0-9_-]+)(?:\s[^>]*)?(\/?)>/', $content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $isClosing = $match[1] === '/';
                    $tagName = $match[2];
                    $isSelfClosing = $match[3] === '/';
                    if ($isSelfClosing) {
                        continue;
                    }
                    if ($isClosing) {
                        for ($j = count($stack) - 1; $j >= 0; $j--) {
                            if ($stack[$j] === $tagName) {
                                array_splice($stack, $j);
                                break;
                            }
                        }
                    } else {
                        $stack[] = $tagName;
                    }
                }
            }
        }

        for ($j = count($stack) - 1; $j >= 0; $j--) {
            if (in_array($stack[$j], $contextTags, true)) {
                return $stack[$j];
            }
        }

        return null;
    }

    private function resolveWhere(?string $tag, ?string $context, ?string $defaultWhere): ?string
    {
        return match ($tag) {
            'courriel' => match ($context) {
                'coordonnees-organisme' => 'Fiche de la composante d\'inscription (ou porteuse) → champ Mail contact (onglet « Admission & inscription » pour changer la composante).',
                'contact-organisme' => 'Onglet « Admission & inscription » du parcours → section Contacts du parcours (champ Email).',
                'contact-formation' => 'Fiche utilisateur du responsable / co-responsable (onglet « Présentation parcours » ou fiche formation).',
                default => $defaultWhere,
            },
            'urlweb' => match ($context) {
                'coordonnees-organisme' => 'Fiche de la composante d\'inscription (ou porteuse) → champ URL du site.',
                default => $defaultWhere,
            },
            'numtel', 'adresse', 'ligne', 'codepostal', 'ville', 'denomination' => match ($context) {
                'coordonnees-organisme' => 'Fiche de la composante d\'inscription (ou porteuse) → Adresse / Téléphone.',
                'contact-organisme' => 'Onglet « Admission & inscription » du parcours → section Contacts du parcours.',
                'adresse-inscription', 'adresse-information' => 'Paramètres généraux de l\'établissement.',
                default => $defaultWhere,
            },
            default => $defaultWhere,
        };
    }

    private function resolveSubject(?string $tag, ?string $context, ?string $defaultLabel): string
    {
        $base = $defaultLabel ?? ($tag !== null ? sprintf('Le champ XML « %s »', $tag) : 'Le champ XML');

        return match ($tag) {
            'courriel' => match ($context) {
                'coordonnees-organisme' => "Le courriel de la composante d'inscription / porteuse",
                'contact-organisme' => "Le courriel d'un contact du parcours",
                'contact-formation' => "Le courriel d'un responsable pédagogique (formation ou parcours)",
                default => "L'adresse courriel d'un contact ou d'une composante",
            },
            'urlweb' => match ($context) {
                'coordonnees-organisme' => "L'URL du site web de la composante d'inscription / porteuse",
                default => "L'URL du site web",
            },
            'numtel' => match ($context) {
                'coordonnees-organisme' => "Le numéro de téléphone de la composante d'inscription / porteuse",
                'contact-organisme' => "Le numéro de téléphone d'un contact du parcours",
                default => 'Le numéro de téléphone',
            },
            'adresse', 'ligne', 'codepostal', 'ville', 'denomination' => match ($context) {
                'coordonnees-organisme' => sprintf("%s de la composante d'inscription / porteuse", $base),
                'contact-organisme' => sprintf("%s d'un contact du parcours", $base),
                'adresse-inscription', 'adresse-information' => sprintf("%s de l'établissement", $base),
                default => $base,
            },
            default => $base,
        };
    }
}
