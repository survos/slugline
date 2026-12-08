<?php

declare(strict_types=1);

namespace Survos\Slugline;

/** Fountain notes attached to a script, scene or element; never part of its text. */
trait HasNotes
{
    /** @var list<string> note bodies without brackets, in source order */
    public array $notes = [];

    public function annotate(Annotation|string $note): static
    {
        $this->notes[] = (string) $note;

        return $this;
    }

    /** @return list<Annotation> */
    public function annotations(): array
    {
        return array_map(Annotation::parse(...), $this->notes);
    }

    /**
     * Attributes of every plain note (not a declaration), merged in order; later notes win.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];
        foreach ($this->annotations() as $annotation) {
            if (null === $annotation->directive) {
                $attributes = [...$attributes, ...$annotation->attributes];
            }
        }

        return $attributes;
    }

    /** The plain notes merged into one annotation, for typed access: `$element->annotation()->list('cite')`. */
    public function annotation(): Annotation
    {
        $text = null;
        foreach ($this->annotations() as $annotation) {
            if (null === $annotation->directive && null !== $annotation->text) {
                $text = $annotation->text;
            }
        }

        return new Annotation($this->attributes(), $text);
    }
}
