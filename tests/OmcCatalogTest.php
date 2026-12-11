<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Catalog;
use Survos\Slugline\Linter;
use Survos\Slugline\Omc\OmcCatalog;
use Survos\Slugline\Parser;

/** rph's Christmas, Facing West OMC catalog (fixtures/omc-xmas), read as a slugline catalog through `slugline` identifiers. */
final class OmcCatalogTest extends TestCase
{
    private const string DIR = __DIR__.'/fixtures/omc-xmas';

    public function testMapsEntityTypesToSluglineKinds(): void
    {
        $catalog = OmcCatalog::fromDirectory(self::DIR);

        self::assertSame('omc-xmas', $catalog->project);
        self::assertSame([], $catalog->problems);

        $siren = $catalog->assets['vehicle.siren-approach'];
        self::assertSame('sfx', $siren['kind']);
        self::assertSame('/media/generated/christmas-facing-west/catalog/sfx-vehicle.siren-approach.mp3', $siren['source']);
        self::assertSame('HeyGen audio catalog', $siren['credit']);
        self::assertStringContainsString('not cleared for use outside HeyGen', $siren['rights']);
        self::assertSame(['scope' => 'rph:christmas-facing-west', 'value' => 'media/142cb7a6c02be3c4'], $siren['omc']);

        self::assertSame('audio', $catalog->assets['office-hvac']['kind']);
        self::assertSame('image', $catalog->assets['ref-jess']['kind']);
        // A motion render is shown by its poster; the video stays available.
        self::assertStringEndsWith('.jpg', $catalog->assets['tesla-422-sleet']['source']);
        self::assertStringEndsWith('.mp4', $catalog->assets['tesla-422-sleet']['video']);

        // mus:theme-play is the play action of the cue theme, which has no bed of its own.
        $theme = $catalog->assets['theme'];
        self::assertSame('music', $theme['kind']);
        self::assertArrayNotHasKey('source', $theme);
        self::assertEqualsCanonicalizing(['in', 'play', 'hold', 'drop', 'swell', 'resolve'], array_keys($theme['actions']));
        self::assertArrayHasKey('source', $catalog->assets['comedy']);
        self::assertArrayHasKey('sting', $catalog->assets['comedy']['actions']);

        self::assertSame('JESS', $catalog->characters['JESS']['name']);
        self::assertArrayHasKey('PA VOLUNTEER', $catalog->characters);
        self::assertSame('Manhattan office', $catalog->entries['location']['office']['name']);
        self::assertSame('NarrativeObject', $catalog->entries['prop']['phone']['entityType']);
        self::assertArrayHasKey('jess-winter', $catalog->entries['wardrobe']);
        self::assertArrayHasKey('office-airshaft', $catalog->entries['shot']);
    }

    public function testCustomDataInTheSluglineDomainAndSources(): void
    {
        $catalog = OmcCatalog::fromEntities([
            ['entityType' => 'Character', 'name' => 'William M. Stone', 'identifier' => [['identifierScope' => 'tour', 'identifierValue' => 'character/stone'], ['identifierScope' => 'slugline', 'identifierValue' => 'char:STONE']],
                'customData' => [['domain' => 'slugline', 'value' => ['wikidata' => 'Q123', 'voice' => 'stone', 'portrait' => 'stone-portrait']]]],
            ['entityType' => 'Asset', 'name' => 'Des Moines Courier', 'identifier' => [['identifierScope' => 'tour', 'identifierValue' => 'source/c'], ['identifierScope' => 'slugline', 'identifierValue' => 'src:C']],
                'customData' => [['domain' => 'slugline', 'value' => ['url' => 'https://loc.gov/x', 'license' => 'Public domain']]]],
            ['entityType' => 'Asset', 'identifier' => [['identifierScope' => 'tour', 'identifierValue' => 'page/1'], ['identifierScope' => 'slugline', 'identifierValue' => 'page:nit-1868-p3']],
                'customData' => [['domain' => 'slugline', 'value' => ['source' => 'https://tile.loc.gov/iiif/p3/full/max/0/default.jpg', 'year' => 1868]]]],
        ], 'desmoines');

        self::assertSame(['wikidata' => 'Q123', 'voice' => 'stone', 'portrait' => 'stone-portrait', 'name' => 'William M. Stone'], array_diff_key($catalog->characters['STONE'], ['omc' => 1]));
        self::assertSame(['url' => 'https://loc.gov/x', 'license' => 'Public domain', 'label' => 'Des Moines Courier'], array_diff_key($catalog->sources['C'], ['omc' => 1]));
        self::assertSame('page', $catalog->assets['nit-1868-p3']['kind']);
        self::assertSame(1868, $catalog->assets['nit-1868-p3']['year']);
    }

