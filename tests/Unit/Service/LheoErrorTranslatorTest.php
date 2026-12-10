<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\LheoErrorTranslator;
use PHPUnit\Framework\TestCase;

final class LheoErrorTranslatorTest extends TestCase
{
    public function testTranslatesModalitesEnseignement99Clearly(): void
    {
        $translator = new LheoErrorTranslator();

        $detail = $translator->translateDetailed(
            "Element '{http://lheo.gouv.fr/2.3}modalites-enseignement': [facet 'enumeration'] The value '99' is not an element of the set {'0', '1', '2'}."
        );

        self::assertSame('modalites-enseignement', $detail['tag']);
        self::assertStringContainsString('Non défini', $detail['message']);
        self::assertStringContainsString('Descriptif', (string)$detail['where']);
    }

    public function testTranslatesCourrielWithXmlParentContext(): void
    {
        $translator = new LheoErrorTranslator();
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<lheo>
  <offres>
    <formation>
      <organisme-formation-responsable>
        <coordonnees-organisme>
          <coordonnees>
            <courriel></courriel>
          </coordonnees>
        </coordonnees-organisme>
        <contact-organisme>
          <coordonnees>
            <courriel></courriel>
          </coordonnees>
        </contact-organisme>
      </organisme-formation-responsable>
    </formation>
  </offres>
</lheo>
XML;

        $raw = "Element '{http://lheo.gouv.fr/2.3}courriel': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '3'.";

        $composante = $translator->translateDetailed($raw, $xml, 8);
        self::assertStringContainsString('composante', mb_strtolower($composante['message']));
        self::assertStringContainsString('Mail contact', (string)$composante['where']);

        $contact = $translator->translateDetailed($raw, $xml, 13);
        self::assertStringContainsString('contact du parcours', mb_strtolower($contact['message']));
        self::assertStringContainsString('Admission', (string)$contact['where']);
    }

    public function testTranslatesUnknownTagWithoutRawNamespaceUri(): void
    {
        $translator = new LheoErrorTranslator();

        $translated = $translator->translate(
            "Element '{http://lheo.gouv.fr/2.3}champ-specifique': [facet 'maxLength'] The value has a length of '120'; this exceeds the allowed maximum length of '50'."
        );

        self::assertStringNotContainsString('http://lheo.gouv.fr/2.3', $translated);
        self::assertStringContainsString('120', $translated);
        self::assertStringContainsString('50', $translated);
    }

    public function testCatalogContainsExpectedCoreTags(): void
    {
        $translator = new LheoErrorTranslator();
        $catalog = $translator->getCatalog();

        foreach (['modalites-enseignement', 'code-niveau-entree', 'contact-formation', 'contact-organisme', 'courriel', 'urlweb', 'code-ROME'] as $tag) {
            self::assertArrayHasKey($tag, $catalog);
            self::assertNotSame('', $catalog[$tag]['label']);
            self::assertNotSame('', $catalog[$tag]['where']);
        }
    }
}
