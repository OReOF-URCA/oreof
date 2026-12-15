<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ai;

use App\Service\Ai\LlmClient;
use App\Service\Ai\TextSummarizerService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class TextSummarizerServiceTest extends TestCase
{
    public function testSummarizePlainTextWithinLimit(): void
    {
        $mockResponse = new MockResponse(json_encode([
            'choices' => [
                ['message' => ['content' => 'Résumé concis adapté à la fiche formation.']],
            ],
        ], JSON_THROW_ON_ERROR));

        $service = $this->createService(new MockHttpClient([$mockResponse]));
        $result = $service->summarize('Un très long texte universitaire...', 120, isHtml: false, fieldLabel: 'Prérequis');

        self::assertSame('Résumé concis adapté à la fiche formation.', $result['summary']);
        self::assertSame(mb_strlen('Résumé concis adapté à la fiche formation.'), $result['length']);
        self::assertSame(120, $result['maxLength']);
        self::assertFalse($result['isHtml']);
        self::assertFalse($result['wasTruncated']);
    }

    private function createService(MockHttpClient $httpClient): TextSummarizerService
    {
        $llmClient = new LlmClient(
            httpClient: $httpClient,
            etablissementRepository: null,
            envAiUrl: 'https://llm.example.test/v1',
            envAiKey: 'sk-test',
            envAiModel: 'test-model',
        );

        return new TextSummarizerService($llmClient);
    }

    public function testSummarizeHtmlStripsUnsafeTagsAndMarkdownFences(): void
    {
        $llmOutput = "```html\n<p class=\"lead\" onclick=\"alert(1)\">Présentation <strong>claire</strong>.</p><script>bad()</script><ul><li>Point 1</li></ul>\n```";
        $mockResponse = new MockResponse(json_encode([
            'choices' => [
                ['message' => ['content' => $llmOutput]],
            ],
        ], JSON_THROW_ON_ERROR));

        $service = $this->createService(new MockHttpClient([$mockResponse]));
        $result = $service->summarize('Texte source très long...', 500, isHtml: true);

        self::assertSame('<p>Présentation <strong>claire</strong>.</p>bad()<ul><li>Point 1</li></ul>', $result['summary']);
        self::assertTrue($result['isHtml']);
        self::assertLessThanOrEqual(500, $result['length']);
        self::assertFalse($result['wasTruncated']);
    }

    public function testSummarizeRetriesAndTruncatesHtmlSafelyWhenOverLimit(): void
    {
        $tooLong = '<p>' . str_repeat('Mot ', 40) . '</p>';
        $stillTooLong = '<p>' . str_repeat('Mot ', 30) . '</p>';

        $httpClient = new MockHttpClient([
            new MockResponse(json_encode(['choices' => [['message' => ['content' => $tooLong]]]], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['choices' => [['message' => ['content' => $stillTooLong]]]], JSON_THROW_ON_ERROR)),
        ]);

        $service = $this->createService($httpClient);
        $result = $service->summarize('Texte très long...', 80, isHtml: true);

        self::assertTrue($result['wasTruncated']);
        self::assertLessThanOrEqual(80, mb_strlen($result['summary']));
        self::assertStringStartsWith('<p>', $result['summary']);
        self::assertStringEndsWith('</p>', $result['summary']);
        self::assertSame(2, $httpClient->getRequestsCount());
    }

    public function testSummarizeRejectsEmptyText(): void
    {
        $service = $this->createService(new MockHttpClient());

        $this->expectException(\InvalidArgumentException::class);
        $service->summarize('   ', 300);
    }
}
