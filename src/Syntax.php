<?php

declare(strict_types=1);

namespace Survos\Slugline;

/** Line-level Fountain rules shared by the parser and the writer. */
final class Syntax
{
    public static function isSceneHeading(string $line): bool
    {
        // A forced heading is one period followed by a letter or digit, so "...Well." stays dialogue.
        return self::isForcedHeading($line) || self::isNaturalHeading($line);
    }

    public static function isForcedHeading(string $line): bool
    {
        return 1 === preg_match('/^\.[\p{L}\p{N}]/u', $line);
    }

    public static function isNaturalHeading(string $line): bool
    {
        return 1 === preg_match('/^(INT|EXT|EST|I\/E)[.\- ]/i', $line);
    }

    /** A line shaped like a character cue; it is one only after a blank line and before a non-blank one. */
    public static function looksLikeCue(string $line): bool
    {
        if (str_starts_with($line, '@')) {
            return '' !== trim(substr($line, 1));
        }

        return mb_strtoupper($line) === $line
            && 1 === preg_match('/^[\p{L}\p{N} ._()\-\'\^]+$/u', $line)
            && 1 === preg_match('/\p{L}/u', $line)
            && !str_ends_with($line, ':')
            && '' !== self::cue($line)['speaker'];
    }

    /** @return array{speaker: string, extensions: list<string>, dual: bool} */
    public static function cue(string $line): array
    {
        $name = trim($line);
        $dual = false;
        if (str_ends_with($name, '^')) {
            $dual = true;
            $name = rtrim(substr($name, 0, -1));
        }
        $extensions = [];
        while (1 === preg_match('/\s*\(([^()]*)\)\s*$/u', $name, $matches)) {
            array_unshift($extensions, trim($matches[1]));
            $name = substr($name, 0, -\strlen($matches[0]));
        }

        return ['speaker' => trim(ltrim(trim($name), '@')), 'extensions' => $extensions, 'dual' => $dual];
    }

    public static function centered(string $line): ?string
    {
        return 1 === preg_match('/^>\s*(.*?)\s*<$/u', $line, $matches) ? $matches[1] : null;
    }

    public static function isTransition(string $line): bool
    {
        return null === self::centered($line) && (str_starts_with($line, '>') || (str_ends_with($line, ' TO:') && mb_strtoupper($line) === $line));
    }
}
