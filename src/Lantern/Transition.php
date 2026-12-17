<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

/** A transition between shots or scenes: SMASH CUT TO:, FADE OUT., THE END. */
#[Element('transition')]
final class Transition
{
    #[Attr] public ?Cut $cut = null;
    #[Text] public string $text;
}
