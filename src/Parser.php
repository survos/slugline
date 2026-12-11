<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * Reads Fountain (https://fountain.io/syntax/) into a Script. Notes `[[...]]` and boneyard `/* *\/` never
 * become element text: notes attach to the element, scene heading or script (a note on its own line), and
 * boneyard blocks attach to the scene they are in, or to the script before the first scene.
 *
 * Not read: lyrics (~), page breaks (===), emphasis markup and dual-dialogue layout beyond the `^` flag.
 */
final class Parser
{
    private const string NOTE_OPEN = "\u{E000}";
    private const string NOTE_CLOSE = "\u{E001}";
    private const string BONE_OPEN = "\u{E002}";
    private const string BONE_CLOSE = "\u{E003}";

    public function parseFile(string $path): Script
    {
        $content = @file_get_contents($path);
        if (false === $content) {
            throw new \RuntimeException(sprintf('Cannot read "%s".', $path));
        }

        return $this->parse($content, pathinfo($path, \PATHINFO_FILENAME));
    }

    public function parse(string $content, string $fallbackTitle = 'Untitled Script'): Script
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        [$content, $notes, $boneyards, $shifts] = $this->extract($content);
        $lines = explode("\n", $content);
        $lineNumbers = $this->lineNumbers($lines, $shifts);
        [$titlePage, $start] = $this->readTitlePage($lines);

        $script = new Script($titlePage, fallbackTitle: $fallbackTitle);
        $scene = $script->addScene(new Scene(0, 'Opening'));
        $implicit = true;
        $speaker = null;
        $cue = null;
        $stageDirection = false;
        $blankBefore = true;
        $newCue = false;

        for ($index = $start, $count = \count($lines); $index < $count; ++$index) {
            $lineNumber = $lineNumbers[$index];
            [$line, $lineNotes, $lineBones, $lineAnchors] = $this->take($lines[$index], $notes, $boneyards);
            if ([] !== $lineBones) {
                $target = $implicit && [] === $scene->elements ? $script : $scene;
                array_push($target->boneyard, ...$lineBones);
            }
            if ('' === $line && [] !== $lineNotes) {
                // A note on its own line belongs to the script, not to a neighbouring element.
                foreach ($lineNotes as $note) {
                    $script->notes[] = $note;
                    $script->noteLines[] = $lineNumber;
                }
                continue;
            }
            if ('' === $line) {
                $speaker = $cue = null;
                $blankBefore = true;
                continue;
            }

            $forcedAction = str_starts_with($line, '!');
            if (!$forcedAction && Syntax::isSceneHeading($line)) {
                $heading = Syntax::isForcedHeading($line) ? substr($line, 1) : $line;
                $number = null;
                if (preg_match('/\s*#([\w.\-]+)#$/u', $heading, $matches)) {
                    $number = $matches[1];
                    $heading = trim(substr($heading, 0, -\strlen($matches[0])));
                }
                $structureOnly = [] === array_filter($scene->elements, static fn (Element $e): bool => !\in_array($e->type, [ElementType::Section, ElementType::Synopsis], true));
                if ($implicit && 1 === \count($script->scenes) && $structureOnly) {
                    // Sections and synopses before the first heading are structure, not an "Opening" scene.
                    foreach ($scene->elements as $element) {
                        $element->beforeHeading = true;
                    }
                    $scene->heading = $heading;
                } else {
                    $carried = $this->trailingSections($scene);
                    $scene = $script->addScene(new Scene(0, $heading));
                    foreach ($carried as $element) {
                        $element->beforeHeading = true;
                        $scene->add($element);
                    }
                }
                $implicit = false;
                $scene->number = $number;
                $scene->line = $lineNumber;
                array_push($scene->notes, ...$lineNotes);
                $speaker = $cue = null;
                $blankBefore = true;
                continue;
            }

            if (!$forcedAction && $blankBefore && Syntax::looksLikeCue($line) && '' !== trim($lines[$index + 1] ?? '')) {
                $cue = Syntax::cue($line);
                $speaker = $cue['speaker'];
                $stageDirection = 'XXX' === $speaker;
                $blankBefore = false;
                $newCue = true; // a cue always starts a new speech, even when the same speaker spoke last
                continue;
            }

            $type = $forcedAction ? ElementType::Action : $this->elementType($line, $speaker, $stageDirection);
            $centered = !$forcedAction && ElementType::Action === $type && null !== Syntax::centered($line);
            $text = match (true) {
                $forcedAction => substr($line, 1),
                ElementType::Section === $type => ltrim($line, '# '),
                ElementType::Synopsis === $type => ltrim($line, '= '),
                ElementType::Transition === $type => trim($line, '> '),
                $centered => (string) Syntax::centered($line),
                default => $line,
            };
            $elementSpeaker = $type->isSpoken() ? $speaker : null;
            $last = [] === $scene->elements ? null : $scene->elements[array_key_last($scene->elements)];

            // Where this line's text starts in the element's text, and how much of the line its markup took.
            $base = 0;
            $shift = \strlen($line) - \strlen($text);
            if ($last && $last->type === $type && $last->speaker === $elementSpeaker && $last->centered === $centered && !$blankBefore && !$newCue) {
                $base = \strlen($last->text) + 1;
                $last->text .= "\n".$text;
                $target = $last;
            } else {
                $target = $scene->add(new Element(
                    0,
                    $type,
                    $text,
                    $elementSpeaker,
                    null === $elementSpeaker ? [] : $cue['extensions'],
                    null !== $elementSpeaker && $cue['dual'],
                    null !== $elementSpeaker && null !== $cue && ($cue['open'] ?? true),
                    $centered,
                    depth: ElementType::Section === $type ? strspn($line, '#') : 1,
                ));
                $target->line = $lineNumber;
                if (null !== $elementSpeaker && null !== $cue) {
                    $cue['open'] = false;
                }
            }
            foreach ($lineNotes as $i => $note) {
                $target->notes[] = $note;
                $target->noteAnchors[\count($target->notes) - 1] = $base + max(0, min(\strlen($text), $lineAnchors[$i] - $shift));
            }

            $newCue = false;
            $blankBefore = false;
            if ($stageDirection) {
                $stageDirection = false;
                $speaker = $cue = null;
            }
        }
        $first = $script->scenes[0];
        if (null === $first->line) {
            // No heading opened the first scene: it holds what comes before the first heading.
            $first->implicit = true;
            if ([] === $first->elements && [] === $first->notes && [] === $first->boneyard) {
                array_shift($script->scenes);
                foreach ($script->scenes as $i => $s) {
                    $s->sequence = $i + 1;
                }
            }
        }

        return $script;
    }

    /**
     * Replaces notes and boneyard with markers, remembering how many newlines each removed.
     *
     * @return array{string, list<string>, list<string>, list<array{int, int}>}
     */
    private function extract(string $content): array
    {
        preg_match_all('#/\*.*?\*/|\[\[.*?\]\]#s', $content, $matches, \PREG_OFFSET_CAPTURE);
        $out = '';
        $position = 0;
        $notes = $boneyards = $shifts = [];
        foreach ($matches[0] as [$text, $offset]) {
            $out .= substr($content, $position, $offset - $position);
            if (str_starts_with($text, '/*')) {
                $boneyards[] = trim(substr($text, 2, -2));
                $out .= self::BONE_OPEN.(\count($boneyards) - 1).self::BONE_CLOSE;
            } else {
                $notes[] = trim(substr($text, 2, -2));
                $out .= self::NOTE_OPEN.(\count($notes) - 1).self::NOTE_CLOSE;
            }
            if (0 < $newlines = substr_count($text, "\n")) {
                $shifts[] = [\strlen($out), $newlines];
            }
            $position = $offset + \strlen($text);
        }

        return [$out.substr($content, $position), $notes, $boneyards, $shifts];
    }

    /**
     * @param list<string>          $lines
     * @param list<array{int, int}> $shifts
     *
     * @return list<int> original 1-based line number of each processed line
     */
    private function lineNumbers(array $lines, array $shifts): array
    {
        $numbers = [];
        $offset = 0;
        $removed = 0;
        $shift = 0;
        foreach ($lines as $index => $line) {
            while (isset($shifts[$shift]) && $shifts[$shift][0] <= $offset) {
                $removed += $shifts[$shift++][1];
            }
            $numbers[] = $index + 1 + $removed;
            $offset += \strlen($line) + 1;
        }

        return $numbers;
    }

    /**
     * @param list<string> $lines
     *
     * @return array{array<string, string>, int}
     */
    private function readTitlePage(array $lines): array
    {
        $metadata = [];
        $currentKey = null;
        foreach ($lines as $index => $line) {
            if ('' === trim($line)) {
                return [$metadata, $index + 1];
            }
            if (preg_match('/^([A-Za-z][A-Za-z ]*):[ \t]*(.*)$/', $line, $matches)) {
                $currentKey = trim($matches[1]);
                $metadata[$currentKey] = trim($matches[2]);
                continue;
            }
            if (null !== $currentKey && preg_match('/^(?: {3,}|\t)/', $line)) {
                $metadata[$currentKey] = trim($metadata[$currentKey]."\n".trim($line));
                continue;
            }

            return [[], 0];
        }

        return [$metadata, \count($lines)];
    }

    /**
     * @param list<string> $notes
     * @param list<string> $boneyards
     *
     * @return array{string, list<string>, list<string>, list<int>} the line without markers, its notes, its boneyard
     *                                                              blocks, and where each note stood in the line (a byte offset)
     */
    private function take(string $line, array $notes, array $boneyards): array
    {
        $foundNotes = $foundBones = $anchors = [];
        $removed = 0;
        $out = (string) preg_replace_callback('/'.self::NOTE_OPEN.'(\d+)'.self::NOTE_CLOSE.'|'.self::BONE_OPEN.'(\d+)'.self::BONE_CLOSE.'/u', static function (array $match) use ($notes, $boneyards, &$foundNotes, &$foundBones, &$anchors, &$removed): string {
            if (isset($match[1]) && -1 !== $match[1][1]) {
                $foundNotes[] = $notes[(int) $match[1][0]];
                $anchors[] = $match[0][1] - $removed;
            } else {
                $foundBones[] = $boneyards[(int) $match[2][0]];
            }
            $removed += \strlen($match[0][0]);

            return '';
        }, $line, flags: \PREG_OFFSET_CAPTURE);
        $lead = \strlen($out) - \strlen(ltrim($out));
        $trimmed = trim($out);
        $anchors = array_map(static fn (int $a): int => max(0, min(\strlen($trimmed), $a - $lead)), $anchors);

        return [$trimmed, $foundNotes, $foundBones, $anchors];
    }

    /** @return list<Element> sections at the end of a scene, removed from it: they head the next scene */
    private function trailingSections(Scene $scene): array
    {
        $carried = [];
        while ([] !== $scene->elements && ElementType::Section === end($scene->elements)->type) {
            array_unshift($carried, array_pop($scene->elements));
        }

        return $carried;
    }

    private function elementType(string $line, ?string $speaker, bool $stageDirection): ElementType
    {
        return match (true) {
            $stageDirection => ElementType::Action,
            null !== $speaker && str_starts_with($line, '(') => ElementType::Parenthetical,
            null !== $speaker => ElementType::Dialogue,
            str_starts_with($line, '#') => ElementType::Section,
            str_starts_with($line, '=') => ElementType::Synopsis,
            null !== Syntax::centered($line) => ElementType::Action,
            Syntax::isTransition($line) => ElementType::Transition,
            default => ElementType::Action,
        };
    }
}
