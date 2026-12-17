<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\MixedContent;

#[Element('location')]
final class CatLocation
{
    #[Attr(pattern: Pattern::KEY)] public string $key;
    #[Attr] public string $name;
    #[Attr(pattern: 'Q[0-9]+')] public ?string $wikidata = null;
    #[MixedContent([Link::class])] public array $content = [];
}
