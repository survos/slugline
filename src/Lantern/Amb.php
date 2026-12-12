<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Ref;

/** An ambience bed starting or ending here. */
#[Element('amb')]
final class Amb
{
    #[Attr(pattern: Pattern::KEY), Ref('amb')] public string $ref;
    #[Attr] public BedAction $do;
}
