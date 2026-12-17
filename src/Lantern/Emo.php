<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\AttrMap;
use Survos\XmlMapper\Mapping\Element;

/** EmotionML everyday categories plus extensions, each with an intensity 1–3: <emo worried="2" guilty="1"/>. */
#[Element('emo')]
final class Emo
{ /** @var array<string, int> */ #[AttrMap(Emotion::class)] public array $levels = [];
}
