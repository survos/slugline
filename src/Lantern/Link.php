<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

/** A link to another page or catalog entry: <link to="location:rappahannock-county">the county</link>. */
#[Element('link', inline: true)]
final class Link
{
    #[Attr(pattern: '[a-z]+:[^\s]+'), Ref] public string $to;
    #[Text] public string $text;
}
