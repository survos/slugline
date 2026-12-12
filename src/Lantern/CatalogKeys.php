<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Vocabulary;

/**
 * The keys a script's relations may name, by the vocabulary's ref kind, read from an OMC catalog directory:
 * identifiers with scope "slugline" and value "kind:key". A ref kind accepts every catalog kind the vocabulary's
 * catalogKinds lists for it, so img= resolves to img:, page: and map: entries.
 */
final class CatalogKeys
{
    /** Catalog kinds the OMC files spell differently from the ref kind. */
    private const array ALIAS = ['image' => 'img', 'music' => 'mus'];

    /** @return array<string, array<string, true>> */
    public static function fromOmc(string $dir, ?Vocabulary $vocabulary = null): array
    {
        $vocabulary ??= Vocabulary::bundled();
        $declared = [];
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!\is_array($data) || !array_is_list($data)) {
                continue;
            }
            foreach ($data as $entity) {
                foreach ($entity['identifier'] ?? [] as $id) {
                    if ('slugline' === ($id['identifierScope'] ?? null) && str_contains((string) $id['identifierValue'], ':')) {
                        [$kind, $key] = explode(':', $id['identifierValue'], 2);
                        $declared[$kind][$key] = true;
                    }
                }
            }
        }
        $known = $declared;
        foreach ($vocabulary->toArray()['catalogKinds'] ?? [] as $ref => $kinds) {
            foreach ($kinds as $k) {
                $known[$ref] = ($known[$ref] ?? []) + ($declared[self::ALIAS[$k] ?? $k] ?? []);
            }
        }
        ksort($known);

        return $known;
    }

    /**
     * The scripts a site manifest lists, as script: keys.
     *
     * @return array<string, true>
     */
    public static function scripts(Site $site): array
    {
        $keys = [];
        foreach ($site->files as $f) {
            if ($f instanceof SiteScript) {
                $keys[$f->id] = true;
            }
        }

        return $keys;
    }
}
