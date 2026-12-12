<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

/** A link to another page or catalog entry: <link to="location:rappahannock-county">the county</link>. */
#[Element('link', inline: true)]
final class Link
{
    #[Attr(pattern: '[a-z]+:[^\s]+'), Ref] public string $to;
    #[Text] public string $text;
}
