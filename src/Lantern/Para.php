<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;

#[Element('p')]
final class Para
{ /** @var list<string|Link|Italic|Cite> */ #[MixedContent([Link::class, Italic::class, Cite::class])] public array $content = [];
}
