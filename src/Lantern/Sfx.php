<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Ref;

/** A sound effect here. */
#[Element('sfx')]
final class Sfx
{
    #[Attr(pattern: Pattern::KEY), Ref('sfx')] public string $ref;
    #[Attr] public ?Fx $fx = null;
}
