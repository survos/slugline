<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Survos\Slugline\ElementType;
use Survos\Slugline\Linter;
use Survos\Slugline\Parser;
use Survos\Slugline\Problem;
use Survos\Slugline\Script;
use Survos\Slugline\Writer;

final class ExampleScriptsTest extends TestCase
{
    private const string FICTION = __DIR__.'/fixtures/christmas-facing-west-film.fountain';
    private const string DOCUMENTARY = __DIR__.'/fixtures/desmoines-iowa-state-capitol.fountain';

    public static function scripts(): iterable
    {
        yield 'fiction (rph)' => [self::FICTION];
        yield 'documentary (rut)' => [self::DOCUMENTARY];
    }

    #[DataProvider('scripts')]
    public function testWriterRoundTripsTheModel(string $file): void
    {
        $script = (new Parser())->parseFile($file);
        $written = (new Writer())->write($script);
        $again = (new Parser())->parse($written);

        self::assertSame($script->toArray(), $again->toArray());
        self::assertSame($written, (new Writer())->write($again), 'Writing is stable after one pass.');
    }

    #[DataProvider('scripts')]
    public function testNotesNeverReachElementText(string $file): void
    {
        foreach ((new Parser())->parseFile($file)->elements() as $element) {
            self::assertStringNotContainsString('[[', $element->text);
            self::assertStringNotContainsString('/*', $element->text);
        }
    }

    public function testDocumentary(): void
    {
        $script = (new Parser())->parseFile(self::DOCUMENTARY);

        self::assertSame("Iowa's State Capitol", $script->title());
        self::assertSame(['rph-annotations/1', 'rutado-documentary/0'], $script->vocabularies());
        self::assertCount(11, $script->scenes);
        self::assertSame(21, array_sum(array_map('count', $script->declarations())));
        self::assertSame(['char', 'src', 'img'], array_keys($script->declarations()));
        self::assertCount(1, $script->boneyard);
        self::assertStringStartsWith('Each fact comes from a cited source', $script->boneyard[0]);

        $first = $script->scenes[0];
        self::assertSame("IOWA'S STATE CAPITOL", $first->heading);
        self::assertSame('01', $first->number);
        self::assertSame(13.85, $first->annotation()->float('dur'));
        self::assertStringEndsWith('.mp3', (string) $first->annotation()->get('audio'));

        $stone = $script->find('06c');
        self::assertNotNull($stone);
        self::assertSame(ElementType::Dialogue, $stone->type);
        self::assertSame('STONE', $stone->speaker);
        self::assertSame(['V.O.'], $stone->extensions);
        self::assertSame('yes', $stone->annotation()->get('portrait'));
        self::assertSame(['I4', 'S', 'P', 'T'], $script->find('06b')?->annotation()->list('cite'));

        $clipping = $script->find('02a');
        self::assertSame('Iowa City, however, is an out-of-the-way place', $clipping?->annotation()->get('quote'));
        self::assertSame('INSERT(clipping)', $clipping->annotation()->get('shot'));

        $voice = $script->declaration('char', 'STONE');
        self::assertSame('stone', $voice?->get('voice'));
        self::assertSame('Q2579829', $voice->get('wikidata'));
        self::assertSame('William M. Stone, Governor of Iowa, 1864–1868', $voice->text);
        self::assertSame('1895', $script->declaration('img', 'cs07')?->get('year'));
        self::assertSame('CC BY-NC', $script->declaration('src', 'C')?->get('license'));
    }

    public function testDocumentaryLintsClean(): void
    {
        $script = (new Parser())->parseFile(self::DOCUMENTARY);

        self::assertSame([], array_map('strval', (new Linter())->errors($script)));
        self::assertSame([], array_map('strval', (new Linter())->errors($script, ['voice' => ['narrator', 'stone']])));
        // Rendered narration on the scene headings is build output: found by line ID, never cataloged.
        $warnings = array_map('strval', (new Linter())->lint($script));
        self::assertCount(11, $warnings);
        self::assertStringContainsString('is a file; generated narration is not cataloged', $warnings[0]);
        $missing = (new Linter())->errors($script, ['voice' => ['narrator']]);
        self::assertCount(1, $missing);
        self::assertStringContainsString('voice=stone', (string) $missing[0]);
    }

