<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * A versioned annotation vocabulary, loaded from JSON (resources/vocabulary/slugline-1.json).
 * Scripts name it on the title page: `Vocabulary: slugline/1`.
 */
final class Vocabulary
{
    public const string LATEST = 'slugline/1';

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public static function load(string $file): self
    {
        return new self(json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR));
    }

    /** The bundled vocabulary, by ID or alias (`slugline/1`, `rph-annotations/1`). */
    public static function bundled(string $id = self::LATEST): self
    {
        foreach (glob(self::directory().'/*.json') ?: [] as $file) {
            $vocabulary = self::load($file);
            if ($vocabulary->accepts($id)) {
                return $vocabulary;
            }
        }

        throw new \InvalidArgumentException(sprintf('No bundled vocabulary "%s".', $id));
    }

    public static function directory(): string
    {
        return \dirname(__DIR__).'/resources/vocabulary';
    }

    public function id(): string
    {
        return $this->data['id'];
    }

    /** True for this vocabulary's ID and the older IDs it covers. */
    public function accepts(string $id): bool
    {
        return $id === $this->data['id'] || \in_array($id, $this->data['aliases'] ?? [], true);
    }

    /** @return array<string, mixed>|null rule for a key on a scene or element */
    public function key(string $key): ?array
    {
        return $this->data['keys'][$key] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function def(string $kind): ?array
    {
        return $this->data['defs'][$kind] ?? null;
    }

    /** @return list<string> */
    public function directives(): array
    {
        return $this->data['directives'] ?? ['def'];
    }

    /** How references of a kind are checked: required, declared-or-manifest or external. */
    public function refPolicy(string $kind): string
    {
        return $this->data['refs'][$kind] ?? 'external';
    }

    /** @return list<string> catalog asset kinds a reference kind accepts (img → image, page) */
    public function catalogKinds(string $kind): array
    {
        return $this->data['catalogKinds'][$kind] ?? [$kind];
    }

    /** @return array<string, mixed> mappings to playback targets (VRM expressions, OTIO motion) */
    public function compileTargets(): array
    {
        return $this->data['compile'] ?? [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Checks one value against a rule. References are not resolved here; see Linter.
     *
     * @param array<string, mixed> $rule
     */
    public function valid(array $rule, string $value): bool
    {
        return match (true) {
            isset($rule['enum']) => \in_array($value, $rule['enum'], true),
            isset($rule['pattern']) => 1 === preg_match('~'.$rule['pattern'].'~u', $value),
            default => match ($rule['type'] ?? null) {
                'seconds' => 1 === preg_match('/^\d+(\.\d+)?$/', $value),
                'text' => '' !== trim($value),
                'location' => 1 === preg_match('~^(https?://|/)\S+$~', $value),
                'image' => 1 === preg_match('~^((https?://|/)\S+|[\w.:-]+(#\S*)?)$~u', $value),
                'ref' => $this->all($value, '/^[\w.:-]+(#\S*)?$/u', $rule['list'] ?? false),
                'slugs' => $this->all($value, '/^[a-z0-9][a-z0-9-]*$/', true),
                'sounds' => $this->all($value, '/^[a-z]+\.[a-z0-9-]+$/', true),
                'beds' => $this->all($value, '/^[a-z0-9-]+:('.implode('|', $this->data['bedActions']).')$/', true),
                'music' => $this->all($value, '/^[a-z0-9-]+:('.implode('|', $this->data['musicActions']).')$/', true),
                'emotions' => $this->emotions($value),
                default => false,
            },
        };
    }

    private function emotions(string $value): bool
    {
        $terms = [...$this->data['emotions']['everyday'], ...$this->data['emotions']['extensions']];
        foreach (Annotation::split($value) as $item) {
            if (1 !== preg_match('/^([a-z]+)(:[123])?$/', $item, $matches) || !\in_array($matches[1], $terms, true)) {
                return false;
            }
        }

        return '' !== $value;
    }

    private function all(string $value, string $pattern, bool $list): bool
    {
        $items = $list ? Annotation::split($value) : [$value];
        foreach ($items as $item) {
            if (1 !== preg_match($pattern, $item)) {
                return false;
            }
        }

        return [] !== $items;
    }
}
