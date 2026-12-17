<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;

#[Element('script-file')]
final class SiteScript
{
    #[Attr(pattern: Pattern::KEY)] public string $id;
    #[Attr] public string $href;
}
