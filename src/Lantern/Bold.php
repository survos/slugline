<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

#[Element('b', inline: true)]
final class Bold
{
    #[Text] public string $text;
}
