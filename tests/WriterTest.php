<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Annotation;
use Survos\Slugline\ElementType;
use Survos\Slugline\Linter;
use Survos\Slugline\Parser;
use Survos\Slugline\Scene;
use Survos\Slugline\Script;
use Survos\Slugline\Writer;

final class WriterTest extends TestCase
{
    /** A narration emitted from data, as rut would: defs for voices, sources and images, then one scene per stop. */
    public function testWritesANarration(): void
    {
        $script = Script::create('The Dome', ['Vocabulary' => 'slugline/1']);
        $script->boneyard[] = 'Every fact is cited.';
        $script->annotate(Annotation::def('char', 'NARRATOR', ['voice' => 'narrator']));
        $script->annotate(Annotation::def('src', 'C', ['url' => 'https://projectdesmoines.dmpl.org/items/show/9', 'license' => 'CC BY-NC'], "DMPL Team, 'Iowa's State Capitol'"));
        $script->annotate(Annotation::def('img', 'cs01', ['url' => 'https://example.org/dome.jpg', 'credit' => 'Stephen Matthew Milligan, CC BY-SA 3.0'], 'The gilded dome'));

        $scene = $script->addScene(Scene::create('THE DOME', '11', ['dur' => 13.75]));
        $scene->action('The gilded dome of the Iowa State Capitol.', ['id' => '11a', 'img' => 'cs01', 'move' => 'push-in/slow']);
        $scene->dialogue('NARRATOR', 'Twenty-nine kinds of marble.', ['id' => '11b', 'cite' => 'C'], ['V.O.']);
        $scene->dialogue('NARRATOR', 'Not bad for a bill that one senator expected to bury.', ['id' => '11c', 'quote' => 'expected to bury'], ['V.O.'], 'dry');

        $fountain = (new Writer())->write($script);

        self::assertSame(<<<'FOUNTAIN'
Title: The Dome
Vocabulary: slugline/1

/*
Every fact is cited.
*/

[[def char:NARRATOR voice=narrator]]

[[def src:C url=https://projectdesmoines.dmpl.org/items/show/9 license="CC BY-NC" "DMPL Team, 'Iowa's State Capitol'"]]

[[def img:cs01 url=https://example.org/dome.jpg credit="Stephen Matthew Milligan, CC BY-SA 3.0" "The gilded dome"]]

.THE DOME #11#[[dur=13.75]]

The gilded dome of the Iowa State Capitol.[[id=11a img=cs01 move=push-in/slow]]

NARRATOR (V.O.)
Twenty-nine kinds of marble.[[id=11b cite=C]]

NARRATOR (V.O.)
(dry)
Not bad for a bill that one senator expected to bury.[[id=11c quote="expected to bury"]]

FOUNTAIN, $fountain);

        $parsed = (new Parser())->parse($fountain);
        self::assertSame($script->toArray(), $parsed->toArray());
        self::assertSame([], (new Linter())->lint($parsed, ['voice' => ['narrator']]));
    }

    public function testForcesLinesThatWouldReadAsSomethingElse(): void
    {
        $script = new Script();
        $scene = $script->addScene(Scene::create('INT. ROOM - DAY'));
        $scene->action("BLACK.\nINT. is not a heading here");
        $scene->action('# not a section');
        $scene->add(new \Survos\Slugline\Element(0, ElementType::Transition, 'SMASH CUT TO:'));
        $scene->add(new \Survos\Slugline\Element(0, ElementType::Transition, 'Slow fade'));
        $scene->dialogue('McCLANE', 'Mixed-case name.');

        $fountain = (new Writer())->write($script);

        self::assertStringContainsString("!BLACK.\n!INT. is not a heading here", $fountain);
        self::assertStringContainsString('!# not a section', $fountain);
        self::assertStringContainsString("SMASH CUT TO:\n\n> Slow fade", $fountain);
        self::assertStringContainsString("@McCLANE\nMixed-case name.", $fountain);
        self::assertSame($script->toArray(), (new Parser())->parse($fountain)->toArray());
    }
}
