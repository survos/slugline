<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Ref;

/** A source for the claim just made, as a numbered reference. */
#[Element('cite', inline: true)]
final class Cite
{
    #[Attr(pattern: Pattern::SRC), Ref('src')] public string $ref;
    #[Attr] public ?string $page = null;
    /** The words in the source this rests on. */
    #[Attr] public ?string $quote = null;
}
