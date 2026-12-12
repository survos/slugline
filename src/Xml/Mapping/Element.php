<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml\Mapping;

/**
 * The class is an XML element. An inline element flows inside text (say, cite, i); any other element
 * starts its own line when the writer lays the file out.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Element
{
    /** @param bool $oneLine mixed content always written on one line of the file (a verse line), never split at sentences */
    public function __construct(public string $name, public bool $inline = false, public bool $oneLine = false)
    {
    }
}
