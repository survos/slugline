<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

#[Element('u', inline: true)]
final class Underline
{
    #[Text] public string $text;
}
