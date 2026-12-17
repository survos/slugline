<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\MixedContent;

#[Element('source')]
final class CatSource
{
    #[Attr(pattern: Pattern::SRC)] public string $key;
    #[Attr] public ?string $url = null;
    #[MixedContent([Italic::class])] public array $content = [];
}
