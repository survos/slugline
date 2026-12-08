<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/** The audio voicing one line: a cached draft or an approved take. */
final readonly class Recording
{
    public const string DRAFT = 'draft';
    public const string FINAL = 'final';

    public function __construct(
        public string $line,
        public string $path,
        public float $seconds,
        public string $mode,
        public ?string $speaker = null,
        public ?string $voice = null,
        public ?string $text = null,
    ) {
    }
}
