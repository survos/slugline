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
     * Attributes of every plain note (not a declaration, not an inline reference), merged in order; later notes win.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];
        foreach ($this->annotations() as $annotation) {
            if (null === $annotation->directive && !$annotation->isReference()) {
                $attributes = [...$attributes, ...$annotation->attributes];
            }
        }

        return $attributes;
    }

    /**
     * Every source the notes cite, in order of first mention: the line's `cite=` and its inline references.
     *
     * @return list<string>
     */
    public function cites(): array
    {
        $ids = [];
        foreach ($this->annotations() as $annotation) {
            if (null === $annotation->directive) {
                array_push($ids, ...$annotation->list('cite'));
            }
        }

        return array_values(array_unique($ids));
    }

    /** The plain notes merged into one annotation, for typed access: `$element->annotation()->list('cite')`. */
    public function annotation(): Annotation
    {
        $text = null;
        foreach ($this->annotations() as $annotation) {
            if (null === $annotation->directive && !$annotation->isReference() && null !== $annotation->text) {
                $text = $annotation->text;
            }
        }

        return new Annotation($this->attributes(), $text);
    }
}
