<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * A reference to a cataloged asset, optionally to part of it with a W3C Media Fragment
 * (https://www.w3.org/TR/media-frags/): `stone-msg#t=1.5,6`, `nit-1868-p3#xywh=percent:3.5,52.7,13,4.3`.
 */
final readonly class MediaRef implements \Stringable
{
    /**
     * @param array{0: ?float, 1: ?float}|null                                 $time   t=start,end in seconds
     * @param array{unit: string, x: float, y: float, w: float, h: float}|null $region xywh=
     */
    public function __construct(
        public string $key,
        public ?string $fragment = null,
        public ?array $time = null,
        public ?array $region = null,
    ) {
    }

    /** @throws \InvalidArgumentException when the fragment is malformed */
    public static function parse(string $value): self
    {
        [$key, $fragment] = str_contains($value, '#') ? explode('#', $value, 2) : [$value, null];
        if (1 !== preg_match('/^[\w.:-]+$/u', $key)) {
            throw new \InvalidArgumentException(sprintf('Invalid asset key "%s".', $key));
        }
        if (null === $fragment) {
            return new self($key);
        }
        $time = $region = null;
        foreach (explode('&', $fragment) as $pair) {
            [$name, $dimension] = explode('=', $pair, 2) + [1 => null];
            if (null === $dimension || '' === $dimension) {
                throw new \InvalidArgumentException(sprintf('Media fragment "%s" has no value.', $pair));
            }
            match ($name) {
                't' => $time = self::time($dimension),
                'xywh' => $region = self::region($dimension),
                'track', 'id' => null,
                default => throw new \InvalidArgumentException(sprintf('Unknown media fragment dimension "%s".', $name)),
            };
        }

        return new self($key, $fragment, $time, $region);
    }

    /** True when the string parses; the message says why not. */
    public static function check(string $value, ?string &$message = null): bool
    {
        try {
            self::parse($value);

            return true;
        } catch (\InvalidArgumentException $e) {
            $message = $e->getMessage();

            return false;
        }
    }

    public function __toString(): string
    {
        return $this->key.(null === $this->fragment ? '' : '#'.$this->fragment);
    }

    /** @return array{0: ?float, 1: ?float} */
    private static function time(string $value): array
    {
        $value = (string) preg_replace('/^npt:/', '', $value);
        [$start, $end] = explode(',', $value, 2) + [1 => null];
        $from = '' === $start ? 0.0 : self::clock($start);
        $to = null === $end ? null : self::clock($end);
        if (null !== $to && $to <= $from) {
            throw new \InvalidArgumentException(sprintf('Media fragment t=%s ends before it starts.', $value));
        }

        return [$from, $to];
    }

    private static function clock(string $value): float
    {
        if (1 === preg_match('/^\d+(\.\d+)?$/', $value)) {
            return (float) $value;
        }
        if (1 === preg_match('/^(?:(\d+):)?([0-5]?\d):([0-5]\d(?:\.\d+)?)$/', $value, $m)) {
            return (int) $m[1] * 3600 + (int) $m[2] * 60 + (float) $m[3];
        }
        throw new \InvalidArgumentException(sprintf('Invalid media fragment time "%s".', $value));
    }

    /** @return array{unit: string, x: float, y: float, w: float, h: float} */
    private static function region(string $value): array
    {
        $unit = 'pixel';
        if (preg_match('/^(pixel|percent):(.*)$/', $value, $m)) {
            [, $unit, $value] = $m;
        }
        $parts = explode(',', $value);
        if (4 !== \count($parts) || [] !== array_filter($parts, static fn (string $p): bool => 1 !== preg_match('/^\d+(\.\d+)?$/', $p))) {
            throw new \InvalidArgumentException(sprintf('Media fragment xywh=%s needs four non-negative numbers.', $value));
        }
        [$x, $y, $w, $h] = array_map('floatval', $parts);
        if ($w <= 0 || $h <= 0) {
            throw new \InvalidArgumentException(sprintf('Media fragment xywh=%s has an empty region.', $value));
        }
        if ('pixel' === $unit && [] !== array_filter($parts, static fn (string $p): bool => str_contains($p, '.'))) {
            throw new \InvalidArgumentException(sprintf('Media fragment xywh=%s uses whole pixels.', $value));
        }
        if ('percent' === $unit && ($x + $w > 100 || $y + $h > 100)) {
            throw new \InvalidArgumentException(sprintf('Media fragment xywh=percent:%s runs off the image.', $value));
        }

        return ['unit' => $unit, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }
}
