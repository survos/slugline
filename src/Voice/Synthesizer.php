<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/** Turns text into speech. Implementations call a TTS service; tests use a fake. */
interface Synthesizer
{
    /**
     * @param array<string, mixed> $preset a catalog voice's `draft` preset: engine, voice, and engine options
     *
     * @return string WAV bytes
     */
    public function synthesize(string $text, array $preset): string;
}
