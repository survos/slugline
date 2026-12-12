<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

/** One line of verse, a lyric, or a lower third: always written on one line of the file. */
#[Element('l', oneLine: true)]
final class L
{
    #[Attr] public ?bool $sung = null;
    /** @var list<string|Say|Cite|Link|Italic|Bold|Underline> */
    #[MixedContent([Say::class, Cite::class, Footnote::class, Link::class, Italic::class, Bold::class, Underline::class])] public array $content = [];

    public function text(\Closure $say): string
    {
        return implode('', array_map(fn ($n) => match (true) {
            \is_string($n) => $n,
            $n instanceof Say => $say($n),
            $n instanceof Link, $n instanceof Italic, $n instanceof Bold, $n instanceof Underline => $n->text,
            default => '',
        }, $this->content));
    }
}
