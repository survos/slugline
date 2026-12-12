<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/**
 * The Lantern catalog view of an OMC catalog directory: every entity with a "slugline" identifier becomes a
 * character, location, source, image or sound entry under its key, with its Wikidata id, URL and credit.
 */
final class OmcToLantern
{
    public function catalog(string $dir, string $id, string $title): Catalog
    {
        $cat = new Catalog();
        $cat->id = $id;
        $cat->title = $title;
        $text = fn (?string $s) => null === $s || '' === trim($s) ? [] : [trim(preg_replace('/\s+/u', ' ', $s))];
        $byKind = [];
        foreach (glob("$dir/*.json") as $f) {
            $data = json_decode(file_get_contents($f), true);
            if (!is_array($data) || !array_is_list($data)) {
                continue;
            }
            foreach ($data as $e) {
                $ids = [];
                foreach ($e['identifier'] ?? [] as $i) {
                    $ids[$i['identifierScope']][] = $i['identifierValue'];
                }
                $wd = $ids['wikidata'][0] ?? null;
                $custom = [];
                foreach ($e['customData'] ?? [] as $c) {
                    if ('slugline' === ($c['domain'] ?? null)) {
                        $custom = $c['value'] + $custom;
                    }
                }
                foreach ($ids['slugline'] ?? [] as $v) {
                    if (!str_contains($v, ':')) {
                        continue;
                    }
                    [$kind, $key] = explode(':', $v, 2);
                    $o = match ($kind) {
                        'char' => new CatCharacter(),
                        'location' => new CatLocation(),
                        'src' => new CatSource(),
                        'img', 'page', 'map' => new CatImage(),
                        'mus', 'amb', 'sfx' => new CatSound(),
                        default => null,
                    };
                    if (null === $o) {
                        continue;
                    }
                    $o->key = $key;
                    if ($o instanceof CatCharacter || $o instanceof CatLocation) {
                        $o->name = $e['name'] ?? $key;
                        $o->wikidata = $wd;
                        $o->content = $text($e['description'] ?? null);
                    } elseif ($o instanceof CatSource) {
                        $o->url = $custom['url'] ?? null;
                        $o->content = $text($e['name'] ?? $key);
                    } elseif ($o instanceof CatImage) {
                        $o->kind = ImageKind::from(['img' => 'image', 'page' => 'page', 'map' => 'map'][$kind]);
                        $o->url = $custom['url'] ?? null;
                        $o->credit = isset($custom['credit']) ? trim(preg_replace('/\s+/u', ' ', $custom['credit'])) : null;
                        $o->content = $text($e['name'] ?? null);
                    } else {
                        $o->kind = SoundKind::from($kind);
                        $o->content = $text($e['description'] ?? $e['name'] ?? null);
                    }
                    $byKind[$kind][$key] = $o;
                }
            }
        }
        foreach (['char', 'location', 'src', 'img', 'page', 'map', 'mus', 'amb', 'sfx'] as $k) {
            $list = $byKind[$k] ?? [];
            if ('src' === $k) {
                uksort($list, 'strnatcmp');
            } else {
                ksort($list);
            }
            array_push($cat->entries, ...array_values($list));
        }

        return $cat;
    }
}
