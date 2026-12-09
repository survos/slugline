<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * Writes a Script as Fountain that Parser reads back into the same model. Layout is canonical, not the
 * source's: a blank line between elements, script notes grouped by declaration kind, and a scene's
 * boneyard after its elements. Notes are written as stored; build them with Annotation for canonical form.
 */
final class Writer
{
    public function write(Script $script): string
    {
        $blocks = [];
        if ([] !== $script->titlePage) {
            $blocks[] = $this->titlePage($script->titlePage);
        }
        foreach ($script->boneyard as $bone) {
            $blocks[] = $this->boneyard($bone);
        }
        array_push($blocks, ...$this->scriptNotes($script->notes));

        foreach ($script->scenes as $scene) {
            $body = [];
            $preamble = [];
            foreach ($scene->elements as $element) {
                if ($element->beforeHeading && [] === $body) {
                    $preamble[] = $element;
                } else {
                    $body[] = $element;
                }
            }
            array_push($blocks, ...$this->elements($preamble));
            if (!$scene->implicit) {
                $blocks[] = $this->heading($scene);
            }
            array_push($blocks, ...$this->elements($body));
            foreach ($scene->boneyard as $bone) {
                $blocks[] = $this->boneyard($bone);
            }
        }

        return implode("\n\n", $blocks)."\n";
    }

    /** @param array<string, string> $titlePage */
    private function titlePage(array $titlePage): string
    {
        $lines = [];
        foreach ($titlePage as $key => $value) {
            $value = trim($value);
            if (str_contains($value, "\n")) {
                $lines[] = $key.':';
                foreach (explode("\n", $value) as $line) {
                    $lines[] = '    '.trim($line);
                }
            } else {
                $lines[] = rtrim($key.': '.$value);
            }
        }

        return implode("\n", $lines);
    }

    private function boneyard(string $text): string
    {
        if (str_contains($text, '*/')) {
            throw new \InvalidArgumentException('A boneyard block cannot contain "*/".');
        }

        return "/*\n".$text."\n*/";
    }

    /**
     * @param list<string> $notes
     *
     * @return list<string> one block per run of notes of the same kind
     */
    private function scriptNotes(array $notes): array
    {
        $blocks = [];
        $group = null;
        foreach ($notes as $note) {
            $annotation = Annotation::parse($note);
            $kind = $annotation->isDeclaration() ? 'def:'.$annotation->kind : 'note';
            if ($kind !== $group) {
                $blocks[] = '';
                $group = $kind;
            }
            $last = array_key_last($blocks);
            $blocks[$last] = ltrim($blocks[$last]."\n".$this->note($note), "\n");
        }

        return $blocks;
    }

    private function heading(Scene $scene): string
    {
        $heading = $scene->heading;
        if (!Syntax::isNaturalHeading($heading)) {
            $heading = '.'.$heading;
        }
        if (null !== $scene->number) {
            $heading .= ' #'.$scene->number.'#';
        }

        return $heading.$this->notes($scene->notes);
    }

    /**
     * @param list<Element> $elements
     *
     * @return list<string>
     */
    private function elements(array $elements): array
    {
        $blocks = [];
        $previous = null;
        foreach ($elements as $element) {
            $text = $this->withInline($element);
            $continues = $element->type->isSpoken() && !$element->opensCue
                && null !== $previous && $previous->type->isSpoken() && $previous->speaker === $element->speaker;
            if ($continues) {
                $blocks[array_key_last($blocks)] .= "\n".$text;
            } elseif ($element->type->isSpoken()) {
                $blocks[] = $this->cue($element)."\n".$text;
            } else {
                $blocks[] = $text;
            }
            $previous = $element;
        }

        return $blocks;
    }

    private function cue(Element $element): string
    {
        $cue = (string) $element->speaker;
        if (!Syntax::looksLikeCue($cue)) {
            $cue = '@'.$cue;
        }
        foreach ($element->extensions as $extension) {
            $cue .= ' ('.$extension.')';
        }

        return $cue.($element->dual ? ' ^' : '');
    }

    private function text(Element $element): string
    {
        $lines = explode("\n", $element->text);

        return match ($element->type) {
            ElementType::Section => str_repeat('#', max(1, $element->depth)).' '.$element->text,
            ElementType::Synopsis => '= '.$element->text,
            ElementType::Transition => Syntax::isTransition($element->text) && !str_starts_with($element->text, '>') ? $element->text : '> '.$element->text,
            ElementType::Action => implode("\n", array_map(
                fn (string $line, int $index): string => $element->centered ? '>'.$line.'<' : ($this->needsForce($line, 0 === $index, \count($lines) > 1) ? '!'.$line : $line),
                $lines,
                array_keys($lines),
            )),
            default => $element->text,
        };
    }

    /** Would this action line be read as something else? */
    private function needsForce(string $line, bool $first, bool $more): bool
    {
        return Syntax::isSceneHeading($line)
            || 1 === preg_match('/^[#=!@~]/', $line)
            || null !== Syntax::centered($line)
            || Syntax::isTransition($line)
            || ($first && $more && Syntax::looksLikeCue($line));
    }

    /** The element's text with its inline references back where they stood, then its other notes. */
    private function withInline(Element $element): string
    {
        $inline = $trailing = [];
        foreach ($element->notes as $i => $note) {
            if (isset($element->noteAnchors[$i]) && Annotation::parse($note)->isReference()) {
                $inline[] = [$element->noteAnchors[$i], $note];
            } else {
                $trailing[] = $note;
            }
        }
        if ([] === $inline) {
            return $this->text($element).$this->notes($element->notes);
        }
        $copy = clone $element;
        $body = $element->text;
        foreach (array_reverse($inline) as [$at, $note]) {
            $body = substr($body, 0, $at).$this->note($note).substr($body, $at);
        }
        $copy->text = $body;

        return $this->text($copy).$this->notes($trailing);
    }

    /** @param list<string> $notes */
    private function notes(array $notes): string
    {
        return implode('', array_map($this->note(...), $notes));
    }

    private function note(string $note): string
    {
        if (str_contains($note, ']]')) {
            throw new \InvalidArgumentException(sprintf('A note cannot contain "]]": %s', $note));
        }

        return '[['.$note.']]';
    }
}
