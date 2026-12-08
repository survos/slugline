<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

final class Voicing
{
    /**
     * @param array<string, Recording> $recordings  by line ID
     * @param list<string>             $missing     lines that could not be voiced, and why
     * @param int                      $synthesized lines voiced in this run (not from the cache)
     */
    public function __construct(
        public array $recordings = [],
        public array $missing = [],
        public int $synthesized = 0,
    ) {
    }

    public function get(string $lineId): ?Recording
    {
        return $this->recordings[$lineId] ?? null;
    }
}
