<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

#[Element('u', inline: true)]
final class Underline
{
    #[Text] public string $text;
}
