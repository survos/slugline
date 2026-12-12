<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/**
 * The attribute is a relation: its value is a key of this catalog kind (img, src, char, location, mus…),
 * the same `kind:key` the OMC catalog stores under identifierScope "slugline". Kind null means the value
 * names its own kind: `to="location:rappahannock-county"`.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Ref
{
    public function __construct(public ?string $kind = null)
    {
    }
}
