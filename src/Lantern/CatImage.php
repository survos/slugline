<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

#[Element('image')]
final class CatImage
{
    #[Attr(pattern: Pattern::KEY)] public string $key;
    #[Attr] public ImageKind $kind;
    #[Attr] public ?string $url = null;
    #[Attr] public ?string $credit = null;
    #[MixedContent([])] public array $content = [];
}