    public function testFiction(): void
    {
        $script = (new Parser())->parseFile(self::FICTION);

        self::assertSame('Christmas, Facing West', $script->title());
        self::assertCount(15, $script->scenes);
        self::assertSame(['char', 'mus'], array_keys($script->declarations()));
        self::assertCount(6, $script->declarations('char'));

        $first = $script->scenes[0];
        self::assertSame('INT. MANHATTAN OFFICE - NIGHT', $first->heading);
        self::assertSame(ElementType::Section, $first->elements[0]->type);
        self::assertTrue($first->elements[0]->beforeHeading, 'The act heading precedes the scene heading.');
        self::assertNotEmpty($first->boneyard);

        $line = $script->find('01c');
        self::assertSame('JESS', $line?->speaker);
        self::assertSame([['worried', '2'], ['guilty', '1']], $line->annotation()->pairs('emo'));
        self::assertSame('(still typing, apologizing)', $first->elements[array_search($line, $first->elements, true) - 1]->text);

        $card = $script->find('02e');
        self::assertTrue($card?->centered);
        self::assertSame('ANNVILLE, PENNSYLVANIA', $card->text);
        self::assertSame('TITLE', $script->scenes[11]->heading);
        self::assertSame('12', $script->scenes[11]->number);
    }

    public function testFictionLintsWithoutErrors(): void
    {
        $problems = array_map('strval', (new Linter())->lint((new Parser())->parseFile(self::FICTION)));

        // The cue PA VOLUNTEER is declared as PA-VOLUNTEER: a note token cannot hold a space.
        self::assertSame([], $problems);
    }

    public function testACueWithSpacesIsDeclaredWithHyphens(): void
    {
        $script = (new Parser())->parse("Title: Cue\n\n[[def char:PA-VOLUNTEER \"Mic too close.\"]]\n\nEXT. CREEK - NIGHT\n\nPA VOLUNTEER\nTesting.\n\nSTRANGER\nWho?");
        $problems = array_map('strval', (new Linter())->lint($script));

        self::assertSame('Mic too close.', $script->declaration('char', 'PA VOLUNTEER')?->text);
        self::assertCount(1, $problems);
        self::assertStringContainsString('Speaker STRANGER has no [[def char:STRANGER', $problems[0]);
    }

    public function testLintReportsUnknownKeysAndUndeclaredIds(): void
    {
        $script = (new Parser())->parse(<<<'FOUNTAIN'
Title: Broken
Vocabulary: slugline/1

[[def src:A url=https://example.org/a "Source A"]]
[[def img:p1 url=https://example.org/p1.jpg]]
[[def src:B]]
[[def mus:theme kind=score]]

.ONE #01#[[audio=/a.mp3 dur=3]]

A picture.[[id=01a img=p2 cite=A,Z colour=red]]

NARRATOR
Words.[[id=01a mus=theme:in,other:in type=stop]]
FOUNTAIN);

        $messages = array_map(static fn (Problem $p): string => $p->message, (new Linter())->errors($script));

        self::assertContains('src:B needs quoted text. In [[def src:B]].', $messages);
        self::assertContains('Unknown key "colour". In [[id=01a img=p2 cite=A,Z colour=red]].', $messages);
        self::assertContains('img=p2 refers to img:p2, which is not declared with [[def img:p2 ...]].', $messages);
        self::assertContains('cite=Z refers to src:Z, which is not declared with [[def src:Z ...]].', $messages);
        self::assertContains('mus=other refers to mus:other, which is not declared with [[def mus:other ...]].', $messages);
        self::assertContains('type= belongs on a scene, not on the element. In [[id=01a mus=theme:in,other:in type=stop]].', $messages);
        self::assertContains('Duplicate id "01a" (first on line 11).', $messages);
        self::assertCount(7, $messages);
    }

    public function testUndeclaredImagesPassWhenAManifestMapsThem(): void
    {
        $script = (new Parser())->parse(".ONE #01#\n\nA picture.[[id=01a img=yard-snowman]]\n");

        self::assertSame([], (new Linter())->lint($script), 'No img defs and no manifest: nothing to check against.');
        self::assertSame([], (new Linter())->lint($script, ['img' => ['yard-snowman']]));
        self::assertCount(1, (new Linter())->lint($script, ['img' => ['other']]));
    }

    public function testEmptyScript(): void
    {
        $script = (new Parser())->parse("Title: Nothing yet\n\n[[def char:A]]\n");

        self::assertSame([], $script->scenes);
        self::assertSame(['def char:A'], $script->notes);
        self::assertInstanceOf(Script::class, (new Parser())->parse(''));
    }
}
