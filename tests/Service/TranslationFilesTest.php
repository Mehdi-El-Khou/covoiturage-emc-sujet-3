<?php

namespace App\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

/**
 * Chaque fichier de traduction doit être accepté par le chargeur Symfony,
 * qui refuse notamment les clés YAML en double.
 */
final class TranslationFilesTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function files(): iterable
    {
        $dir = \dirname(__DIR__, 2).'/translations';
        foreach (glob($dir.'/*.yaml') ?: [] as $file) {
            $base = basename($file, '.yaml');
            [$domain, $locale] = explode('.', $base, 2);
            yield $base => [$file, $locale, $domain];
        }
    }

    #[DataProvider('files')]
    public function testTranslationFileLoadsWithoutError(string $file, string $locale, string $domain): void
    {
        $catalogue = (new YamlFileLoader())->load($file, $locale, $domain);

        self::assertNotEmpty($catalogue->all($domain), sprintf('%s ne contient aucune clé.', $file));
    }
}
