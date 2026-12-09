<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * A script's citations, numbered the way Wikipedia numbers them: each source by its first use (a source
 * cited again keeps its number), explanatory notes lettered a, b, c. Inline references
 * (`It cost $2.9 million.[[cite=C page="2"]]`) and a line's own `cite=` are both counted, in reading order.
 *
 * `segments()` splits an element's text at its citations for rendering superscripts; `references()` and
 * `notes()` are the two lists that close the page. Spoken and voiced text never contain any of it: notes are
 * not part of an element's text.
 */
final class References
{
    /** @var array<string, int> source key → number */
    private array $numbers = [];

    /** @var array<int, list<array{at: int, ref?: int, page?: ?string, note?: string}>> marks by spl_object_id of the element */
    private array $marks = [];

    /** @var list<array{label: string, text: string, refs: list<array{ref: int, page: ?string}>}> */
    private array $notes = [];

    /** @var array<string, array{pages: list<string>, quotes: list<string>, uses: int}> */
    private array $uses = [];

    public function __construct(Script $script)
    {
        foreach ($script->elements() as $element) {
            foreach ($element->citations() as $citation) {
                if (null !== $citation['note']) {
                    $label = self::letter(\count($this->notes));
                    $refs = [];
                    foreach ($citation['cite'] as $key) {
                        $refs[] = ['ref' => $this->use($key, $citation['page'], $citation['quote']), 'page' => $citation['page']];
                    }
                    $this->notes[] = ['label' => $label, 'text' => $citation['note'], 'refs' => $refs];
                    $this->marks[spl_object_id($element)][] = ['at' => $citation['at'], 'note' => $label];
                    continue;
                }
                foreach ($citation['cite'] as $key) {
                    $this->marks[spl_object_id($element)][] = ['at' => $citation['at'], 'ref' => $this->use($key, $citation['page'], $citation['quote']), 'page' => $citation['page']];
                }
            }
        }
    }

    /**
     * The element's text split at its citations: `{text}` runs, `{ref, key, page}` and `{note}` marks.
     *
     * @return list<array{text?: string, ref?: int, key?: string, page?: ?string, note?: string}>
     */
    public function segments(Element $element): array
    {
        $keys = array_flip($this->numbers);
        $out = [];
        $from = 0;
        foreach ($this->marks[spl_object_id($element)] ?? [] as $mark) {
            if ($mark['at'] > $from) {
                $out[] = ['text' => substr($element->text, $from, $mark['at'] - $from)];
                $from = $mark['at'];
            }
            $out[] = isset($mark['note']) ? ['note' => $mark['note']] : ['ref' => $mark['ref'], 'key' => $keys[$mark['ref']], 'page' => $mark['page']];
        }
        if ($from < \strlen($element->text) || [] === $out) {
            $out[] = ['text' => substr($element->text, $from)];
        }

        return $out;
    }

    /**
     * Sources in order of first use, each with its number, the pinpoints (`page=`) and exact words (`quote=`)
     * cited from it, and how many times it is cited.
     *
     * @return list<array{number: int, key: string, pages: list<string>, quotes: list<string>, uses: int}>
     */
    public function references(): array
    {
        $out = [];
        foreach ($this->numbers as $key => $number) {
            $out[] = ['number' => $number, 'key' => (string) $key, ...$this->uses[$key]];
        }

        return $out;
    }

    /** A source's number in the References list, if the script cites it. */
    public function number(string $key): ?int
    {
        return $this->numbers[$key] ?? null;
    }

    /** @return list<array{label: string, text: string, refs: list<array{ref: int, page: ?string}>}> */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * Text in a spoken line that no citation covers: whatever follows its last citation. A citation covers
     * the sentences before it, back to the previous one, as on Wikipedia. A trailing lead-in ending in a colon
     * ("Stone himself put it this way:") is not counted.
     */
    public static function uncited(Element $element): ?string
    {
        $last = 0;
        foreach ($element->citations() as $citation) {
            if ([] !== $citation['cite']) {
                $last = max($last, $citation['at']);
            }
        }
        $rest = trim(substr($element->text, $last));

        // A lead-in that ends in a colon introduces a quotation, which carries its own citation.
        return '' === $rest || str_ends_with($rest, ':') ? null : $rest;
    }

    private function use(string $key, ?string $page, ?string $quote): int
    {
        $this->numbers[$key] ??= \count($this->numbers) + 1;
        $this->uses[$key] ??= ['pages' => [], 'quotes' => [], 'uses' => 0];
        ++$this->uses[$key]['uses'];
        if (null !== $page && !\in_array($page, $this->uses[$key]['pages'], true)) {
            $this->uses[$key]['pages'][] = $page;
        }
        if (null !== $quote && !\in_array($quote, $this->uses[$key]['quotes'], true)) {
            $this->uses[$key]['quotes'][] = $quote;
        }

        return $this->numbers[$key];
    }

    private static function letter(int $index): string
    {
        $label = '';
        for (++$index; $index > 0; $index = intdiv($index - 1, 26)) {
            $label = \chr(97 + ($index - 1) % 26).$label;
        }

        return $label;
    }
}
