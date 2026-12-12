<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests\Lantern;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Lantern\Bold;
use Survos\Slugline\Lantern\FountainToLantern;
use Survos\Slugline\Lantern\L;
use Survos\Slugline\Lantern\Lantern;
use Survos\Slugline\Lantern\Line;

/** Annotated Fountain converts to Lantern that passes the schema, and what has no place is reported. */
final class FountainToLanternTest extends TestCase
{
    public function testFictionFixtureConvertsValidAndStable(): void
    {
        $c = (new FountainToLantern())->convertString((string) file_get_contents(__DIR__.'/../fixtures/christmas-facing-west-film.fountain'), 'xmas');
        $xml = Lantern::write($c->script);

        self::assertSame([], Lantern::validate($xml));
        self::assertTrue(Lantern::isFormatted($xml));
        self::assertArrayHasKey('[[def char:…]] (belongs in the catalog)', $c->summary());
    }

    public function testVerseTransitionsEmphasisAndInlineSources(): void
    {
        $fountain = <<<'FOUNTAIN'
            Title: Test
            Assets: t

            INT. ROOM - DAY

            CLEMENTINE
            ~I used to know the stars
            and all their **names**

            She stops. [[cite=R4 page=2]] Then goes on.

            SMASH CUT TO:

            FOUNTAIN;
        $c = (new FountainToLantern())->convertString($fountain, 't');
        $xml = Lantern::write($c->script);
        self::assertSame([], Lantern::validate($xml), $xml);

        $items = iterator_to_array($c->script->scenes(), false)[0]->items;
        $line = array_values(array_filter($items, fn ($i) => $i instanceof Line))[0];
        self::assertInstanceOf(L::class, $line->content[0]);
        self::assertTrue($line->content[0]->sung);
        self::assertNull($line->content[1]->sung);
        self::assertInstanceOf(Bold::class, $line->content[1]->content[1]);

        self::assertStringContainsString('<cite ref="R4" page="2"/>', $xml);
        self::assertStringContainsString('<transition cut="smash">SMASH CUT TO:</transition>', $xml);
    }
}
