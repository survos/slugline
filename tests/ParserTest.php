<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\ElementType;
use Survos\Slugline\Parser;

final class ParserTest extends TestCase
{
    public function testKeepsNotesOffTextAndTracksLines(): void
    {
        $script = (new Parser())->parse(<<<'FOUNTAIN'
Title: Lines
Credit: Written by
Author: Someone

[[def char:A
  "A note that spans lines."]]

/* a boneyard
over two lines [[id=99z]] */

INT. HALL - DAY #3A#[[dur=4]]

A (CONT'D) ^
(quietly)
Hello[[id=03a]] there.
Still talking.

...Well.

CUT TO:

>THE END<
FOUNTAIN);

        self::assertSame('Lines', $script->title());
        self::assertSame('Written by', $script->meta('credit'));
        self::assertSame(["def char:A\n  \"A note that spans lines.\""], $script->notes);
        self::assertSame([5], $script->noteLines);
        self::assertSame(["a boneyard\nover two lines [[id=99z]]"], $script->boneyard);

        $scene = $script->scenes[0];
        self::assertSame('INT. HALL - DAY', $scene->heading);
        self::assertSame('3A', $scene->number);
        self::assertSame(11, $scene->line);

        [$paren, $speech, $action, $transition, $card] = $scene->elements;
        self::assertSame(ElementType::Parenthetical, $paren->type);
        self::assertTrue($paren->opensCue);
        self::assertTrue($paren->dual);
        self::assertSame(["CONT'D"], $paren->extensions);
        self::assertSame("Hello there.\nStill talking.", $speech->text);
        self::assertFalse($speech->opensCue);
        self::assertSame(['id=03a'], $speech->notes);
        self::assertSame(15, $speech->line);
        self::assertSame('...Well.', $action->text);
        self::assertSame(18, $action->line);
        self::assertSame(ElementType::Transition, $transition->type);
        self::assertSame('CUT TO:', $transition->text);
        self::assertTrue($card->centered);
        self::assertSame(22, $card->line);
    }

    public function testSectionsBeforeAHeadingBelongToThatScene(): void
    {
        $script = (new Parser())->parse("# Act One\n\nINT. A - DAY\n\nAction.\n\n# Act Two\n\n## Part\n\nEXT. B - NIGHT\n\nMore.\n");

        self::assertCount(2, $script->scenes);
        self::assertSame(['Act One', 'Action.'], array_map(static fn ($e) => $e->text, $script->scenes[0]->elements));
        self::assertSame(['Act Two', 'Part', 'More.'], array_map(static fn ($e) => $e->text, $script->scenes[1]->elements));
        self::assertSame(2, $script->scenes[1]->elements[1]->depth);
        self::assertTrue($script->scenes[1]->elements[1]->beforeHeading);
    }

    public function testScriptWithoutHeadingsKeepsAnImplicitScene(): void
    {
        $script = (new Parser())->parse("Just some action.\n\nJESS\nHi.\n");

        self::assertCount(1, $script->scenes);
        self::assertTrue($script->scenes[0]->implicit);
        self::assertSame('JESS', $script->scenes[0]->elements[1]->speaker);
    }

    public function testTheSameSpeakerTwiceInARowIsTwoSpeeches(): void
    {
        $script = (new Parser())->parse(<<<'FOUNTAIN'
INT. HALL - DAY

NARRATOR (V.O.)
First speech.[[id=01a spoken="First speech, spoken."]]

NARRATOR (V.O.)
Second speech,
over two lines.[[id=01b]]
FOUNTAIN);

        $speeches = array_values(array_filter(iterator_to_array($script->elements(), false), static fn ($e): bool => ElementType::Dialogue === $e->type));
        self::assertCount(2, $speeches);
        self::assertSame(['01a', '01b'], [$speeches[0]->id(), $speeches[1]->id()]);
        self::assertSame('First speech.', $speeches[0]->text);
        self::assertSame("Second speech,\nover two lines.", $speeches[1]->text);
        self::assertSame('First speech, spoken.', $speeches[0]->attributes()['spoken']);
    }
}
