<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\MixedContent;

#[Element('image')]
final class CatImage
{
    #[Attr(pattern: Pattern::KEY)] public string $key;
    #[Attr] public ImageKind $kind;
    #[Attr] public ?string $url = null;
    #[Attr] public ?string $credit = null;
    #[MixedContent([])] public array $content = [];
}