    public function testACharacterTakesItsPortraitFromADepictionAndItsWikidataFromAnIdentifier(): void
    {
        $id = static fn (string $scope, string $value): array => ['identifierScope' => $scope, 'identifierValue' => $value];
        $catalog = OmcCatalog::fromEntities([
            ['entityType' => 'Character', 'name' => 'William M. Stone', 'identifier' => [$id('tour', 'character/stone'), $id('slugline', 'char:STONE'), $id('wikidata', 'Q2579829')],
                'Depiction' => [['entityType' => 'Depiction', 'Depicter' => ['identifier' => [$id('tour', 'image/stone-portrait')]]]],
                'customData' => [['domain' => 'slugline', 'namespace' => 'slugline.character/1', 'value' => ['voice' => 'stone']]]],
            ['entityType' => 'Character', 'name' => 'Narrator', 'identifier' => [$id('tour', 'character/narrator'), $id('slugline', 'char:NARRATOR')],
                'Depiction' => [['entityType' => 'Depiction', 'Depicter' => ['identifier' => [$id('tour', 'image/stone-portrait')]]]],
                'customData' => [['domain' => 'slugline', 'value' => ['portrait' => 'narrator-chosen']]]],
            ['entityType' => 'Asset', 'description' => 'Governor Stone', 'identifier' => [$id('tour', 'image/stone-portrait'), $id('slugline', 'img:stone-portrait')],
                'customData' => [['domain' => 'slugline', 'namespace' => 'slugline.asset/1', 'value' => ['url' => 'https://example.org/stone.jpg', 'kind' => 'image', 'year' => '1866']]]],
        ]);

        $stone = $catalog->characters['STONE'];
        self::assertSame('stone-portrait', $stone['portrait'], 'The Depicter is found even though the asset comes later.');
        self::assertSame('Q2579829', $stone['wikidata']);
        self::assertSame('stone', $stone['voice']);
        self::assertSame('narrator-chosen', $catalog->characters['NARRATOR']['portrait'], 'A portrait in the slugline data wins.');
        self::assertSame('https://example.org/stone.jpg', $catalog->assets['stone-portrait']['source']);
        self::assertSame('1866', $catalog->assets['stone-portrait']['year']);
        self::assertSame('Governor Stone', $catalog->assets['stone-portrait']['label']);
    }

    public function testAMapIsAPictureAScriptPlacesWithImg(): void
    {
        $catalog = OmcCatalog::fromEntities([
            ['entityType' => 'Asset', 'description' => 'Rappahannock and Loudoun, 1950-2020', 'identifier' => [['identifierScope' => 'tour', 'identifierValue' => 'map/growth'], ['identifierScope' => 'slugline', 'identifierValue' => 'img:va-growth']],
                'customData' => [['domain' => 'slugline', 'namespace' => 'slugline.asset/1', 'value' => [
                    'kind' => 'map', 'url' => '/maps/us-counties-10m.json', 'credit' => 'U.S. Census Bureau',
                    'map' => ['area' => ['51'], 'counties' => ['51157', '51107'], 'years' => [1950, 2020], 'data' => '/maps/census/counties-51.json'],
                ]]]],
        ]);
        self::assertSame('map', $catalog->assets['va-growth']['kind']);
        self::assertSame(['51157', '51107'], $catalog->assets['va-growth']['map']['counties']);
        self::assertSame('/maps/us-counties-10m.json', $catalog->assets['va-growth']['source']);
        self::assertSame(['51157', '51107'], Catalog::resourceFromAsset($catalog->assets['va-growth'])['map']['counties']);

        $script = (new Parser())->parse("Title: A\n\nEXT. RAPPAHANNOCK - DAY\n\nLoudoun grew, and Rappahannock stayed. [[img=va-growth]]");
        self::assertSame([], array_map('strval', (new Linter())->lint($script, [], $catalog)));
        self::assertSame([], array_map('strval', (new Linter())->lintProject($catalog, [$script])['catalog'] ?? []));
    }

    public function testDuplicateAndMalformedKeysAreReported(): void
    {
        $asset = static fn (string $id, string $key): array => ['entityType' => 'Asset', 'identifier' => [['identifierScope' => 'x', 'identifierValue' => $id], ['identifierScope' => 'slugline', 'identifierValue' => $key]]];
        $catalog = OmcCatalog::fromEntities([$asset('a', 'img:one'), $asset('b', 'img:one'), $asset('c', 'sfx:one'), $asset('d', 'plain')]);

        $problems = array_map('strval', (new Linter())->lintProject($catalog, [])['catalog']);
        self::assertStringContainsString('OMC key img:one is on both a and b', $problems[0]);
        self::assertStringContainsString('sfx:one both give the asset key one', $problems[1]);
        self::assertStringContainsString('"plain" on d is not kind:id', $problems[2]);
    }

    public function testAScriptNamesItsOmcCatalogOnTheTitlePage(): void
    {
        $dir = sys_get_temp_dir().'/slugline-omc-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/a.fountain', "Title: A\nAssets: ".self::DIR."\n\nINT. OFFICE - NIGHT\n\nJESS\nHi.[[sfx=vehicle.siren-approach]]");
        file_put_contents($dir.'/b.fountain', "Title: B\nAssets: omc:xmas\n\nINT. OFFICE - NIGHT\n\nHi.");
        try {
            $a = (new Parser())->parseFile($dir.'/a.fountain');
            $catalog = Catalog::forScript($dir.'/a.fountain', $a);
            self::assertArrayHasKey('vehicle.siren-approach', $catalog?->assets ?? []);
            self::assertSame([], array_map('strval', (new Linter())->lint($a, [], $catalog)));
            self::assertNull(Catalog::forScript($dir.'/b.fountain', (new Parser())->parseFile($dir.'/b.fountain')), 'An app resolves omc: pointers itself.');
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            rmdir($dir);
        }
    }
}
