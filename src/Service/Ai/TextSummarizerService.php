<?php

declare(strict_types=1);

namespace App\Service\Ai;

use Psr\Log\LoggerInterface;

final class TextSummarizerService
{
    private const array ALLOWED_HTML_TAGS = ['div', 'p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li'];

    public function __construct(
        private readonly LlmClient        $llmClient,
        private readonly ?LoggerInterface $logger = null,
    )
    {
    }

    public function isConfigured(): bool
    {
        return $this->llmClient->isConfigured();
    }

    /**
     * Résume un texte long pour qu'il respecte strictement $maxLength caractères
     * (balises HTML comprises lorsque $isHtml vaut true).
     *
     * @return array{
     *     summary: string,
     *     length: int,
     *     maxLength: int,
     *     isHtml: bool,
     *     model: string,
     *     wasTruncated: bool
     * }
     */
    public function summarize(
        string  $sourceText,
        int     $maxLength,
        bool    $isHtml = false,
        ?string $fieldLabel = null,
        ?string $instructions = null,
    ): array
    {
        $sourceText = trim($sourceText);
        if ($sourceText === '') {
            throw new \InvalidArgumentException('Le texte source à résumer est vide.');
        }

        if ($maxLength < 50) {
            throw new \InvalidArgumentException('La taille maximale doit être d\'au moins 50 caractères.');
        }

        // Marge de sécurité pour l'encapsulation HTML effectuée par Trix lors du loadHTML()
        $targetBudget = $isHtml
            ? max(50, $maxLength - min(150, (int)floor($maxLength * 0.08)))
            : max(50, $maxLength - min(50, (int)floor($maxLength * 0.03)));

        $messages = $this->buildPrompt($sourceText, $maxLength, $targetBudget, $isHtml, $fieldLabel, $instructions);

        // Estimation généreuse des tokens de sortie (1 token ≈ 3-4 caractères en français)
        $maxTokens = max(300, min(4000, (int)ceil($maxLength / 2.2)));

        $response = $this->llmClient->chatCompletion($messages, temperature: 0.2, maxTokens: $maxTokens, timeout: 30.0);
        $summary = $this->normalizeOutput($response['content'], $isHtml);

        // Si le LLM a dépassé la limite (souvent à cause des balises HTML), on lui demande une passe de réduction.
        if (mb_strlen($summary) > $maxLength) {
            $this->logger?->info('Résumé IA au-dessus de la limite ({len}/{max}), tentative de réduction.', [
                'len' => mb_strlen($summary),
                'max' => $maxLength,
            ]);

            $retryMessages = [
                [
                    'role' => 'system',
                    'content' => $isHtml
                        ? 'Tu es un assistant éditorial universitaire. Tu renvoies uniquement du HTML simple et valide (balises autorisées : p, div, br, strong, em, ul, ol, li), sans markdown ni commentaire.'
                        : 'Tu es un assistant éditorial universitaire. Tu renvoies uniquement du texte brut, sans markdown ni commentaire.',
                ],
                [
                    'role' => 'user',
                    'content' => sprintf(
                        "Le texte ci-dessous fait %d caractères%s, ce qui dépasse la limite stricte de %d caractères.\n"
                        . "Raccourcis-le pour qu'il fasse AU MAXIMUM %d caractères%s tout en conservant les informations essentielles et en restant complet et cohérent.\n\n%s",
                        mb_strlen($summary),
                        $isHtml ? ' (balises HTML incluses)' : '',
                        $maxLength,
                        $targetBudget,
                        $isHtml ? ' (balises HTML incluses)' : '',
                        $summary
                    ),
                ],
            ];

            $retryResponse = $this->llmClient->chatCompletion($retryMessages, temperature: 0.1, maxTokens: $maxTokens, timeout: 25.0);
            $summary = $this->normalizeOutput($retryResponse['content'], $isHtml);
        }

        $wasTruncated = false;
        if (mb_strlen($summary) > $maxLength) {
            $summary = $isHtml
                ? $this->truncateHtmlSafely($summary, $maxLength)
                : $this->truncatePlainTextSafely($summary, $maxLength);
            $wasTruncated = true;
        }

        return [
            'summary' => $summary,
            'length' => mb_strlen($summary),
            'maxLength' => $maxLength,
            'isHtml' => $isHtml,
            'model' => $response['model'],
            'wasTruncated' => $wasTruncated,
        ];
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function buildPrompt(
        string  $sourceText,
        int     $maxLength,
        int     $targetBudget,
        bool    $isHtml,
        ?string $fieldLabel,
        ?string $instructions,
    ): array
    {
        $contextLine = $fieldLabel !== null && trim($fieldLabel) !== ''
            ? sprintf('Champ cible du dossier de formation : « %s ».', trim($fieldLabel))
            : 'Champ descriptif d\'une maquette ou fiche matière universitaire.';

        $instructionsLine = $instructions !== null && trim($instructions) !== ''
            ? sprintf("\nConsigne complémentaire de l'utilisateur : %s", trim($instructions))
            : '';

        if ($isHtml) {
            $formatRules = <<<'TXT'
Contraintes de format :
- Réponds UNIQUEMENT en HTML simple compatible avec l'éditeur Trix (balises autorisées : <p>, <div>, <br>, <strong>, <em>, <ul>, <ol>, <li>).
- N'utilise JAMAIS de Markdown (pas de ```, pas de **, pas de #).
- N'ajoute ni attributs (style, class…), ni balises <html>/<body>/<head>, ni titres <h1>-<h6>.
- IMPORTANT : Les balises HTML (<p>, <li>, <strong>, etc.) comptent dans la limite de caractères !
TXT;
        } else {
            $formatRules = <<<'TXT'
Contraintes de format :
- Réponds UNIQUEMENT en texte brut (aucune balise HTML, aucun Markdown, pas de **, pas de #, pas de ```).
- Utilise des retours à la ligne simples si nécessaire pour aérer.
TXT;
        }

        $systemPrompt = <<<TXT
Tu es un assistant éditorial spécialisé dans l'enseignement supérieur français (maquettes de formation, fiches matières, parcours).
Ta mission est de synthétiser et reformuler fidèlement un texte fourni par l'utilisateur pour qu'il respecte impérativement une limite de taille stricte.
Ne invente aucune information absente du texte source. Rédige en français clair, académique et structuré.
{$formatRules}
TXT;

        $userPrompt = sprintf(
            "%s\n"
            . "Limite maximale absolue du champ : %d caractères%s.\n"
            . "Objectif de longueur conseillé : environ %d caractères maximum pour garder une marge de sécurité.\n"
            . "%s\n\n"
            . "Texte source à résumer :\n\"\"\"\n%s\n\"\"\"",
            $contextLine,
            $maxLength,
            $isHtml ? ' (balises HTML incluses)' : '',
            $targetBudget,
            $instructionsLine,
            $sourceText
        );

        return [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ];
    }

    public function normalizeOutput(string $raw, bool $isHtml): string
    {
        $text = trim($raw);

        // Retire d'éventuels blocs Markdown ```html ... ```
        if (preg_match('/^```(?:html|text|markdown)?\s*\R(.*?)\R```$/is', $text, $matches) === 1) {
            $text = trim($matches[1]);
        }

        if (!$isHtml) {
            $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plain = preg_replace("/\r\n|\r/", "\n", $plain) ?? $plain;
            $plain = preg_replace("/\n{3,}/", "\n\n", $plain) ?? $plain;

            return trim($plain);
        }

        // Nettoyage HTML minimal : on ne garde que les balises Trix sûres, sans attributs
        $allowedTagList = '<' . implode('><', self::ALLOWED_HTML_TAGS) . '>';
        $clean = strip_tags($text, $allowedTagList);
        $clean = preg_replace('/<([a-z0-9]+)\b[^>]*>/i', '<$1>', $clean) ?? $clean;
        $clean = preg_replace("/\r\n|\r/", "\n", $clean) ?? $clean;
        $clean = preg_replace("/>\s+\n\s+</", ">\n<", $clean) ?? $clean;

        return trim($clean);
    }

    public function truncateHtmlSafely(string $html, int $maxLength): string
    {
        if (mb_strlen($html) <= $maxLength) {
            return $html;
        }

        // Tokenize HTML tags and text nodes
        $tokens = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($tokens === false) {
            return $this->truncatePlainTextSafely(strip_tags($html), $maxLength);
        }

        $voidTags = ['br', 'hr', 'img'];
        $openTags = [];
        $output = '';

        foreach ($tokens as $token) {
            if (str_starts_with($token, '<') && str_ends_with($token, '>')) {
                if (preg_match('/^<\/([a-z0-9]+)>$/i', $token, $m) === 1) {
                    $tag = strtolower($m[1]);
                    $closingReserve = $this->closingTagsLength($openTags);
                    if (mb_strlen($output . $token) + ($closingReserve - mb_strlen('</' . $tag . '>')) <= $maxLength) {
                        $output .= $token;
                        $pos = array_search($tag, array_reverse($openTags, true), true);
                        if ($pos !== false) {
                            unset($openTags[$pos]);
                            $openTags = array_values($openTags);
                        }
                    }
                    continue;
                }

                if (preg_match('/^<([a-z0-9]+)\b[^>]*\/?>$/i', $token, $m) === 1) {
                    $tag = strtolower($m[1]);
                    $isVoid = in_array($tag, $voidTags, true) || str_ends_with($token, '/>');
                    $extraClosing = $isVoid ? 0 : mb_strlen('</' . $tag . '>');
                    if (mb_strlen($output . $token) + $this->closingTagsLength($openTags) + $extraClosing <= $maxLength) {
                        $output .= $token;
                        if (!$isVoid) {
                            $openTags[] = $tag;
                        }
                    } else {
                        break;
                    }
                    continue;
                }
            }

            $closingReserve = $this->closingTagsLength($openTags);
            $available = $maxLength - mb_strlen($output) - $closingReserve;
            if ($available <= 0) {
                break;
            }

            if (mb_strlen($token) <= $available) {
                $output .= $token;
            } else {
                $truncated = $this->truncatePlainTextSafely($token, $available);
                $output .= $truncated;
                break;
            }
        }

        // Ferme les balises encore ouvertes dans l'ordre inverse
        foreach (array_reverse($openTags) as $tag) {
            $closing = '</' . $tag . '>';
            if (mb_strlen($output . $closing) <= $maxLength) {
                $output .= $closing;
            }
        }

        // Ultime garde-fou
        if (mb_strlen($output) > $maxLength) {
            return $this->truncatePlainTextSafely(strip_tags($output), $maxLength);
        }

        return $output;
    }

    public function truncatePlainTextSafely(string $text, int $maxLength): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        if ($maxLength <= 3) {
            return mb_substr($text, 0, $maxLength);
        }

        $slice = mb_substr($text, 0, $maxLength - 1);
        $lastSpace = mb_strrpos($slice, ' ');
        if ($lastSpace !== false && $lastSpace > (int)($maxLength * 0.7)) {
            $slice = mb_substr($slice, 0, $lastSpace);
        }

        return rtrim($slice, " \t\n\r.,;:") . '…';
    }

    /**
     * @param list<string> $openTags
     */
    private function closingTagsLength(array $openTags): int
    {
        $len = 0;
        foreach ($openTags as $tag) {
            $len += mb_strlen('</' . $tag . '>');
        }

        return $len;
    }
}
