<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

/** Written one way, said another: <say as="nineteen forty">1940</say>. */
#[Element('say', inline: true)]
final class Say
{
    #[Attr] public string $as;
    #[Text] public string $text;
}
