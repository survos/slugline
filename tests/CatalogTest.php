<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Annotation;
use Survos\Slugline\Catalog;
use Survos\Slugline\Linter;
use Survos\Slugline\MediaRef;
use Survos\Slugline\Parser;
use Survos\Slugline\Problem;

final class CatalogTest extends TestCase
{
    private const string SCRIPT = __DIR__.'/fixtures/desmoines/iowa-state-capitol.fountain';

    public function testReadsMediaFragments(): void
    {
        $clip = MediaRef::parse('nit-1868-p3#xywh=percent:3.5,52.7,13,4.3');
        self::assertSame('nit-1868-p3', $clip->key);
        self::assertSame(['unit' => 'percent', 'x' => 3.5, 'y' => 52.7, 'w' => 13.0, 'h' => 4.3], $clip->region);

        self::assertSame([1.5, 6.0], MediaRef::parse('stone-msg#t=1.5,6')->time);
        self::assertSame([0.0, 6.0], MediaRef::parse('stone-msg#t=,6')->time);
        self::assertSame([90.0, null], MediaRef::parse('interview#t=npt:1:30')->time);
        self::assertSame(['unit' => 'pixel', 'x' => 160.0, 'y' => 120.0, 'w' => 320.0, 'h' => 240.0], MediaRef::parse('p#xywh=160,120,320,240')->region);
        self::assertSame('cs07', (string) MediaRef::parse('cs07'));

        foreach (['p#xywh=percent:90,0,20,10' => 'runs off', 'p#xywh=1,2,3' => 'four', 'p#t=6,1.5' => 'ends before', 'p#xywh=1.5,2,3,4' => 'whole pixels', 'p#zoom=2' => 'Unknown'] as $bad => $why) {
            self::assertFalse(MediaRef::check($bad, $message), $bad);
            self::assertStringContainsString($why, (string) $message);
        }
    }

    public function testListsKeepFragmentsWhole(): void
    {
        $note = Annotation::parse('img=nit-1868-p3#xywh=percent:3.5,52.7,13,4.3,cs07 audio=stone-msg#t=1.5,6');

        self::assertSame(['nit-1868-p3#xywh=percent:3.5,52.7,13,4.3', 'cs07'], $note->list('img'));
        self::assertSame(['stone-msg#t=1.5,6'], $note->list('audio'));
    }

    public function testFindsTheCatalogBesideTheScript(): void
    {
        $script = (new Parser())->parseFile(self::SCRIPT);
        $catalog = Catalog::forScript(self::SCRIPT, $script);

        self::assertSame('desmoines', $catalog?->project);
        self::assertSame('page', $catalog->asset('nit-1868-p3#xywh=percent:3.5,52.7,13,4.3')['kind'] ?? null);
        self::assertSame(['engine' => 'mlx-audio', 'voice' => 'af_heart'], $catalog->assets['narrator']['draft']);
        self::assertSame('voice:stone', $catalog->assets['stone']['final']);
        self::assertSame('stone-portrait', $catalog->characters['STONE']['portrait']);
        self::assertCount(3, $catalog->assetsOfKind(['page']));
        self::assertNull(Catalog::forScript(__DIR__.'/fixtures/christmas-facing-west-film.fountain'));
    }

    public function testCapitolProjectLintsClean(): void
    {
        $script = (new Parser())->parseFile(self::SCRIPT);
        $catalog = Catalog::forScript(self::SCRIPT, $script);

        self::assertSame([self::SCRIPT => [], $catalog->path => []], (new Linter())->lintProject($catalog, [self::SCRIPT => $script]));
    }

