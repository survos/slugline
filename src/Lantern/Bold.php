<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

#[Element('b', inline: true)]
final class Bold
{
    #[Text] public string $text;
}
