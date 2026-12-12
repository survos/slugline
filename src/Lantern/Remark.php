<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Text;

/** For the writers, never on screen: a note, or text set aside (Fountain's boneyard). */
#[Element('remark')]
final class Remark
{
    #[Attr] public RemarkKind $kind;
    #[Text] public string $text;
}
