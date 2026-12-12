<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;

/**
 * A catalog view: the keys a script's relations resolve to, written from the OMC catalog
 * (identifierScope "slugline"). Lets XSLT and the browser follow relations without reading JSON.
 */
#[Element('catalog')]
final class Catalog
{
    #[Attr(pattern: Pattern::KEY)] public string $id;
    #[Attr] public string $title;
    /** @var list<CatCharacter|CatLocation|CatSource|CatImage|CatSound> */
    #[Children([CatCharacter::class, CatLocation::class, CatSource::class, CatImage::class, CatSound::class])] public array $entries = [];
}
