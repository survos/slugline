<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

use Survos\Slugline\Catalog;
use Survos\Slugline\Element;
use Survos\Slugline\ElementType;
use Survos\Slugline\Script;

/**
 * Voices every dialogue line with an `id=`, for compiling a timeline.
 *
 * - draft: speaks each line with the speaker's draft preset (a fast engine such as Kokoro via mlx-audio),
 *   cached by a hash of the text and the preset, so only changed lines are voiced again;
 * - final: uses approved takes, found by line ID.
 *
 * The text spoken is the line's `spoken=` when present, else the line as written. Speaker → catalog
 * character → its `voice` asset → that asset's `draft` preset or `final` voice.
 */
final class Voicer
{
    public function __construct(
        private readonly ?Synthesizer $synthesizer = null,
        private readonly ?DraftCache $cache = null,
        private readonly ?Takes $takes = null,
    ) {
    }

    public function voice(Script $script, Catalog $catalog, string $mode = Recording::DRAFT): Voicing
    {
        $catalog = $catalog->withScript($script);
        $voicing = new Voicing();
        foreach ($script->elements() as $element) {
            if (ElementType::Dialogue !== $element->type) {
                continue;
            }
            $id = $element->id();
            if (null === $id) {
                $voicing->missing[] = sprintf('Line %s by %s has no id=, so it cannot be voiced.', $element->line ?? '?', $element->speaker);
                continue;
            }
            $text = $element->attributes()['spoken'] ?? $element->text;
            $voiceKey = $catalog->characters[$element->speaker ?? '']['voice'] ?? null;
            $voice = null === $voiceKey ? null : $catalog->asset((string) $voiceKey);
            if (null === $voice || 'voice' !== ($voice['kind'] ?? null)) {
                $voicing->missing[] = sprintf('%s: %s has no cataloged voice.', $id, $element->speaker);
                continue;
            }
            $recording = Recording::FINAL === $mode
                ? $this->final($id, $element, (string) $voiceKey, $voicing)
                : $this->draft($id, $element, $text, (string) $voiceKey, $voice, $voicing);
            if (null !== $recording) {
                $voicing->recordings[$id] = $recording;
            }
        }

        return $voicing;
    }

    /** @param array<string, mixed> $voice */
    private function draft(string $id, Element $element, string $text, string $voiceKey, array $voice, Voicing $voicing): ?Recording
    {
        $preset = $voice['draft'] ?? null;
        if (!\is_array($preset)) {
            $voicing->missing[] = sprintf('%s: voice %s has no draft preset.', $id, $voiceKey);

            return null;
        }
        if (null === $this->cache) {
            throw new \LogicException('Draft voicing needs a DraftCache.');
        }
        if ($this->cache->has($text, $preset)) {
            $path = $this->cache->path($text, $preset);
        } else {
            if (null === $this->synthesizer) {
                throw new \LogicException('Draft voicing needs a Synthesizer.');
            }
            $path = $this->cache->put($text, $preset, $this->synthesizer->synthesize($text, $preset));
            ++$voicing->synthesized;
        }

        return new Recording($id, $path, Wav::seconds((string) file_get_contents($path)), Recording::DRAFT, $element->speaker, $voiceKey, $text);
    }

    private function final(string $id, Element $element, string $voiceKey, Voicing $voicing): ?Recording
    {
        $take = $this->takes?->find($id);
        if (null === $take) {
            $voicing->missing[] = sprintf('%s: no approved take.', $id);

            return null;
        }

        return new Recording($id, $take['path'], $take['seconds'], Recording::FINAL, $element->speaker, $voiceKey);
    }
}
