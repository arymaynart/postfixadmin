<?php

/**
 * mARTdesign: the interface texts have English underneath the chosen language (language_texts() in
 * functions.inc.php), and the fork keeps English and Brazilian Portuguese complete. A language that
 * lacks a text (the other languages do not have the fork's texts) shows it in English, not empty.
 */
class LanguageFallbackTest extends \PHPUnit\Framework\TestCase
{
    /** @return string[] the keys set in a language file */
    private static function keysOf(string $language): array
    {
        $text = (string) file_get_contents(__DIR__ . '/../languages/' . $language . '.lang');
        preg_match_all('/^\$PALANG\[\'([^\']+)\'\]\s*=/m', $text, $m);
        return array_values(array_unique($m[1]));
    }

    public function testEnglishAndBrazilianPortugueseHaveTheSameKeys(): void
    {
        $en = self::keysOf('en');
        $pt = self::keysOf('pt-br');
        $this->assertSame([], array_values(array_diff($pt, $en)), 'texts in pt-br.lang missing in en.lang');
        $this->assertSame([], array_values(array_diff($en, $pt)), 'texts in en.lang missing in pt-br.lang');
    }

    public function testEverySupportedLanguageHasEveryEnglishText(): void
    {
        global $supported_languages;
        $this->assertNotEmpty($supported_languages);
        $en = language_texts('en');
        foreach (array_keys($supported_languages) as $language) {
            $texts = language_texts($language);
            $missing = array_diff(array_keys($en), array_keys($texts));
            $this->assertSame([], array_values($missing), "texts missing in $language");
        }
    }

    public function testTheChosenLanguageWinsAndEnglishFillsTheGaps(): void
    {
        $en = language_texts('en');
        $es = language_texts('es');
        $esOwn = self::keysOf('es');

        // a text Spanish has stays in Spanish
        $this->assertContains('pLogin_button', $esOwn);
        global $CONF; # used by some texts of the language files
        $PALANG = [];
        require __DIR__ . '/../languages/es.lang';
        $this->assertSame($PALANG['pLogin_button'], $es['pLogin_button']);

        // a text of the fork (absent from es.lang) comes in English
        $this->assertNotContains('pLogin_title', $esOwn);
        $this->assertSame($en['pLogin_title'], $es['pLogin_title']);
        $this->assertNotSame('', $es['pLogin_title']);
    }

    public function testUnknownLanguageGivesEnglish(): void
    {
        $en = language_texts('en');
        $this->assertSame($en, language_texts('xx'));
        $this->assertSame($en, language_texts('../en'));
        $this->assertSame($en, language_texts(''));
    }
}
