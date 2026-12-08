<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/** Approved recordings, found by line ID (`04b`). Each app keeps its takes its own way. */
interface Takes
{
    /** @return array{path: string, seconds: float}|null */
    public function find(string $lineId): ?array;
}
