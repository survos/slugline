<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Children;
use Survos\XmlMapper\Mapping\Element;

#[Element('lower-third')]
final class LowerThird
{
    #[Attr] public ?bool $portrait = null;
    /** @var list<L> */
    #[Children([L::class], required: true)] public array $lines = [];
}
