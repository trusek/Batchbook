<?php

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * English is the source language and the translation key, so a forgotten Polish translation would show up in the Polish
 * interface as English text without any error.
 */
final class TranslationsTest extends AppWebTestCase
{
    #[DataProvider('domains')]
    public function testEveryTextHasPolishTranslation(string $domain): void
    {
        $result = $this->console(['command' => 'debug:translation', 'locale' => 'pl', '--only-missing' => true, '--domain' => $domain]);

        self::assertSame(0, $result['exitCode'], $result['output']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'texts' => ['messages'];
        yield 'form errors' => ['validators'];
    }
}
