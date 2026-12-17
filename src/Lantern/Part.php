<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Children;
use Survos\XmlMapper\Mapping\Element;

/** A Fountain section (# Stage 1): a titled group of scenes. */
#[Element('part')]
final class Part
{
    #[Attr] public string $title;
    /** @var list<Scene> */
    #[Children([Scene::class], required: true)] public array $scenes = [];
}
