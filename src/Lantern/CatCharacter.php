<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

#[Element('character')]
final class CatCharacter
{
    #[Attr(pattern: Pattern::CUE)] public string $key;
    #[Attr] public string $name;
    #[Attr(pattern: 'Q[0-9]+')] public ?string $wikidata = null;
    #[MixedContent([Link::class])] public array $content = [];
}
