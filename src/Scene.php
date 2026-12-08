<?php

declare(strict_types=1);

namespace Survos\Slugline;

final class Scene
{
    use HasNotes;

    /** Source line of the heading (1-based), when parsed. */
    public ?int $line = null;
    /** The scene holding what precedes the first heading; it has no heading of its own. */
    public bool $implicit = false;
    /** @var list<string> boneyard (`/* ... *\/`) blocks inside the scene, without delimiters */
    public array $boneyard = [];

    /**
     * @param string|null   $number   scene number from `#01#`, the scene's stable ID
     * @param list<Element> $elements
     */
    public function __construct(
        public int $sequence,
        public string $heading,
        public ?string $number = null,
        public array $elements = [],
    ) {
    }

    /** @param array<string, mixed> $attributes */
    public static function create(string $heading, ?string $number = null, array $attributes = []): self
    {
        $scene = new self(0, $heading, $number);
        if ([] !== $attributes) {
            $scene->annotate(Annotation::make($attributes));
        }

        return $scene;
    }

    public function add(Element $element): Element
    {
        $element->sequence = \count($this->elements) + 1;
        $this->elements[] = $element;

        return $element;
    }

    /** @param array<string, mixed> $attributes */
    public function action(string $text, array $attributes = [], bool $centered = false): Element
    {
        return $this->withNote($this->add(new Element(0, ElementType::Action, $text, centered: $centered)), $attributes);
    }

    /**
     * A character cue with one speech; `$parenthetical` goes between the cue and the words.
     *
     * @param list<string>         $extensions
     * @param array<string, mixed> $attributes
     */
    public function dialogue(string $speaker, string $text, array $attributes = [], array $extensions = [], ?string $parenthetical = null): Element
    {
        $opens = true;
        if (null !== $parenthetical) {
            $this->add(new Element(0, ElementType::Parenthetical, '('.trim($parenthetical, '() ').')', $speaker, $extensions, opensCue: true));
            $opens = false;
        }

        return $this->withNote($this->add(new Element(0, ElementType::Dialogue, $text, $speaker, $extensions, opensCue: $opens)), $attributes);
    }

    public function find(string $id): ?Element
    {
        foreach ($this->elements as $element) {
            if ($element->id() === $id) {
                return $element;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'sequence' => $this->sequence,
            'heading' => $this->heading,
            'number' => $this->number,
            'implicit' => $this->implicit ?: null,
            'notes' => $this->notes,
            'boneyard' => $this->boneyard,
            'elements' => array_map(static fn (Element $element): array => $element->toArray(), $this->elements),
        ], static fn (mixed $value): bool => null !== $value && [] !== $value);
    }

    /** @param array<string, mixed> $attributes */
    private function withNote(Element $element, array $attributes): Element
    {
        if ([] !== $attributes) {
            $element->annotate(Annotation::make($attributes));
        }

        return $element;
    }
}
