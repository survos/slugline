<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

#[Element('source')]
final class CatSource
{
    #[Attr(pattern: Pattern::SRC)] public string $key;
    #[Attr] public ?string $url = null;
    #[MixedContent([Italic::class])] public array $content = [];
}
