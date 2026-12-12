<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** A converted script and what the source held that Lantern has no place for, by kind, with where each was. */
final class Conversion
{
    public Script $script;

    /** @var array<string, list<string>> */
    public array $lost = [];

    public function add(string $what, string $where): void
    {
        $this->lost[$what][] = $where;
    }

    /** @return array<string, array{count: int, eg: list<string>}> */
    public function summary(): array
    {
        return array_map(fn (array $w) => ['count' => \count($w), 'eg' => \array_slice(array_values(array_unique($w)), 0, 3)], $this->lost);
    }
}
