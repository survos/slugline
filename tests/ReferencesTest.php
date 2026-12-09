<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Catalog;
use Survos\Slugline\Linter;
use Survos\Slugline\Parser;
use Survos\Slugline\References;
use Survos\Slugline\Writer;

final class ReferencesTest extends TestCase
{
    private const SCRIPT = <<<'FOUNTAIN'
        Title: Test
        Citations: required

        .One #01#

        NARRATOR (V.O.)
        It cost $2.9 million.[[cite=C]] The bill passed, 52 to 46.[[cite=I6 page="3, col. 2" quote="52 to 46"]][[footnote="The Senate vote is not reported."]] The desks are still in use.[[id=01b cite=C spoken="It cost two point nine million dollars."]]

        .Two #02#

        NARRATOR (V.O.)
        He asked for a residence.[[cite=I4]] Today the governors live at Terrace Hill.[[id=01c]]
        FOUNTAIN;

    public function testInlineNotesKeepTheirPlaceAndStayOutOfTheText(): void
    {
        $line = (new Parser())->parse(self::SCRIPT)->scenes[0]->elements[0];

        self::assertSame('It cost $2.9 million. The bill passed, 52 to 46. The desks are still in use.', $line->text);
        self::assertSame('01b', $line->id());
        // An inline reference's quote= is not the line's pull quote.
        self::assertNull($line->annotation()->get('quote'));
        self::assertSame(['C', 'I6'], $line->cites());

        $at = array_map(static fn (array $c): string => substr($line->text, 0, $c['at']), $line->citations());
        self::assertSame(['It cost $2.9 million.', 'It cost $2.9 million. The bill passed, 52 to 46.', 'It cost $2.9 million. The bill passed, 52 to 46.', $line->text], $at);
    }

    public function testSourcesAreNumberedByFirstUseAndNotesLettered(): void
    {
        $script = (new Parser())->parse(self::SCRIPT);
        $refs = new References($script);
        $first = $script->scenes[0]->elements[0];
        $second = $script->scenes[1]->elements[0];

        self::assertSame([
            ['text' => 'It cost $2.9 million.'],
            ['ref' => 1, 'key' => 'C', 'page' => null],
            ['text' => ' The bill passed, 52 to 46.'],
            ['ref' => 2, 'key' => 'I6', 'page' => '3, col. 2'],
            ['note' => 'a'],
            ['text' => ' The desks are still in use.'],
            ['ref' => 1, 'key' => 'C', 'page' => null],
        ], $refs->segments($first));
        self::assertSame(['C', 'I6', 'I4'], array_column($refs->references(), 'key'));
        self::assertSame(['3, col. 2'], $refs->references()[1]['pages']);
        self::assertSame(['52 to 46'], $refs->references()[1]['quotes']);
        self::assertSame(2, $refs->references()[0]['uses']);
        self::assertSame([['label' => 'a', 'text' => 'The Senate vote is not reported.', 'refs' => []]], $refs->notes());
        self::assertSame('Today the governors live at Terrace Hill.', References::uncited($second));
        self::assertNull(References::uncited($first));
    }

    public function testTheWriterPutsInlineReferencesBack(): void
    {
        $script = (new Parser())->parse(self::SCRIPT);
        $again = (new Parser())->parse((new Writer())->write($script));

        $a = $script->scenes[0]->elements[0];
        $b = $again->scenes[0]->elements[0];
        self::assertSame($a->text, $b->text);
        self::assertSame($a->citations(), $b->citations());
        self::assertSame($a->id(), $b->id());
    }

    public function testLintWarnsOnNarrationNoCitationCovers(): void
    {
        $catalog = new Catalog(sources: ['C' => ['label' => 'C'], 'I6' => ['label' => 'I6'], 'I4' => ['label' => 'I4']]);
        $messages = array_map(static fn ($p): string => $p->message, (new Linter())->lint((new Parser())->parse(self::SCRIPT), catalog: $catalog));

        self::assertSame(['No citation covers "Today the governors live at Terrace Hill."; cite it inline ([[cite=...]]) after the sentence it rests on.'], $messages);
    }
}
