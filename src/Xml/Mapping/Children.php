<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/** The property is a list of child objects, in document order, of any of these classes. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Children
{
    /** @param list<class-string> $of */
    public function __construct(public array $of, public bool $required = false)
    {
    }
}
