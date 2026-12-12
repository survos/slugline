<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;

/** A production note: paragraphs of prose. */
#[Element('note')]
final class Note
{ /** @var list<Para> */ #[Children([Para::class], required: true)] public array $paras = [];
}
