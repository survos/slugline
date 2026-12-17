<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;

#[Element('catalog-file')]
final class SiteCatalog
{
    #[Attr(pattern: Pattern::KEY)] public string $id;
    #[Attr] public string $href;
}
