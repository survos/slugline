<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests\Lantern;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Lantern\Catalog;
use Survos\Slugline\Lantern\Lantern;
use Survos\Slugline\Lantern\Script;
use Survos\Slugline\Xml\Mapper;

/** The Mapper's own guarantees, apart from any one file. */
final class MapperTest extends TestCase
{
    public function testOneMapperRefusesTwoMeaningsForOneName(): void
    {
        // a script's title page has a <source> line; a catalog has <source> entries
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('<source>');

        new Mapper(Lantern::NS, [Script::class, Catalog::class]);
    }

    public function testSpaceBetweenInlineElementsSurvivesReading(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <script xmlns="https://survos.com/ns/lantern/1" vocabulary="slugline/1" assets="x" status="draft">
              <title>T</title>
              <scene id="01">
                <line id="01a" speaker="EDWARD">Not after a <u>thousand</u> <u>times</u>.</line>
              </scene>
            </script>
            XML;

        self::assertSame($xml."\n", Lantern::write(Lantern::read($xml."\n")));
    }

    public function testSourceLineOnATitlePageStaysText(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <script xmlns="https://survos.com/ns/lantern/1" vocabulary="slugline/1" assets="x" status="draft">
              <title>T</title>
              <source>Based on the novel</source>
              <scene id="01">
                <shot id="01a">
                  A field.
                </shot>
              </scene>
            </script>

            XML;

        $script = Lantern::read($xml);
        self::assertInstanceOf(Script::class, $script);
        self::assertSame('Based on the novel', $script->source);
        self::assertSame([], Lantern::validate($xml));
    }
}
