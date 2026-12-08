<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/** Draft voicings on disk, keyed by a hash of the text and the voice preset: a changed line is voiced again. */
final class DraftCache
{
    public function __construct(private readonly string $directory)
    {
    }

    /** @param array<string, mixed> $preset */
    public function path(string $text, array $preset): string
    {
        ksort($preset);

        return $this->directory.'/'.substr(hash('sha256', json_encode([$text, $preset], \JSON_THROW_ON_ERROR)), 0, 20).'.wav';
    }

    /** @param array<string, mixed> $preset */
    public function has(string $text, array $preset): bool
    {
        return is_file($this->path($text, $preset));
    }

    /** @param array<string, mixed> $preset */
    public function put(string $text, array $preset, string $wav): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(sprintf('Cannot create %s.', $this->directory));
        }
        $path = $this->path($text, $preset);
        file_put_contents($path, $wav);

        return $path;
    }
}
