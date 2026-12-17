<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Text;

/** For the writers, never on screen: a note, or text set aside (Fountain's boneyard). */
#[Element('remark')]
final class Remark
{
    #[Attr] public RemarkKind $kind;
    #[Text] public string $text;
}
