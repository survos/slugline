<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Annotation;

final class AnnotationTest extends TestCase
{
    public function testReadsAttributesListsPairsAndText(): void
    {
        $note = Annotation::parse('id=01c to=CAROL emo=worried:2,guilty:1 shot=TWO(JESS,CAROL,size=MCU) note="Keep \"this\"." "Free text"');

        self::assertNull($note->directive);
        self::assertSame('01c', $note->get('id'));
        self::assertSame([['worried', '2'], ['guilty', '1']], $note->pairs('emo'));
        self::assertSame(['TWO(JESS,CAROL,size=MCU)'], $note->list('shot'));
        self::assertSame('Keep "this".', $note->get('note'));
        self::assertSame('Free text', $note->text);
        self::assertSame([], $note->list('missing'));
        self::assertNull($note->float('id'));
    }

    public function testReadsDeclarations(): void
    {
        $def = Annotation::parse('def src:I1 url=https://example.org/x?a=1&b=2 license="Public domain" "Des Moines Courier, 1850"');

        self::assertTrue($def->isDeclaration());
        self::assertSame('src', $def->kind);
        self::assertSame('I1', $def->id);
        self::assertSame('src:I1', $def->subject());
        self::assertSame('https://example.org/x?a=1&b=2', $def->get('url'));
        self::assertSame('Public domain', $def->get('license'));
        self::assertSame('Des Moines Courier, 1850', $def->text);
    }

    public function testStrayTokensAreKept(): void
    {
        self::assertSame(['bare'], Annotation::parse('def char:A bare')->stray);
        self::assertSame(['three'], Annotation::parse('one two three')->stray);
        self::assertSame('one', Annotation::parse('one two')->directive);
        self::assertSame('two', Annotation::parse('one two')->kind);
    }

    public function testBuildsAndWritesCanonicalNotes(): void
    {
        $def = Annotation::def('img', 'cs07', ['url' => 'https://example.org/a.jpg', 'year' => 1895, 'credit' => 'Iowa "Souvenir", 1895'], 'West side');
        self::assertSame('def img:cs07 url=https://example.org/a.jpg year=1895 credit="Iowa \"Souvenir\", 1895" "West side"', (string) $def);
        self::assertEquals($def, Annotation::parse((string) $def));

        $line = Annotation::make(['id' => '01b', 'cite' => ['I4', 'S'], 'dur' => 13.850])->with('quote', 'a b')->with('id', null);
        self::assertSame('cite=I4,S dur=13.85 quote="a b"', (string) $line);
    }

    public function testRejectsNoteTerminator(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (string) Annotation::make(['note' => 'ends ]] early']);
    }
}
