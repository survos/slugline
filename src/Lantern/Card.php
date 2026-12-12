<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

/** A title card or on-screen text (>ANNVILLE, PENNSYLVANIA<). */
#[Element('card')]
final class Card
{
    #[Attr(pattern: Pattern::ID)] public string $id;
    #[Attr] public CardKind $kind;
    #[Attr] public ?float $dur = null;
    #[Text] public string $text;
}
