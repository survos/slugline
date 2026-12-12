<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;

/** A Fountain section (# Stage 1): a titled group of scenes. */
#[Element('part')]
final class Part
{
    #[Attr] public string $title;
    /** @var list<Scene> */
    #[Children([Scene::class], required: true)] public array $scenes = [];
}
