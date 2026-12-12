<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

/** Written one way, said another: <say as="nineteen forty">1940</say>. */
#[Element('say', inline: true)]
final class Say
{
    #[Attr] public string $as;
    #[Text] public string $text;
}
