<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;

#[Element('lower-third')]
final class LowerThird
{
    #[Attr] public ?bool $portrait = null;
    /** @var list<L> */
    #[Children([L::class], required: true)] public array $lines = [];
}
