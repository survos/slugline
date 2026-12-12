<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/** The property is one child element holding plain text, e.g. <title>…</title>. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class TextChild
{
    public function __construct(public ?string $name = null)
    {
    }
}
