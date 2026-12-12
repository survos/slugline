<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

#[Element('sound')]
final class CatSound
{
    #[Attr(pattern: Pattern::KEY)] public string $key;
    #[Attr] public SoundKind $kind;
    #[MixedContent([])] public array $content = [];
}
