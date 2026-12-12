<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

#[Element('i', inline: true)]
final class Italic
{
    #[Text] public string $text;
}
