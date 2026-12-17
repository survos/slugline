<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Children;
use Survos\XmlMapper\Mapping\Element;

/** A production note: paragraphs of prose. */
#[Element('note')]
final class Note
{ /** @var list<Para> */ #[Children([Para::class], required: true)] public array $paras = [];
}
