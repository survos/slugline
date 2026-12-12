<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Ref;

/** A source for the claim just made, as a numbered reference. */
#[Element('cite', inline: true)]
final class Cite
{
    #[Attr(pattern: Pattern::SRC), Ref('src')] public string $ref;
    #[Attr] public ?string $page = null;
    /** The words in the source this rests on. */
    #[Attr] public ?string $quote = null;
}
