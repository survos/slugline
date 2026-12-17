<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Attr;
use Survos\XmlMapper\Mapping\Children;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\Ref;
use Survos\XmlMapper\Mapping\TextChild;

/** A scene. Documentaries give it a title; fiction a heading (INT. OFFICE - NIGHT) and a place. */
#[Element('scene')]
final class Scene
{
    #[Attr(pattern: Pattern::ID)] public string $id;
    #[Attr] public ?string $title = null;
    #[Attr] public ?string $heading = null;
    #[Attr(pattern: Pattern::KEY), Ref('location')] public ?string $place = null;
    #[Attr(pattern: Pattern::AT)] public ?string $at = null;
    #[Attr] public ?float $dur = null;
    /** The Fountain synopsis (= …): what the scene is for. */
    #[TextChild] public ?string $summary = null;
    /** @var list<Shot|Line|Card|Mus|Amb|Sfx|Transition|Remark> in screen order */
    #[Children([Shot::class, Line::class, Card::class, Mus::class, Amb::class, Sfx::class, Transition::class, Remark::class], required: true)] public array $items = [];
}
