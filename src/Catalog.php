<?php

declare(strict_types=1);

namespace Survos\Slugline;

use Symfony\Component\Yaml\Yaml;

/**
 * One project's assets (a tour or a film), shared by every script in it: `assets.yaml` or `<project>.assets.yaml`
 * beside the `.fountain` files. Scripts name assets by key only; a W3C Media Fragment selects part of one.
 *
 * ```yaml
 * catalog: slugline-assets/1
 * project: desmoines
 * assets:                      # key → {kind, source, label, credit, rights, license, year, ...}
 *   nit-1868-p3: {kind: page, source: https://tile.loc.gov/..., label: ..., year: 1868}
 *   narrator: {kind: voice, draft: {engine: mlx-audio, voice: af_heart}, final: voice:narrator}
 *   va-growth: {kind: map, source: /maps/us-counties-10m.json, map: {area: [51], counties: [51157, 51107], years: [1950, 2020], data: /maps/census/counties-51.json}}
 * characters:                  # Fountain cue → {name, role, wikidata, portrait (asset key), voice (asset key)}
 *   STONE: {name: William M. Stone, portrait: stone-portrait, voice: stone}
 * sources:                     # citation ID → {label, url, license, role}
 *   C: {label: ..., url: ...}
 * ```
 */
final class Catalog
{
    public const string FORMAT = 'slugline-assets/1';
    public const array KINDS = ['image', 'page', 'map', 'audio', 'interview', 'music', 'sfx', 'voice'];

    /**
     * @param array<string, array<string, mixed>> $assets
     * @param array<string, array<string, mixed>> $characters
     * @param array<string, array<string, mixed>> $sources
     */
    public function __construct(
        public array $assets = [],
        public array $characters = [],
        public array $sources = [],
        public ?string $project = null,
        public ?string $path = null,
        /** @var array<string, array<string, array<string, mixed>>> other cataloged things by kind (locations, props, shots), from OMC */
        public array $entries = [],
        /** @var list<Problem> found while reading the catalog, reported by Linter::lintProject() */
        public array $problems = [],
    ) {
    }

    public static function load(string $path): self
    {
        $data = str_ends_with($path, '.json')
            ? json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR)
            : Yaml::parseFile($path);
        $catalog = self::fromArray(\is_array($data) ? $data : []);
        $catalog->path = $path;

