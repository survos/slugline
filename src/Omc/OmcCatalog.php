<?php

declare(strict_types=1);

namespace Survos\Slugline\Omc;

use Survos\Slugline\Catalog;
use Survos\Slugline\Problem;
use Survos\Slugline\Vocabulary;

/**
 * A slugline Catalog read from MovieLabs OMC entities, so a project keeps one catalog (OMC) and no key file.
 *
 * A script key is an OMC identifier in the `slugline` scope whose value is `kind:id`, the same form as a
 * `[[def kind:id]]` note: `img:office-airshaft`, `sfx:vehicle.siren-approach`, `mus:theme-play`, `char:JESS`,
 * `src:C`, `location:office`. Entities without one are not part of the catalog.
 *
 * | Key kind | Catalog section | From the entity |
 * | --- | --- | --- |
 * | `img` `page` | assets, kind image/page | media `url` (a video's `poster`), `credit`, rights or license |
 * | `sfx`, `amb`, `mus`, `audio`, `interview`, `voice` | assets, kind sfx/audio/music/… | as above; `mus:<cue>-<action>` becomes `actions` on the cue |
 * | `char` | characters, keyed by cue | `name`, `description`; `wikidata` from a wikidata identifier; `portrait` from the first Depiction whose Depicter is a cataloged asset |
 * | `src` | sources | `label` (else name or description) |
 * | anything else (`location`, `prop`, `wardrobe`, `shot`) | entries[kind] | `name`, `description` |
 *
 * Media is read from the first customData value that has `url` and `kind` (rph's `rph.media/1`). Fields OMC
 * has no place for (url, license, voice, a citation's label) go in a customData value in
 * the `slugline` domain; they are merged into the entry as written and win over what is read natively. Every entry keeps its OMC identifier as
 * `omc` (`scope`, `value`). Duplicate or malformed keys are reported in `Catalog::$problems`.
 */
final class OmcCatalog
{
    public const string SCOPE = 'slugline';
    private const array ASSET_KINDS = ['img' => 'image', 'page' => 'page', 'sfx' => 'sfx', 'amb' => 'audio', 'audio' => 'audio', 'mus' => 'music', 'interview' => 'interview', 'voice' => 'voice'];

    /** Every `*.json` file in a directory that holds a flat list of OMC entities (such as rph's data/xmas). */
    public static function fromDirectory(string $dir, ?string $project = null): Catalog
    {
        $entities = [];
        foreach (glob(rtrim($dir, '/').'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            if (\is_array($data) && array_is_list($data)) {
                array_push($entities, ...array_filter($data, static fn (mixed $e): bool => \is_array($e) && isset($e['entityType'])));
            }
        }
        $catalog = self::fromEntities($entities, $project ?? basename($dir));
        $catalog->path = $dir;

        return $catalog;
    }

