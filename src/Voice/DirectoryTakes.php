<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/**
 * Takes stored as `<dir>/<lineId>.wav|mp3|flac|m4a`. WAV durations are read from the file; other formats
 * need a `<lineId>.json` sidecar with `{"seconds": 4.2}`.
 */
final class DirectoryTakes implements Takes
{
    public function __construct(private readonly string $directory)
    {
    }

    public function find(string $lineId): ?array
    {
        foreach (['wav', 'mp3', 'flac', 'm4a'] as $extension) {
            $path = $this->directory.'/'.$lineId.'.'.$extension;
            if (!is_file($path)) {
                continue;
            }
            $sidecar = $this->directory.'/'.$lineId.'.json';
            if (is_file($sidecar)) {
                $seconds = json_decode((string) file_get_contents($sidecar), true, flags: \JSON_THROW_ON_ERROR)['seconds'] ?? null;
            } elseif ('wav' === $extension) {
                $seconds = Wav::seconds((string) file_get_contents($path));
            } else {
                throw new \RuntimeException(sprintf('Take %s has no duration: add %s with {"seconds": ...}.', $path, $sidecar));
            }

            return ['path' => $path, 'seconds' => (float) $seconds];
        }

        return null;
    }
}
