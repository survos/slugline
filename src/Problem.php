<?php

declare(strict_types=1);

namespace Survos\Slugline;

final readonly class Problem implements \Stringable
{
    public const string ERROR = 'error';
    public const string WARNING = 'warning';

    public function __construct(
        public string $message,
        public ?int $line = null,
        public string $severity = self::ERROR,
    ) {
    }

    public function __toString(): string
    {
        return (null === $this->line ? '' : 'line '.$this->line.': ').$this->severity.': '.$this->message;
    }
}
