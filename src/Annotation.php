<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * One Fountain note, read into its parts: `[[def kind:id key=value "free text"]]` or `[[key=value ...]]`.
 * Values stay strings; the typed accessors split lists and pairs so callers never split strings themselves.
 */
final class Annotation implements \Stringable
{
    private const string TOKEN = '/(?<key>[a-z][\w-]*)=(?<value>"(?:[^"\\\\]|\\\\.)*"|\S+)|(?<quoted>"(?:[^"\\\\]|\\\\.)*")|(?<bare>\S+)/u';

    /**
     * @param array<string, string> $attributes in source order
     * @param list<string>          $stray      bare tokens that are not a directive or its subject
     */
    public function __construct(
        public readonly array $attributes = [],
        public readonly ?string $text = null,
        public readonly ?string $directive = null,
        public readonly ?string $kind = null,
        public readonly ?string $id = null,
        public readonly array $stray = [],
    ) {
    }

    public static function parse(string $note): self
    {
        $attributes = [];
        $stray = [];
        $text = $directive = $subject = null;
        preg_match_all(self::TOKEN, trim($note), $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $index => $match) {
            if (null !== $match['key']) {
                $attributes[$match['key']] = self::unquote($match['value']);
            } elseif (null !== $match['quoted']) {
                $text = self::unquote($match['quoted']);
            } elseif (0 === $index) {
                $directive = $match['bare'];
            } elseif (1 === $index && null !== $directive) {
                $subject = $match['bare'];
            } else {
                $stray[] = $match['bare'];
            }
        }
        $kind = $id = null;
        if (null !== $subject) {
            [$kind, $id] = str_contains($subject, ':') ? explode(':', $subject, 2) : [$subject, null];
        }

        return new self($attributes, $text, $directive, $kind, '' === $id ? null : $id, $stray);
    }

    /** @param array<string, string|int|float|list<string>> $attributes */
    public static function make(array $attributes = [], ?string $text = null): self
    {
        return new self(self::normalize($attributes), $text);
    }

    /**
     * `[[def kind:id key=value "text"]]`.
     *
     * @param array<string, string|int|float|list<string>> $attributes
     */
    public static function def(string $kind, string $id, array $attributes = [], ?string $text = null): self
    {
        return new self(self::normalize($attributes), $text, 'def', $kind, $id);
    }

    /**
     * An inline reference, Wikipedia style: a note that cites a source (`[[cite=I2 page="3, col. 2"]]`) or explains
     * (`[[footnote="…"]]`) and carries no `id=`. It belongs to the sentence before it, not to the whole line, so it
     * stays out of the line's merged attributes; Element::citations() places it.
     */
    public function isReference(): bool
    {
        return null === $this->directive && !$this->has('id') && ($this->has('cite') || $this->has('footnote'))
            && [] === array_diff(array_keys($this->attributes), ['cite', 'page', 'quote', 'footnote']);
    }

    public function isDeclaration(): bool
    {
        return 'def' === $this->directive;
    }

    /** `kind:id` for a declaration. */
    public function subject(): ?string
    {
        return null === $this->kind ? null : $this->kind.(null === $this->id ? '' : ':'.$this->id);
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->attributes);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->attributes[$key] ?? $default;
    }

    public function float(string $key): ?float
    {
        $value = $this->attributes[$key] ?? null;

        return null !== $value && is_numeric($value) ? (float) $value : null;
    }

    /**
     * Comma list, ignoring commas inside parentheses and inside media fragments: `cite=I4,S` → [I4, S];
     * `shot=TWO(A,B,size=MS)` and `img=nit-1868-p3#xywh=percent:3.5,52.7,13,4.3` → one item each.
     *
     * @return list<string>
     */
    public function list(string $key): array
    {
        $value = $this->attributes[$key] ?? null;

        return null === $value || '' === $value ? [] : self::split($value);
    }

    /**
     * Items of a list split at their first colon: `emo=worried:2,guilty:1`, `mus=theme:in`.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public function pairs(string $key): array
    {
        return array_map(static fn (string $item): array => str_contains($item, ':') ? explode(':', $item, 2) : [$item, null], $this->list($key));
    }

    /** @param string|int|float|list<string>|null $value null removes the key */
    public function with(string $key, string|int|float|array|null $value): self
    {
        $attributes = $this->attributes;
        if (null === $value) {
            unset($attributes[$key]);
        } else {
            $attributes = [...$attributes, ...self::normalize([$key => $value])];
        }

        return new self($attributes, $this->text, $this->directive, $this->kind, $this->id, $this->stray);
    }

    public function withText(?string $text): self
    {
        return new self($this->attributes, $text, $this->directive, $this->kind, $this->id, $this->stray);
    }

    /** The note body without brackets, in canonical order: directive, subject, attributes, stray tokens, text. */
    public function __toString(): string
    {
        $parts = [];
        if (null !== $this->directive) {
            $parts[] = $this->directive;
            if (null !== $this->subject()) {
                $parts[] = $this->subject();
            }
        }
        foreach ($this->attributes as $key => $value) {
            $parts[] = $key.'='.self::quote((string) $value);
        }
        array_push($parts, ...$this->stray);
        if (null !== $this->text) {
            $parts[] = '"'.self::escape($this->text).'"';
        }
        $body = implode(' ', $parts);
        if (str_contains($body, ']]')) {
            throw new \InvalidArgumentException(sprintf('A note cannot contain "]]": %s', $body));
        }

        return $body;
    }

    /** @return list<string> */
    public static function split(string $value): array
    {
        $items = [];
        $depth = 0;
        $current = '';
        foreach (mb_str_split($value) as $char) {
            if (',' === $char && 0 === $depth) {
                $items[] = $current;
                $current = '';
                continue;
            }
            $depth += match ($char) {
                '(' => 1, ')' => -1, default => 0,
            };
            $current .= $char;
        }
        $items[] = $current;
        $merged = [];
        foreach (array_map('trim', $items) as $item) {
            // The numbers after a fragment (t=1.5,6 or xywh=1,2,3,4) belong to it.
            $last = array_key_last($merged);
            if (null !== $last && str_contains($merged[$last], '#') && 1 === preg_match('/^[\d.]*$/', $item)) {
                $merged[$last] .= ','.$item;
            } elseif ('' !== $item) {
                $merged[] = $item;
            }
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, string>
     */
    private static function normalize(array $attributes): array
    {
        $out = [];
        foreach ($attributes as $key => $value) {
            if (null === $value) {
                continue;
            }
            if (1 !== preg_match('/^[a-z][\w-]*$/', (string) $key)) {
                throw new \InvalidArgumentException(sprintf('Invalid annotation key "%s".', $key));
            }
            $out[(string) $key] = \is_array($value) ? implode(',', $value) : (\is_float($value) ? self::number($value) : (string) $value);
        }

        return $out;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.3F', $value), '0'), '.');
    }

    private static function quote(string $value): string
    {
        return '' === $value || 1 === preg_match('/[\s"\\\\]/u', $value) ? '"'.self::escape($value).'"' : $value;
    }

    private static function escape(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    private static function unquote(string $value): string
    {
        return str_starts_with($value, '"') ? (string) preg_replace('/\\\\(.)/su', '$1', substr($value, 1, -1)) : $value;
    }
}
