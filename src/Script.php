<?php

declare(strict_types=1);

namespace Survos\Slugline;

final class Script
{
    use HasNotes;

    /** @var list<int> source line of each script note (parallel to the notes list), when parsed */
    public array $noteLines = [];
    /** @var list<string> boneyard blocks before the first scene, without delimiters */
    public array $boneyard = [];

    /**
     * @param array<string, string> $titlePage keys as written (Title, Draft date), values may span lines
     * @param list<Scene>           $scenes
     */
    public function __construct(
        public array $titlePage = [],
        public array $scenes = [],
        public string $fallbackTitle = 'Untitled Script',
    ) {
    }

    /** @param array<string, string> $titlePage extra keys after Title */
    public static function create(string $title, array $titlePage = []): self
    {
        return new self(['Title' => $title, ...$titlePage]);
    }

    /** A title-page value, key matched case-insensitively. */
    public function meta(string $key): ?string
    {
        foreach ($this->titlePage as $name => $value) {
            if (0 === strcasecmp($name, $key)) {
                return $value;
            }
        }

        return null;
    }

    public function title(): string
    {
        return $this->meta('title') ?? $this->fallbackTitle;
    }

    /** @return list<string> the `Vocabulary:` entries, such as `slugline/1` */
    public function vocabularies(): array
    {
        return Annotation::split($this->meta('vocabulary') ?? '');
    }

    public function addScene(Scene $scene): Scene
    {
        $scene->sequence = \count($this->scenes) + 1;
        $this->scenes[] = $scene;

        return $scene;
    }

    /**
     * `def` notes anywhere in the script, by kind and ID: `$script->declarations()['src']['C']`.
     *
     * @return ($kind is null ? array<string, array<string, Annotation>> : array<string, Annotation>)
     */
    public function declarations(?string $kind = null): array
    {
        $found = [];
        foreach ($this->allNotes() as $note) {
            $annotation = Annotation::parse($note);
            if ($annotation->isDeclaration() && null !== $annotation->kind && null !== $annotation->id) {
                $found[$annotation->kind][$annotation->id] = $annotation;
            }
        }

        return null === $kind ? $found : ($found[$kind] ?? []);
    }

    public function declaration(string $kind, string $id): ?Annotation
    {
        $declarations = $this->declarations($kind);

        return $declarations[$id] ?? ('char' === $kind ? $declarations[self::cueId($id)] ?? null : null);
    }

    /**
     * The ID a cue is declared under: a note token has no spaces, so `[[def char:PA-VOLUNTEER]]` declares the
     * cue `PA VOLUNTEER`.
     */
    public static function cueId(string $cue): string
    {
        return (string) preg_replace('/\s+/', '-', trim($cue));
    }

    /** @return iterable<Element> */
    public function elements(): iterable
    {
        foreach ($this->scenes as $scene) {
            yield from $scene->elements;
        }
    }

    public function find(string $id): ?Element
    {
        foreach ($this->elements() as $element) {
            if ($element->id() === $id) {
                return $element;
            }
        }

        return null;
    }

    /** @return list<string> every note in the script, in document order */
    public function allNotes(): array
    {
        $notes = $this->notes;
        foreach ($this->scenes as $scene) {
            array_push($notes, ...$scene->notes);
            foreach ($scene->elements as $element) {
                array_push($notes, ...$element->notes);
            }
        }

        return $notes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'titlePage' => $this->titlePage,
            'notes' => $this->notes,
            'boneyard' => $this->boneyard,
            'scenes' => array_map(static fn (Scene $scene): array => $scene->toArray(), $this->scenes),
        ], static fn (mixed $value): bool => [] !== $value);
    }
}
