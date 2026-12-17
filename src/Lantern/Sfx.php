<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Ref;

/** A sound effect here. */
#[Element('sfx')]
final class Sfx
{
    #[Attr(pattern: Pattern::KEY), Ref('sfx')] public string $ref;
    #[Attr] public ?Fx $fx = null;
}
