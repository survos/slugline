<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests\Lantern;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Survos\Slugline\Lantern\Catalog;
use Survos\Slugline\Lantern\CatalogKeys;
use Survos\Slugline\Lantern\Lantern;
use Survos\Slugline\Lantern\Line;
use Survos\Slugline\Lantern\Script;
use Survos\Slugline\Lantern\Site;

/** Lantern files read into the classes, write back byte for byte, and pass the schema generated from them. */
final class LanternTest extends TestCase
{
    private const string DIR = __DIR__.'/../fixtures/lantern';

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        foreach (glob(self::DIR.'/*.xml') ?: [] as $f) {
            yield basename($f) => [$f];
        }
    }

    #[DataProvider('files')]
    public function testFilePassesTheSchemaAndWritesBackByteForByte(string $file): void
    {
        $xml = (string) file_get_contents($file);

        self::assertSame([], Lantern::validate($xml));
        self::assertSame($xml, Lantern::write(Lantern::read($xml)));
    }

    public function testReadsEachRootIntoItsClass(): void
    {
        self::assertInstanceOf(Script::class, Lantern::read((string) file_get_contents(self::DIR.'/staying-rural.lantern.xml')));
        self::assertInstanceOf(Catalog::class, Lantern::read((string) file_get_contents(self::DIR.'/xmas-catalog.lantern.xml')));
        self::assertInstanceOf(Site::class, Lantern::read((string) file_get_contents(self::DIR.'/index.xml')));
    }

    public function testScriptReadsIntoTypedObjects(): void
    {
        $script = Lantern::read((string) file_get_contents(self::DIR.'/staying-rural.lantern.xml'));
        self::assertInstanceOf(Script::class, $script);
        $scenes = iterator_to_array($script->scenes(), false);
        self::assertCount(15, $scenes);
        $lines = array_filter(array_merge(...array_map(fn ($s) => $s->items, $scenes)), fn ($i) => $i instanceof Line);
        self::assertCount(34, $lines);
    }

    public function testOneSentenceEditIsOneLineOfDiff(): void
    {
        $xml = (string) file_get_contents(self::DIR.'/staying-rural.lantern.xml');
        $script = Lantern::read($xml);
        self::assertInstanceOf(Script::class, $script);
        foreach ($script->scenes() as $scene) {
            foreach ($scene->items as $item) {
                if ($item instanceof Line && \is_string($item->content[0] ?? null) && str_contains($item->content[0], '. ')) {
                    $item->content[0] = (string) preg_replace('/^[^.]+\./', 'A different first sentence.', $item->content[0]);
                    break 2;
                }
            }
        }
        $after = Lantern::write($script);
        $changed = array_diff_assoc(explode("\n", $after), explode("\n", $xml));

        self::assertSame(substr_count($xml, "\n"), substr_count($after, "\n"));
        self::assertCount(1, $changed);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function mistakes(): iterable
    {
        yield 'misspelled attribute' => ['move="', 'mvoe="', 'Invalid attribute mvoe'];
        yield 'value outside the vocabulary' => ['ext="V.O."', 'ext="VO"', 'Invalid attribute ext'];
        yield 'missing speaker' => ['<line id="03d" speaker="NARRATOR"', '<line id="03d"', 'line failed to validate attributes'];
        yield 'unknown element' => ['</line>', '<sound ref="x"/></line>', 'Did not expect element sound'];
        yield 'unclosed element' => ['</line>', '', 'mismatch'];
    }

    #[DataProvider('mistakes')]
    public function testSchemaRejectsMistakesWithTheReason(string $from, string $to, string $reason): void
    {
        $xml = (string) file_get_contents(self::DIR.'/staying-rural.lantern.xml');
        $pos = strpos($xml, $from);
        self::assertNotFalse($pos);
        $bad = substr_replace($xml, $to, $pos, \strlen($from));

        self::assertStringContainsString($reason, implode("\n", Lantern::validate($bad)));
    }

    public function testRelationsResolveAgainstTheCatalogAndScriptLinksAgainstTheSite(): void
    {
        $script = Lantern::read((string) file_get_contents(self::DIR.'/christmas-facing-west.lantern.xml'));
        self::assertInstanceOf(Script::class, $script);
        $known = CatalogKeys::fromOmc(__DIR__.'/../fixtures/omc-xmas');

        $unresolved = Lantern::unresolved($script, $known);
        self::assertNotSame([], $unresolved, 'the fixture catalog lacks the teaser\'s music, by key');
        foreach ($unresolved as $u) {
            self::assertStringContainsString('mus:', $u);
        }

        $known['mus']['theme'] = true;
        self::assertSame([], Lantern::unresolved($script, $known));
    }

    public function testSiteManifestListsScriptKeys(): void
    {
        $site = Lantern::read((string) file_get_contents(self::DIR.'/index.xml'));
        self::assertInstanceOf(Site::class, $site);

        self::assertArrayHasKey('staying-rural', CatalogKeys::scripts($site));
    }

    public function testSchemaStartsWithAnyRoot(): void
    {
        self::assertStringContainsString('<start><choice><ref name="script"/><ref name="catalog"/><ref name="site"/></choice></start>', Lantern::schema());
    }
}
