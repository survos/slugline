<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

/** An explanatory footnote on the sentence before it, lettered a, b, c. */
#[Element('footnote', inline: true)]
final class Footnote
{
    #[Text] public string $text;
}
