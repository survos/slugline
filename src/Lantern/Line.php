<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Child;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;
use Survos\Slugline\Xml\Mapping\Ref;
use Survos\Slugline\Xml\Mapping\TextChild;

/** Something said: a cue and its speech, with performance directions before the words. */
#[Element('line')]
final class Line
{
    #[Attr(pattern: Pattern::ID)] public string $id;
    #[Attr(pattern: Pattern::CUE), Ref('char')] public string $speaker;
    #[Attr] public ?Ext $ext = null;
    /** (CONT'D): the same speaker goes on after an interruption. */
    #[Attr] public ?bool $cont = null;
    #[Attr(pattern: Pattern::CUE), Ref('char')] public ?string $to = null;
    #[Attr(pattern: '[a-z][a-z-]*')] public ?string $act = null;
    #[Attr] public ?Fx $fx = null;
    #[Attr] public ?Pace $pace = null;
    #[Attr] public ?Vol $vol = null;
    /** Words to stress, as the vocabulary's stress= list: never,me. */
    #[Attr(pattern: "[\\w'-]+(,[\\w'-]+)*")] public ?string $stress = null;
    #[Attr] public ?End $end = null;
    #[Attr] public ?float $pre = null;
    #[Attr] public ?float $post = null;
    /** The words a documentary highlights from this line (its pull quote). */
    #[Attr] public ?string $quote = null;
    #[Attr] public ?string $note = null;
    /** The parenthetical: how it is said. */
    #[TextChild] public ?string $direction = null;
    #[Child] public ?Emo $emo = null;
    /**
     * Prose, or verse as <l> lines (a sung line is <l sung="yes">), with inline readings, sources and emphasis.
     * Cues (mus, amb, sfx) may stand inside a speech, at the point they happen.
     *
     * @var list<string|Say|Cite|Footnote|Link|Italic|Bold|Underline|L|LowerThird|Mus|Amb|Sfx|Remark>
     */
    #[MixedContent([Say::class, Cite::class, Footnote::class, Link::class, Italic::class, Bold::class, Underline::class, L::class, LowerThird::class, Mus::class, Amb::class, Sfx::class, Remark::class])] public array $content = [];

    /** The written text, as it appears on the page and in captions. */
    public function written(): string
    {
        return $this->flat(fn ($n) => $n instanceof Say ? $n->text : null);
    }

    /** The text as the voice says it. */
    public function spoken(): string
    {
        return $this->flat(fn ($n) => $n instanceof Say ? $n->as : null);
    }

    /** @return list<string> source keys, in order */
    public function sources(): array
    {
        return array_values(array_map(fn (Cite $c) => $c->ref, array_filter($this->content, fn ($n) => $n instanceof Cite)));
    }

    private function flat(\Closure $say): string
    {
        return implode('', array_map(fn ($n) => match (true) {
            \is_string($n) => $n,
            $n instanceof Say => $say($n),
            $n instanceof Link, $n instanceof Italic, $n instanceof Bold, $n instanceof Underline => $n->text,
            $n instanceof L => ('' === $n->text($say) ? '' : $n->text($say)."\n"),
            default => '',
        }, $this->content));
    }
}
