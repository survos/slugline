<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Ref;

/** A music cue at this point: <mus ref="theme" do="in"/>; `from` bridges out of a sound (sfx:siren). */
#[Element('mus')]
final class Mus
{
    #[Attr(pattern: Pattern::KEY), Ref('mus')] public string $ref;
    #[Attr] public MusicAction $do;
    #[Attr(pattern: '(sfx|mus|amb):'.Pattern::KEY), Ref] public ?string $from = null;
}
