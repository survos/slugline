<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

use Survos\Slugline\ElementType;
use Survos\Slugline\Scene;

/**
 * Lays a scene's voiced lines end to end and works out its timings from whichever audio is in use (draft or
 * final). Timings are build output: they go into story.v1 `block.meta`, never into the script.
 */
final class Timing
{
    public function __construct(private readonly float $gap = 0.35)
    {
    }

    /**
     * @return array{seconds: float, parts: list<array{line: string, speaker: ?string, src: string, start: float, end: float}>,
     *               cues: list<array{line: string, quote: string, start: float, end: float, estimated: bool}>}
     */
    public function scene(Scene $scene, Voicing $voicing): array
    {
        $parts = [];
        $cursor = 0.0;
        foreach ($scene->elements as $element) {
            $recording = ElementType::Dialogue === $element->type && null !== $element->id() ? $voicing->get((string) $element->id()) : null;
            if (null === $recording) {
                continue;
            }
            if ([] !== $parts) {
                $cursor += $this->gap;
            }
            $parts[] = ['line' => $recording->line, 'speaker' => $recording->speaker, 'src' => $recording->path, 'start' => round($cursor, 2), 'end' => round($cursor + $recording->seconds, 2), 'text' => $recording->text ?? $element->attributes()['spoken'] ?? $element->text];
            $cursor += $recording->seconds;
        }

        $cues = [];
        foreach ($scene->elements as $element) {
            $quote = $element->attributes()['quote'] ?? null;
            if (null === $quote) {
                continue;
            }
            $needle = self::normalize($quote);
            foreach ($parts as $part) {
                $haystack = self::normalize($part['text']);
                $at = '' === $needle ? false : mb_strpos($haystack, $needle);
                if (false === $at) {
                    continue;
                }
                // Without word times, place the quote by its share of the line's characters.
                $length = max(1, mb_strlen($haystack));
                $span = $part['end'] - $part['start'];
                $cues[] = [
                    'line' => $part['line'],
                    'quote' => $quote,
                    'start' => round($part['start'] + $span * $at / $length, 2),
                    'end' => round($part['start'] + $span * ($at + mb_strlen($needle)) / $length, 2),
                    'estimated' => true,
                ];
                break;
            }
        }

        return [
            'seconds' => round($cursor, 2),
            'parts' => array_map(static fn (array $p): array => array_diff_key($p, ['text' => true]), $parts),
            'cues' => $cues,
        ];
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N}\s]/u', '', mb_strtolower($text))));
    }
}
