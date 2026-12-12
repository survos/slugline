<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/**
 * The property is an XML attribute. Its PHP type (string, int, float, bool, backed enum; nullable = optional)
 * is the schema; `pattern` narrows a string; `list` means space-separated values. Attributes are written in
 * property order, so the class fixes the order in the file.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Attr
{
    public function __construct(public ?string $name = null, public ?string $pattern = null, public bool $list = false)
    {
    }
}
