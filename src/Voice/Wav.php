<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

final class Wav
{
    /** Duration of RIFF/WAVE audio, from its fmt and data chunks. */
    public static function seconds(string $bytes): float
    {
        if (!str_starts_with($bytes, 'RIFF') || 'WAVE' !== substr($bytes, 8, 4)) {
            throw new \InvalidArgumentException('Not WAV audio.');
        }
        $byteRate = null;
        $offset = 12;
        $length = \strlen($bytes);
        while ($offset + 8 <= $length) {
            $id = substr($bytes, $offset, 4);
            $size = unpack('V', substr($bytes, $offset + 4, 4))[1];
            if ('fmt ' === $id) {
                $byteRate = unpack('V', substr($bytes, $offset + 16, 4))[1];
            } elseif ('data' === $id && null !== $byteRate && $byteRate > 0) {
                // Streamed WAV may leave the size unset (0 or 0xFFFFFFFF); use what is there.
                $size = 0 === $size || $size > $length - $offset - 8 ? $length - $offset - 8 : $size;

                return round($size / $byteRate, 3);
            }
            $offset += 8 + $size + ($size % 2);
        }
        throw new \InvalidArgumentException('WAV audio has no fmt or data chunk.');
    }

    /** Silent 16-bit mono WAV of a given length: for tests and placeholders. */
    public static function silence(float $seconds, int $rate = 24000): string
    {
        $data = str_repeat("\0\0", (int) round($seconds * $rate));

        return 'RIFF'.pack('V', 36 + \strlen($data)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
            .'data'.pack('V', \strlen($data)).$data;
    }
}