    /** @param iterable<array<string, mixed>|object> $entities OMC entities, decoded */
    public static function fromEntities(iterable $entities, ?string $project = null, ?Vocabulary $vocabulary = null): Catalog
    {
        $actions = (Vocabulary::bundled()->toArray()['musicActions'] ?? []);
        if (null !== $vocabulary) {
            $actions = $vocabulary->toArray()['musicActions'] ?? $actions;
        }
        $catalog = new Catalog(project: $project);
        $seen = [];
        $cues = [];
        $assetIds = [];   // "scope|value" of any identifier of an asset entity => its asset key
        $depicters = [];  // cue => identifiers of its Depictions' Depicters, in order
        foreach ($entities as $entity) {
            $entity = \is_array($entity) ? $entity : json_decode(json_encode($entity, \JSON_THROW_ON_ERROR), true);
            $keys = array_values(array_filter($entity['identifier'] ?? [], static fn (array $id): bool => self::SCOPE === ($id['identifierScope'] ?? null)));
            if ([] === $keys) {
                continue;
            }
            $omc = ['scope' => $entity['identifier'][0]['identifierScope'] ?? null, 'value' => $entity['identifier'][0]['identifierValue'] ?? null];
            foreach ($keys as $id) {
                $key = (string) $id['identifierValue'];
                if (isset($seen[$key])) {
                    $catalog->problems[] = new Problem(sprintf('OMC key %s is on both %s and %s.', $key, $seen[$key], $omc['value']));
                    continue;
                }
                $seen[$key] = $omc['value'];
                if (1 !== preg_match('/^([a-z][a-z0-9-]*):(.+)$/', $key, $m)) {
                    $catalog->problems[] = new Problem(sprintf('OMC key "%s" on %s is not kind:id.', $key, $omc['value']));
                    continue;
                }
                [, $kind, $name] = $m;
                $extra = self::sluglineData($entity);
                $base = array_filter(['name' => $entity['name'] ?? null, 'description' => $entity['description'] ?? null], static fn (mixed $v): bool => null !== $v && '' !== $v);
                if (isset(self::ASSET_KINDS[$kind])) {
                    $asset = self::asset($entity, self::ASSET_KINDS[$kind], $extra) + ['omc' => $omc];
                    foreach ($entity['identifier'] as $other) {
                        $assetIds[($other['identifierScope'] ?? '').'|'.($other['identifierValue'] ?? '')] ??= $name;
                    }
                    $action = null;
                    if ('mus' === $kind && 1 === preg_match('/^(.+)-('.implode('|', array_map('preg_quote', $actions)).')$/', $name, $a)) {
                        [, $name, $action] = $a;
                    }
                    if (isset($catalog->assets[$name]) && !isset($cues[$name])) {
                        $catalog->problems[] = new Problem(sprintf('OMC keys %s and %s both give the asset key %s.', $catalog->assets[$name]['key'] ?? $name, $key, $name));
                        continue;
                    }
                    if (null !== $action) {
                        $catalog->assets[$name] ??= ['kind' => 'music'];
                        $catalog->assets[$name]['actions'][$action] = $asset;
                        $cues[$name] = true;
                    } elseif ('music' === $asset['kind'] && isset($cues[$name])) {
                        $catalog->assets[$name] = $asset + $catalog->assets[$name];
                    } else {
                        $catalog->assets[$name] = $asset;
                        if ('music' === $asset['kind']) {
                            $cues[$name] = true;
                        }
                    }
                } elseif ('char' === $kind) {
                    $native = [];
                    foreach ($entity['identifier'] as $other) {
                        if ('wikidata' === ($other['identifierScope'] ?? null)) {
                            $native['wikidata'] ??= $other['identifierValue'];
                        }
                    }
                    $catalog->characters[$name] = $extra + $base + $native + ['omc' => $omc];
                    foreach ($entity['Depiction'] ?? [] as $depiction) {
                        foreach ($depiction['Depicter']['identifier'] ?? [] as $depicter) {
                            $depicters[$name][] = ($depicter['identifierScope'] ?? '').'|'.($depicter['identifierValue'] ?? '');
                        }
                    }
                } elseif ('src' === $kind) {
                    $catalog->sources[$name] = $extra + ['label' => $entity['name'] ?? $entity['description'] ?? $name] + array_diff_key($base, ['name' => true]) + ['omc' => $omc];
                } else {
                    $catalog->entries[$kind][$name] = $extra + $base + ['entityType' => $entity['entityType'], 'omc' => $omc];
                }
            }
        }

        // A character's portrait, when the slugline data doesn't name one: the first Depiction whose Depicter is a cataloged asset.
        foreach ($depicters as $cue => $ids) {
            if (isset($catalog->characters[$cue]['portrait'])) {
                continue;
            }
            foreach ($ids as $id) {
                if (isset($assetIds[$id])) {
                    $catalog->characters[$cue]['portrait'] = $assetIds[$id];
                    break;
                }
            }
        }

        return $catalog;
    }

    /**
     * @param array<string, mixed> $entity
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function asset(array $entity, string $kind, array $extra): array
    {
        $media = [];
        foreach ($entity['customData'] ?? [] as $data) {
            if (isset($data['value']['url'], $data['value']['kind']) && \is_array($data['value'])) {
                $media = $data['value'];
                break;
            }
        }
        $source = 'video' === ($media['kind'] ?? null) ? $media['poster'] ?? null : $media['url'] ?? null;
        $license = $media['rights'] ?? $media['license'] ?? $media['extras']['sourceManifestEntry']['license'] ?? null;

        return array_filter($extra + [
            'kind' => $kind,
            'source' => $source,
            'video' => 'video' === ($media['kind'] ?? null) ? $media['url'] ?? null : null,
            'label' => $entity['description'] ?? null,
            'credit' => '' === ($media['credit'] ?? '') ? null : $media['credit'],
            'rights' => $license,
            'provenance' => $media['extras'] ?? null,
        ], static fn (mixed $v): bool => null !== $v);
    }

    /** @param array<string, mixed> $entity @return array<string, mixed> */
    private static function sluglineData(array $entity): array
    {
        $fields = [];
        foreach ($entity['customData'] ?? [] as $data) {
            if (self::SCOPE === ($data['domain'] ?? null) && \is_array($data['value'] ?? null)) {
                $fields = [...$fields, ...$data['value']];
            }
        }

        return $fields;
    }
}
