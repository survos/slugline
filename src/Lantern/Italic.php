<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

#[Element('i', inline: true)]
final class Italic
{
    #[Text] public string $text;
}
