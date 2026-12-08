<?php

declare(strict_types=1);

namespace Survos\Slugline;

final class Element
{
    use HasNotes;

    /** First source line (1-based), when parsed. */
    public ?int $line = null;

    /**
     * @param list<string> $extensions    cue extensions without parentheses: V.O., O.S., CONT'D
     * @param bool         $opensCue      dialogue or parenthetical that starts a new character cue
     * @param bool         $centered      action written as centered text, `>TEXT<`
     * @param bool         $beforeHeading section or synopsis written before its scene's heading
     * @param int          $depth         section depth, the number of `#`
     */
    public function __construct(
        public int $sequence,
        public ElementType $type,
        public string $text,
        public ?string $speaker = null,
        public array $extensions = [],
        public bool $dual = false,
        public bool $opensCue = false,
        public bool $centered = false,
        public bool $beforeHeading = false,
        public int $depth = 1,
    ) {
    }

    /** The element's stable `id=`, if annotated. */
    public function id(): ?string
    {
        return $this->attributes()['id'] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'sequence' => $this->sequence,
            'type' => $this->type->value,
            'text' => $this->text,
            'speaker' => $this->speaker,
            'extensions' => $this->extensions,
            'dual' => $this->dual,
            'opensCue' => $this->opensCue,
            'centered' => $this->centered,
            'beforeHeading' => $this->beforeHeading,
            'depth' => ElementType::Section === $this->type ? $this->depth : null,
            'notes' => $this->notes,
        ], static fn (mixed $value): bool => null !== $value && false !== $value && [] !== $value);
    }
}