        return $catalog;
    }

    /**
     * The catalog for a script: the title page's `Assets:` file, else `assets.yaml|json`, else the one
     * `*.assets.yaml|json` in the script's directory.
     */
    public static function forScript(string $scriptPath, ?Script $script = null): ?self
    {
        $dir = \dirname($scriptPath);
        if (null !== $named = $script?->meta('assets')) {
            // A pointer such as `omc:xmas` names a catalog the app reads itself (rph: its OMC database).
            if (1 === preg_match('/^[a-z][a-z0-9+.-]*:(?!\/)/', $named)) {
                return null;
            }
            $named = str_starts_with($named, '/') ? $named : $dir.'/'.$named;

            return is_dir($named) ? Omc\OmcCatalog::fromDirectory($named) : self::load($named);
        }
        foreach (['assets.yaml', 'assets.yml', 'assets.json'] as $name) {
            if (is_file($dir.'/'.$name)) {
                return self::load($dir.'/'.$name);
            }
        }
        $found = glob($dir.'/*.assets.{yaml,yml,json}', \GLOB_BRACE) ?: [];

        return 1 === \count($found) ? self::load($found[0]) : null;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data['assets'] ?? [], $data['characters'] ?? [], $data['sources'] ?? [], $data['project'] ?? null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'catalog' => self::FORMAT,
            'project' => $this->project,
            'assets' => $this->assets,
            'characters' => $this->characters,
            'sources' => $this->sources,
        ], static fn (mixed $v): bool => null !== $v && [] !== $v);
    }

    public function toYaml(): string
    {
        return Yaml::dump($this->toArray(), 4, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
    }

    public function save(string $path): void
    {
        file_put_contents($path, str_ends_with($path, '.json')
            ? json_encode($this->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)."\n"
            : $this->toYaml());
    }

    /** @return array<string, mixed>|null */
    public function asset(string $key): ?array
    {
        return $this->assets[MediaRef::parse($key)->key] ?? null;
    }

    /**
     * @param list<string> $kinds
     *
     * @return array<string, array<string, mixed>>
     */
    public function assetsOfKind(array $kinds): array
    {
        return array_filter($this->assets, static fn (array $a): bool => \in_array($a['kind'] ?? 'image', $kinds, true));
    }

    /**
     * The catalog plus a script's inline `[[def ...]]` declarations; the catalog wins when both define a key.
     */
    public function withScript(Script $script): self
    {
        $merged = clone $this;
        foreach ($script->declarations() as $kind => $defs) {
            foreach ($defs as $id => $def) {
                match ($kind) {
                    'char' => $merged->characters[$id] ??= self::fields($def, 'description'),
                    'src' => $merged->sources[$id] ??= self::fields($def, 'label'),
                    'img', 'mus' => $merged->assets[$id] ??= ['kind' => 'mus' === $kind ? 'music' : ($def->get('type') ?? 'image'), ...self::fields($def, 'label', ['type', 'url'], $def->get('url'))],
                    default => null,
                };
            }
        }

        return $merged;
    }

    /**
     * A catalog from a story.v1 document: resources become assets, cast becomes characters, keyed credits
     * become sources.
     *
     * @param array<string, mixed> $story
     */
    public static function fromStory(array $story, ?string $project = null): self
    {
        $assets = [];
        foreach ($story['resources'] ?? [] as $id => $resource) {
            $assets[(string) $id] = self::assetFromResource($resource);
        }
        $sources = [];
        foreach ($story['credits'] ?? [] as $credit) {
            if (\is_array($credit) && isset($credit['id'])) {
                $id = (string) $credit['id'];
                unset($credit['id']);
                $sources[$id] = $credit;
            }
        }

        return new self($assets, $story['cast'] ?? [], $sources, $project);
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    public static function assetFromResource(array $resource): array
    {
        $asset = ['kind' => $resource['type'] ?? 'image'];
        $url = $resource['url'] ?? $resource['image'] ?? null;
        if (null !== $url) {
            $asset['source'] = $url;
        }
        foreach ($resource as $key => $value) {
            match ($key) {
                'type', 'url', 'image', 'year', 'sourceUrl' => null,
                'title', 'label' => $asset['label'] = $value,
                'source' => $asset['origin'] = $value,
                'when' => \is_array($value) && ['start', 'precision'] === array_keys($value) && 'year' === $value['precision'] && 1 === preg_match('/^\d{4}$/', (string) $value['start'])
                    ? $asset['year'] = (int) $value['start']
                    : $asset['when'] = $value,
                default => $asset[$key] = $value,
            };
        }
        if (isset($resource['year']) && !isset($asset['year'])) {
            $asset['year'] = (int) $resource['year'];
        }

        return $asset;
    }

    /**
     * The story.v1 resource for an asset.
     *
     * @param array<string, mixed> $asset
     *
     * @return array<string, mixed>
     */
    public static function resourceFromAsset(array $asset): array
    {
        $resource = ['type' => $asset['kind'] ?? 'image'];
        $source = $asset['source'] ?? null;
        if (null !== $source) {
            $resource[1 === preg_match('~^https?://~', (string) $source) ? 'url' : 'pointer'] = $source;
        }
        foreach ($asset as $key => $value) {
            match ($key) {
                'kind', 'source', 'draft', 'final' => null,
                'label' => $resource['title'] = $value,
                'origin' => $resource['source'] = $value,
                'year' => $resource['when'] = ['start' => (string) $value, 'precision' => 'year'],
                default => $resource[$key] = $value,
            };
        }

        return $resource;
    }

    /**
     * @param list<string> $skip
     *
     * @return array<string, mixed>
     */
    private static function fields(Annotation $def, string $textField, array $skip = [], ?string $source = null): array
    {
        $fields = array_diff_key($def->attributes, array_flip($skip));
        if (null !== $source) {
            $fields = ['source' => $source, ...$fields];
        }
        if (null !== $def->text) {
            $fields[$textField] = $def->text;
        }

        return $fields;
    }
}
