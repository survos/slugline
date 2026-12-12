<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/** The property is mixed content: strings and objects of these classes, in order. Written one sentence per line. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class MixedContent
{
    /** @param list<class-string> $of */
    public function __construct(public array $of = [])
    {
    }
}
