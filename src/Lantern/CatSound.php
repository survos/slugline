<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\MixedContent;

#[Element('sound')]
final class CatSound
{
    #[Attr(pattern: Pattern::KEY)] public string $key;
    #[Attr] public SoundKind $kind;
    #[MixedContent([])] public array $content = [];
}
