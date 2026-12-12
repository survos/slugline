<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/**
 * The property is an array keyed by the cases of a backed enum, each written as its own attribute:
 * `<emo worried="2" guilty="1"/>`. Values are ints in [min, max].
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AttrMap
{
    /** @param class-string<\BackedEnum> $enum */
    public function __construct(public string $enum, public int $min = 1, public int $max = 3)
    {
    }
}