    public function testLintReportsUnknownUnusedAndMalformed(): void
    {
        $catalog = Catalog::fromArray([
            'assets' => [
                'page' => ['kind' => 'page', 'source' => 'loc:sn84027239/1868-01-29/ed-1/seq-3'],
                'spare' => ['kind' => 'image', 'source' => 'harvest:item/12'],
                'odd' => ['kind' => 'poster', 'source' => 'omc:1'],
                'v' => ['kind' => 'voice'],
            ],
            'characters' => ['NARRATOR' => ['voice' => 'v'], 'GHOST' => ['portrait' => 'missing']],
            'sources' => ['C' => ['label' => 'A source']],
        ]);
        $script = (new Parser())->parse(<<<'FOUNTAIN'
.ONE #01#

A clipping.[[id=01a img=page#xywh=percent:3.5,52.7,13,4.3,nowhere audio=page#t=4,2]]

NARRATOR
Words.[[id=01b cite=C,X]]
FOUNTAIN);

        $results = (new Linter())->lintProject($catalog, ['one' => $script]);
        $messages = array_map(static fn (Problem $p): string => $p->severity.': '.$p->message, [...$results['one'], ...$results['catalog']]);

        self::assertContains('error: img=nowhere refers to nowhere, which is not in the catalog or declared with [[def img:nowhere ...]].', $messages);
        self::assertContains('error: cite=X refers to X, which is not in the catalog or declared with [[def src:X ...]].', $messages);
        self::assertContains('error: audio=page#t=4,2: Media fragment t=4,2 ends before it starts. In [[id=01a img=page#xywh=percent:3.5,52.7,13,4.3,nowhere audio=page#t=4,2]].', $messages);
        self::assertContains('error: Asset odd has kind "poster"; use one of image, page, map, audio, interview, music, sfx, voice.', $messages);
        self::assertContains('error: Voice v needs a draft preset or a final voice.', $messages);
        self::assertContains('error: Character GHOST has portrait=missing, which is not a cataloged image or page.', $messages);
        self::assertContains('warning: Catalog asset spare is not used by any script.', $messages);
        self::assertContains('warning: Catalog character GHOST is not used by any script.', $messages);
        self::assertNotContains('warning: Catalog asset page is not used by any script.', $messages);
        self::assertNotContains('warning: Catalog asset v is not used by any script.', $messages, 'NARRATOR speaks, so its voice is used.');
    }

    public function testSoundEffectsAndBedsAreCatalogReferences(): void
    {
        $catalog = Catalog::fromArray(['assets' => [
            'vehicle.siren' => ['kind' => 'sfx', 'source' => 'omc:media/1'],
            'office-hvac' => ['kind' => 'audio', 'source' => 'omc:media/2'],
        ]]);
        $script = (new Parser())->parse("Title: Sounds\n\nINT. OFFICE - NIGHT\n\nA siren.[[sfx=vehicle.siren,door.chime amb=office-hvac:in]]\n\nQuiet.[[amb=office-hvac:out]]");

        $results = (new Linter())->lintProject($catalog, ['one' => $script]);
        self::assertCount(1, $results['one']);
        self::assertStringContainsString('sfx=door.chime refers to door.chime', (string) $results['one'][0]);
        self::assertSame([], $results['catalog'], 'Both cataloged sounds are used.');
        self::assertSame([], (new Linter())->lint($script), 'Without a catalog, sounds are not checked.');
    }

    public function testSoundsCanBeDeclaredBeforeTheyAreRecorded(): void
    {
        $script = (new Parser())->parse("Title: Sounds\n\n[[def sfx:door.chime \"A shop bell. Not recorded yet.\"]]\n\n[[def amb:creek \"Water under ice.\"]]\n\nINT. SHOP - DAY\n\nThe door.[[sfx=door.chime amb=creek:in]]");

        $results = (new Linter())->lintProject(new Catalog(), ['one' => $script]);
        self::assertSame([], $results['one']);
        self::assertSame('A shop bell. Not recorded yet.', $script->declaration('sfx', 'door.chime')?->text);
    }

    public function testNarrationFilesAreNotReferences(): void
    {
        $script = (new Parser())->parse(".ONE #01#[[audio=/narration/01-036129795b5d.mp3]]\n\nWords.\n");
        $problems = (new Linter())->lint($script, [], new Catalog());

        self::assertCount(1, $problems);
        self::assertSame(Problem::WARNING, $problems[0]->severity);
        self::assertStringContainsString("a line's recording is found by its line ID", $problems[0]->message);
    }

    public function testWritesAndReloadsYamlAndJson(): void
    {
        $catalog = Catalog::forScript(self::SCRIPT);
        $dir = sys_get_temp_dir().'/slugline-'.bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            foreach (['assets.yaml', 'assets.json'] as $name) {
                $catalog?->save($dir.'/'.$name);
                $again = Catalog::load($dir.'/'.$name);
                self::assertSame($catalog?->toArray(), $again->toArray(), $name);
            }
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            rmdir($dir);
        }
    }
}
