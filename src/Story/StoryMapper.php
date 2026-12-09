<?php

declare(strict_types=1);

namespace Survos\Slugline\Story;

use Survos\Slugline\Annotation;
use Survos\Slugline\Catalog;
use Survos\Slugline\Element;
use Survos\Slugline\ElementType;
use Survos\Slugline\MediaRef;
use Survos\Slugline\Scene;
use Survos\Slugline\Script;
use Survos\Slugline\Vocabulary;

/**
 * Converts between a story.v1 document (https://github.com/tacman/story-contract) and an annotated Fountain
 * Script. story.v1 is the machine form; Fountain is the text form people read and edit.
 *
 * Fountain holds what is authored for the film: title page, cast, sources, resources, blocks with their
 * ordered lines, media placement and quotes. It never holds build output (voice files, timings, clipping
 * boxes) or tour structure (geo, radius, when, path, queries, connections, projections). toStory() takes
 * the previous story as $base and carries everything Fountain does not hold, matching blocks by ID.
 *
 * The field mapping and the story.v1 additions it relies on are in docs/story-v1.md.
 */
final class StoryMapper
{
    public const string SCHEMA = 'https://tacman.github.io/story-contract/schema/story.v1.schema.json';

    /** Title-page keys that map to story fields. */
    private const array TITLE_PAGE = ['Title' => 'title', 'Subtitle' => 'subtitle', 'Dek' => 'dek', 'Status' => 'status', 'Language' => 'language', 'Story' => 'id'];
    /** Resource keys older producers (rut) wrote instead of the schema's; read, never written. */
    private const array LEGACY_RESOURCE_KEYS = ['label', 'image', 'sourceUrl', 'year'];
    private const array RESOURCE_KINDS = ['image' => 'img', 'music' => 'mus'];

    /**
     * @param string       $narrator           cue for narration when a block has only `body`
     * @param list<string> $narratorExtensions cue extensions for that narration
     * @param string       $blockType          block type written as no `type=` note
     */
    public function __construct(
        private readonly string $narrator = 'NARRATOR',
        private readonly array $narratorExtensions = ['V.O.'],
        private readonly string $blockType = 'media_text',
    ) {
    }

    // ---------------------------------------------------------------- story.v1 → Fountain

    /**
     * @param array<string, mixed> $story
     * @param Catalog|null         $catalog the project catalog: entries it holds are not repeated as inline defs
     */
    public function toScript(array $story, ?Catalog $catalog = null): Script
    {
        $fountain = $story['meta']['fountain'] ?? [];
        $resources = $story['resources'] ?? [];
        $blocks = $story['blocks'] ?? [];
        foreach ($blocks as $b => $block) {
            // Inline resources in media become declared resources, referenced by ID.
            foreach ($block['media'] ?? [] as $m => $item) {
                if (!isset($item['ref']) && \is_array($item)) {
                    $id = (string) ($item['id'] ?? ($block['id'] ?? $b + 1).'-media-'.($m + 1));
                    $resources[$id] = $item;
                    $blocks[$b]['media'][$m] = ['ref' => $id];
                }
            }
        }

        $titlePage = [];
        foreach (self::TITLE_PAGE as $key => $field) {
            if ('id' === $field) {
                continue;
            }
            if (isset($story[$field]) && '' !== $story[$field]) {
                $titlePage[$key] = (string) $story[$field];
            }
        }
        if (isset($story['id']) && $story['id'] !== self::slug((string) ($story['title'] ?? ''))) {
            $titlePage['Story'] = (string) $story['id'];
        }
        $titlePage = [...$titlePage, ...($fountain['titlePage'] ?? [])];
        $titlePage['Vocabulary'] ??= Vocabulary::LATEST;

        $script = new Script($titlePage);
        $script->boneyard = array_values($fountain['boneyard'] ?? []);

        foreach ($story['cast'] ?? [] as $id => $member) {
            if (isset($catalog?->characters[$id])) {
                continue;
            }
            $script->annotate(Annotation::def('char', (string) $id, self::scalars($member, ['description']), $member['description'] ?? null));
        }
        foreach ($story['credits'] ?? [] as $n => $credit) {
            $credit = \is_string($credit) ? ['label' => $credit] : $credit;
            if (isset($credit['id'], $catalog?->sources[$credit['id']])) {
                continue;
            }
            $script->annotate(Annotation::def('src', (string) ($credit['id'] ?? 'credit-'.($n + 1)), self::scalars($credit, ['id', 'label']), $credit['label'] ?? null));
        }
        foreach ($resources as $id => $resource) {
            if (!isset($catalog?->assets[$id])) {
                $script->annotate($this->resourceDef((string) $id, $resource));
            }
        }
        foreach ($fountain['defs'] ?? [] as $note) {
            $script->annotate($note);
        }
        foreach ($fountain['notes'] ?? [] as $note) {
            $script->annotate($note);
        }

        $sections = [];
        $scene = null;
        foreach ($blocks as $index => $block) {
            if ('section' === ($block['type'] ?? null)) {
                $sections[] = $this->sectionElement($block);
                continue;
            }
            $scene = $script->addScene($this->scene($block, $index));
            foreach ($sections as $section) {
                $section->beforeHeading = true;
                $scene->add($section);
            }
            $sections = [];
            $this->fillScene($scene, $block, $resources);
        }
        if ([] !== $sections) {
            $last = [] === $script->scenes ? $script->addScene(new Scene(0, '')) : $script->scenes[array_key_last($script->scenes)];
            $last->implicit = '' === $last->heading;
            foreach ($sections as $section) {
                $last->add($section);
            }
        }

        return $script;
    }

    /** @param array<string, mixed> $block */
    private function sectionElement(array $block): Element
    {
        $title = (string) ($block['title'] ?? '');
        $section = new Element(0, ElementType::Section, $title, depth: (int) ($block['level'] ?? 1));
        if (isset($block['id']) && $block['id'] !== 'section-'.self::slug($title)) {
            $section->annotate(Annotation::make(['block' => (string) $block['id']]));
        }

        return $section;
    }

    /** @param array<string, mixed> $block */
    private function scene(array $block, int $index): Scene
    {
        $id = isset($block['id']) ? (string) $block['id'] : sprintf('%02d', $index + 1);
        $numbered = 1 === preg_match('/^[\w.\-]+$/u', $id);
        $attributes = [];
        if (($block['type'] ?? $this->blockType) !== $this->blockType) {
            $attributes['type'] = (string) $block['type'];
        }
        if (!$numbered) {
            $attributes['block'] = $id;
        }
        $attributes = [...$attributes, ...($block['direction'] ?? [])];

        $scene = Scene::create((string) ($block['title'] ?? $id), $numbered ? $id : null, $attributes);
        $scene->boneyard = array_values($block['meta']['fountain']['boneyard'] ?? []);

        return $scene;
    }

    /**
     * @param array<string, mixed> $block
     * @param array<string, mixed> $resources
     */
    private function fillScene(Scene $scene, array $block, array $resources): void
    {
        foreach (explode("\n", (string) ($block['summary'] ?? '')) as $synopsis) {
            if ('' !== trim($synopsis)) {
                $scene->add(new Element(0, ElementType::Synopsis, $synopsis));
            }
        }

        $media = [];
        foreach ($block['media'] ?? [] as $item) {
            if (isset($item['ref'])) {
                $media[$item['ref'].(isset($item['fragment']) ? '#'.$item['fragment'] : '')] ??= $item;
            }
        }
        $lines = $block['lines'] ?? null;
        if (null === $lines) {
            // A block with only body: its media, then one narration.
            $lines = [];
            foreach ($media as $ref => $item) {
                $key = (string) $item['ref'];
                $lines[] = ['type' => 'action', 'text' => (string) ($item['label'] ?? $resources[$key]['title'] ?? $resources[$key]['label'] ?? $key), 'media' => [(string) $ref]];
            }
            if ('' !== trim((string) ($block['body'] ?? ''))) {
                $lines[] = ['type' => 'dialogue', 'speaker' => $this->narrator, 'extensions' => $this->narratorExtensions, 'text' => (string) $block['body'], 'cite' => $block['meta']['sources'] ?? []];
            }
        } else {
            $placed = [];
            foreach ($lines as $line) {
                foreach ($line['media'] ?? [] as $ref) {
                    $placed[$ref] = true;
                }
            }
            $unplaced = [];
            foreach ($media as $ref => $item) {
                if (!isset($placed[$ref])) {
                    $unplaced[] = ['type' => 'action', 'text' => (string) ($item['label'] ?? $resources[$item['ref']]['title'] ?? $item['ref']), 'media' => [(string) $ref]];
                }
            }
            $lines = [...$unplaced, ...$lines];
        }

        $quoted = [];
        foreach ($lines as $line) {
            match ($line['type'] ?? 'dialogue') {
                'action' => $this->action($scene, $line, $media, $quoted),
                'transition' => $this->note($scene->add(new Element(0, ElementType::Transition, (string) $line['text'])), ['id' => $line['id'] ?? null, ...($line['direction'] ?? [])], $line['comment'] ?? null),
                default => $this->speech($scene, $line),
            };
        }
    }

    /**
     * @param array<string, mixed>                $line
     * @param array<string, array<string, mixed>> $media
     * @param array<array-key, true>              $quoted
     */
    private function action(Scene $scene, array $line, array $media, array &$quoted): void
    {
        $refs = array_values($line['media'] ?? []);
        $attributes = ['id' => $line['id'] ?? null, 'img' => [] === $refs ? null : $refs];
        $first = $refs[0] ?? null;
        if (null !== $first && !isset($quoted[$first])) {
            $quoted[$first] = true;
            $attributes['quote'] = $media[$first]['quote'] ?? null;
            $attributes['attribution'] = $media[$first]['attribution'] ?? null;
        }
        $element = $scene->add(new Element(0, ElementType::Action, (string) ($line['text'] ?? ''), centered: (bool) ($line['centered'] ?? false)));
        $this->note($element, [...$attributes, ...($line['direction'] ?? [])], $line['comment'] ?? null);
    }

    /** @param array<string, mixed> $line */
    private function speech(Scene $scene, array $line): void
    {
        $speaker = (string) ($line['speaker'] ?? $this->narrator);
        $extensions = array_values($line['extensions'] ?? []);
        $dual = (bool) ($line['dual'] ?? false);
        $opens = !($line['continues'] ?? false);
        if (isset($line['parenthetical'])) {
            $scene->add(new Element(0, ElementType::Parenthetical, '('.$line['parenthetical'].')', $speaker, $extensions, $dual, $opens));
            $opens = false;
        }
        $element = $scene->add(new Element(0, ElementType::Dialogue, (string) ($line['text'] ?? ''), $speaker, $extensions, $dual, $opens));
        $portrait = $line['portrait'] ?? null;
        $this->note($element, [
            'id' => $line['id'] ?? null,
            'cite' => [] === ($line['cite'] ?? []) ? null : array_values($line['cite']),
            'quote' => $line['quote'] ?? null,
            'attribution' => $line['attribution'] ?? null,
            'portrait' => null === $portrait ? null : ($portrait ? 'yes' : 'no'),
            'spoken' => $line['spoken'] ?? null,
            ...($line['direction'] ?? []),
        ], $line['comment'] ?? null);
    }

    /** @param array<string, mixed> $attributes */
    private function note(Element $element, array $attributes, ?string $comment): void
    {
        $attributes = array_filter($attributes, static fn (mixed $v): bool => null !== $v);
        if ([] !== $attributes || null !== $comment) {
            $element->annotate(Annotation::make($attributes, $comment));
        }
    }

    /** @param array<string, mixed> $resource */
    private function resourceDef(string $id, array $resource): Annotation
    {
        $type = (string) ($resource['type'] ?? 'image');
        $kind = self::RESOURCE_KINDS[$type] ?? 'img';
        $attributes = [];
        if ('img' === $kind && 'image' !== $type) {
            $attributes['type'] = $type;
        }
        $legacy = [];
        if (!isset($resource['url']) && isset($resource['image'])) {
            $legacy['url'] = $resource['image'];
        }
        if (!isset($resource['source']) && isset($resource['sourceUrl']) && $resource['sourceUrl'] !== ($resource['url'] ?? $resource['image'] ?? null)) {
            $legacy['source'] = $resource['sourceUrl'];
        }
        $attributes = [...$attributes, ...$legacy, ...self::scalars($resource, ['type', 'title', 'id', ...self::LEGACY_RESOURCE_KEYS])];
        $when = $resource['when'] ?? (isset($resource['year']) ? ['start' => (string) $resource['year'], 'precision' => 'year'] : null);
        if (\is_array($when)) {
            $attributes = [...$attributes, ...self::whenAttributes($when)];
        }

        return Annotation::def($kind, $id, $attributes, $resource['title'] ?? $resource['label'] ?? null);
    }

    /**
     * `{start: "1895", precision: "year"}` → `year=1895`; otherwise `when=START[/END]` with optional
     * `when-label=`, `precision=` and `circa=yes`.
     *
     * @param array<string, mixed> $when
     *
     * @return array<string, string>
     */
    private static function whenAttributes(array $when): array
    {
        $start = (string) ($when['start'] ?? '');
        if (['start', 'precision'] === array_keys($when) && 'year' === $when['precision'] && 1 === preg_match('/^\d{4}$/', $start)) {
            return ['year' => $start];
        }

        return array_filter([
            'when' => $start.(isset($when['end']) ? '/'.$when['end'] : ''),
            'when-label' => $when['label'] ?? null,
            'precision' => $when['precision'] ?? null,
            'circa' => isset($when['circa']) ? ($when['circa'] ? 'yes' : 'no') : null,
        ], static fn (mixed $v): bool => null !== $v && '' !== $v);
    }

    // ---------------------------------------------------------------- Fountain → story.v1

    /**
     * @param array<string, mixed> $base    the previous story: supplies build output and tour structure
     * @param Catalog|null         $catalog the project catalog: resources, cast and credits for every key the
     *                                      script uses come from it, and it wins over inline defs
     *
     * @return array<string, mixed>
     */
    public function toStory(Script $script, array $base = [], ?Catalog $catalog = null): array
    {
        $fountain = [];
        $story = ['schema' => $base['schema'] ?? self::SCHEMA, 'version' => 1];
        $extras = [];
        foreach ($script->titlePage as $key => $value) {
            $field = self::TITLE_PAGE[$key] ?? null;
            if (null !== $field) {
                $story[$field] = $value;
            } elseif ('Vocabulary' !== $key || Vocabulary::LATEST !== $value) {
                $extras[$key] = $value;
            }
        }
        $story['id'] ??= $base['id'] ?? self::slug($script->title());
        $story['title'] ??= $script->title();
        $story = self::order($story, ['schema', 'version', 'id', 'title', 'subtitle', 'dek', 'language', 'status']);
        if ([] !== $extras) {
            $fountain['titlePage'] = $extras;
        }
        if ([] !== $script->boneyard) {
            $fountain['boneyard'] = $script->boneyard;
        }

        $cast = $credits = $resources = [];
        foreach ($script->notes as $note) {
            $annotation = Annotation::parse($note);
            $id = (string) $annotation->id;
            match ($annotation->isDeclaration() ? $annotation->kind : null) {
                'char' => $cast[$id] = self::merge($base['cast'][$id] ?? [], self::fields($annotation->attributes, ['description' => $annotation->text])),
                'src' => $credits[] = self::merge(self::credit($base, $id), ['id' => $id, 'label' => $annotation->text, ...$annotation->attributes]),
                'img', 'mus' => $resources[$id] = self::merge($base['resources'][$id] ?? [], $this->resource($annotation), self::LEGACY_RESOURCE_KEYS),
                default => $fountain[$annotation->isDeclaration() ? 'defs' : 'notes'][] = $note,
            };
        }
        if (null !== $catalog) {
            [$cast, $credits, $resources] = $this->fromCatalog($script, $catalog, $base, $cast, $credits, $resources);
        }
        foreach ($base['resources'] ?? [] as $id => $resource) {
            $resources[$id] ??= $resource;
        }
        if ([] !== $cast) {
            $story['cast'] = $cast;
        }
        if ([] !== $credits) {
            $story['credits'] = array_map(static fn (array $c): array => array_filter($c, static fn (mixed $v): bool => null !== $v), $credits);
        }
        if ([] !== $resources) {
            $story['resources'] = $resources;
        }

        $baseBlocks = [];
        foreach ($base['blocks'] ?? [] as $index => $block) {
            $baseBlocks[(string) ($block['id'] ?? sprintf('%02d', $index + 1))] = $block;
        }
        $story['blocks'] = [];
        foreach ($script->scenes as $scene) {
            $after = [];
            foreach ($scene->elements as $element) {
                if (ElementType::Section !== $element->type) {
                    continue;
                }
                if ($element->beforeHeading) {
                    $story['blocks'][] = $this->sectionBlock($element, $baseBlocks);
                } else {
                    $after[] = $this->sectionBlock($element, $baseBlocks);
                }
            }
            if (!$scene->implicit || [] !== array_filter($scene->elements, static fn (Element $e): bool => ElementType::Section !== $e->type)) {
                $story['blocks'][] = $this->block($scene, $baseBlocks);
            }
            array_push($story['blocks'], ...$after);
        }

        foreach ($base as $key => $value) {
            if (!\in_array($key, ['schema', 'version', 'id', 'title', 'subtitle', 'dek', 'language', 'status', 'cast', 'credits', 'resources', 'blocks', 'meta'], true)) {
                $story[$key] = $value;
            }
        }
        $meta = $base['meta'] ?? [];
        unset($meta['fountain']);
        if ([] !== $fountain) {
            $meta['fountain'] = $fountain;
        }
        if ([] !== $meta) {
            $story['meta'] = $meta;
        }

        return $story;
    }

    /**
     * @param array<string, array<string, mixed>> $baseBlocks
     *
     * @return array<string, mixed>
     */
    private function sectionBlock(Element $element, array $baseBlocks): array
    {
        $id = $element->attributes()['block'] ?? 'section-'.self::slug($element->text);
        $block = ['id' => $id, 'type' => 'section', 'title' => $element->text];
        if ($element->depth > 1) {
            $block['level'] = $element->depth;
        }

        return self::merge($baseBlocks[$id] ?? [], $block, ['id', 'type', 'title', 'level']);
    }

    /**
     * @param array<string, array<string, mixed>> $baseBlocks
     *
     * @return array<string, mixed>
     */
    private function block(Scene $scene, array $baseBlocks): array
    {
        $attributes = $scene->attributes();
        $id = $attributes['block'] ?? $scene->number ?? sprintf('%02d', $scene->sequence);
        $base = $baseBlocks[$id] ?? [];
        $block = ['id' => $id, 'type' => $attributes['type'] ?? $this->blockType];
        if (!$scene->implicit) {
            $block['title'] = $scene->heading;
        }
        unset($attributes['type'], $attributes['block']);

        $synopses = [];
        $lines = [];
        $media = [];
        $paren = null;
        foreach ($scene->elements as $element) {
            $a = $element->annotation();
            $direction = $a->attributes;
            match ($element->type) {
                ElementType::Section => null,
                ElementType::Synopsis => $synopses[] = $element->text,
                ElementType::Parenthetical => $paren = $element,
                ElementType::Transition => $lines[] = self::line(['id' => $a->get('id'), 'type' => 'transition', 'text' => $element->text], array_diff_key($direction, ['id' => true]), $a->text),
                ElementType::Action => $lines[] = $this->actionLine($element, $a, $media),
                ElementType::Dialogue => $lines[] = $this->speechLine($element, $a, $paren),
            };
            if (ElementType::Dialogue === $element->type) {
                $paren = null;
            }
        }
        if ([] !== $synopses) {
            $block['summary'] = implode("\n", $synopses);
        }
        $spoken = array_filter($lines, static fn (array $l): bool => 'dialogue' === $l['type']);
        if ([] !== $spoken) {
            $block['body'] = implode(' ', array_map(fn (array $l): string => $l['speaker'] === $this->narrator ? $l['text'] : '"'.$l['text'].'"', $spoken));
        } elseif (isset($base['body'])) {
            $block['body'] = $base['body'];
        }
        if ([] !== $media) {
            $baseMedia = [];
            foreach ($base['media'] ?? [] as $item) {
                if (isset($item['ref'])) {
                    $baseMedia[(string) $item['ref']] = $item;
                }
            }
            $block['media'] = array_map(static fn (array $item): array => self::merge($baseMedia[$item['ref']] ?? [], $item, ['quote', 'attribution', 'fragment']), array_values($media));
        }
        $block['lines'] = $lines;
        if ([] !== $attributes) {
            $block['direction'] = $attributes;
        }

        foreach ($base as $key => $value) {
            if (!\in_array($key, ['id', 'type', 'title', 'summary', 'body', 'media', 'lines', 'direction', 'meta'], true)) {
                $block[$key] = $value;
            }
        }
        $meta = $base['meta'] ?? [];
        unset($meta['sources'], $meta['fountain']);
        if ([] !== $scene->boneyard) {
            $meta['fountain'] = ['boneyard' => $scene->boneyard];
        }
        if ([] !== $meta) {
            $block['meta'] = $meta;
        }

        return $block;
    }

    /**
     * @param array<string, array<string, mixed>> $media
     *
     * @return array<string, mixed>
     */
    private function actionLine(Element $element, Annotation $a, array &$media): array
    {
        $refs = $a->list('img');
        $first = $refs[0] ?? null;
        foreach ($refs as $ref) {
            $parsed = MediaRef::parse($ref);
            $media[$ref] ??= null === $parsed->fragment ? ['ref' => $parsed->key] : ['ref' => $parsed->key, 'fragment' => $parsed->fragment];
        }
        if (null !== $first) {
            foreach (['quote', 'attribution'] as $key) {
                if ($a->has($key)) {
                    $media[$first][$key] = $a->get($key);
                }
            }
        }
        $line = ['id' => $a->get('id'), 'type' => 'action', 'text' => $element->text, 'centered' => $element->centered ?: null, 'media' => [] === $refs ? null : $refs];
        $direction = $a->attributes;
        unset($direction['id'], $direction['img'], $direction['quote'], $direction['attribution']);

        return self::line($line, $direction, $a->text);
    }

    /** @return array<string, mixed> */
    private function speechLine(Element $element, Annotation $a, ?Element $paren): array
    {
        $direction = [...($paren?->attributes() ?? []), ...$a->attributes];
        $portrait = $a->get('portrait');
        $line = [
            'id' => $a->get('id'),
            'type' => 'dialogue',
            'speaker' => $element->speaker,
            'extensions' => [] === $element->extensions ? null : $element->extensions,
            'dual' => $element->dual ?: null,
            'continues' => ($paren->opensCue ?? $element->opensCue) ? null : true,
            'parenthetical' => null === $paren ? null : (string) preg_replace('/^\((.*)\)$/s', '$1', trim($paren->text)),
            'text' => $element->text,
            'spoken' => $a->get('spoken'),
            'cite' => [] === $element->cites() ? null : $element->cites(),
            'quote' => $a->get('quote'),
            'attribution' => $a->get('attribution'),
            'portrait' => null === $portrait ? null : 'yes' === $portrait,
        ];
        foreach (['id', 'spoken', 'cite', 'quote', 'attribution', 'portrait'] as $key) {
            unset($direction[$key]);
        }

        return self::line($line, $direction, $a->text);
    }

    /**
     * @param array<string, mixed>  $line
     * @param array<string, string> $direction
     *
     * @return array<string, mixed>
     */
    private static function line(array $line, array $direction, ?string $comment): array
    {
        $line['direction'] = [] === $direction ? null : $direction;
        $line['comment'] = $comment;

        return array_filter($line, static fn (mixed $v): bool => null !== $v);
    }

    /**
     * Catalog entries for the keys a script uses: pictures and recordings it references, its speakers (with
     * their portraits) and the sources it cites. Catalog entries replace inline defs of the same key.
     *
     * @param array<string, mixed>                $base
     * @param array<string, array<string, mixed>> $cast
     * @param list<array<string, mixed>>          $credits
     * @param array<string, array<string, mixed>> $resources
     *
     * @return array{array<string, array<string, mixed>>, list<array<string, mixed>>, array<string, array<string, mixed>>}
     */
    private function fromCatalog(Script $script, Catalog $catalog, array $base, array $cast, array $credits, array $resources): array
    {
        $assets = [];
        $cited = [];
        foreach ($script->elements() as $element) {
            $a = $element->annotation();
            foreach ([...$a->list('img'), ...$a->list('audio')] as $ref) {
                $assets[MediaRef::parse($ref)->key] = true;
            }
            foreach ($element->cites() as $id) {
                $cited[$id] = true;
            }
            if (null !== $element->speaker && isset($catalog->characters[$element->speaker])) {
                $character = $catalog->characters[$element->speaker];
                $cast[$element->speaker] = self::merge($base['cast'][$element->speaker] ?? [], $character, array_keys($character));
                if (isset($character['portrait'])) {
                    $assets[MediaRef::parse((string) $character['portrait'])->key] = true;
                }
            }
        }
        foreach ($script->scenes as $scene) {
            foreach ($scene->annotation()->list('audio') as $ref) {
                $assets[MediaRef::parse($ref)->key] = true;
            }
        }
        foreach (array_keys($assets) as $key) {
            if (isset($catalog->assets[$key]) && 'voice' !== ($catalog->assets[$key]['kind'] ?? null)) {
                $resource = Catalog::resourceFromAsset($catalog->assets[$key]);
                $resources[$key] = self::merge($base['resources'][$key] ?? [], $resource, [...array_keys($resource), ...self::LEGACY_RESOURCE_KEYS]);
            }
        }
        $fromCatalog = [];
        foreach ($catalog->sources as $id => $source) {
            if (isset($cited[$id])) {
                $fromCatalog[] = self::merge(self::credit($base, (string) $id), ['id' => (string) $id, ...$source], array_keys($source));
            }
        }
        $inline = array_filter($credits, static fn (array $c): bool => !isset($catalog->sources[$c['id'] ?? '']));

        return [$cast, [...$fromCatalog, ...$inline], $resources];
    }

    /** @return array<string, mixed> */
    private function resource(Annotation $def): array
    {
        $resource = ['type' => 'mus' === $def->kind ? 'music' : ($def->get('type') ?? 'image')];
        if (null !== $def->text) {
            $resource['title'] = $def->text;
        }
        $when = null;
        foreach ($def->attributes as $key => $value) {
            match ($key) {
                'type' => null,
                'year' => $when = ['start' => $value, 'precision' => 'year'],
                'when' => $when = [...($when ?? []), ...self::span($value)],
                'when-label' => $when['label'] = $value,
                'precision' => $when['precision'] = $value,
                'circa' => $when['circa'] = 'yes' === $value,
                default => $resource[$key] = $value,
            };
        }
        if (null !== $when) {
            $resource['when'] = self::order($when, ['start', 'end', 'label', 'precision', 'circa']);
        }

        return $resource;
    }

    /** @return array{start: string, end?: string} */
    private static function span(string $value): array
    {
        $parts = explode('/', $value, 2);

        return isset($parts[1]) ? ['start' => $parts[0], 'end' => $parts[1]] : ['start' => $parts[0]];
    }

    /**
     * @param array<string, mixed> $base
     *
     * @return array<string, mixed>
     */
    private static function credit(array $base, string $id): array
    {
        foreach ($base['credits'] ?? [] as $credit) {
            if (\is_array($credit) && ($credit['id'] ?? null) === $id) {
                return $credit;
            }
        }

        return [];
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Base fields the Fountain side cannot hold survive; fields it holds come from Fountain.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $fields
     * @param list<string>         $alsoOwned base keys replaced even when Fountain leaves them out
     *
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $fields, array $alsoOwned = []): array
    {
        foreach ($base as $key => $value) {
            if (\in_array($key, $alsoOwned, true) || self::representable((string) $key, $value)) {
                unset($base[$key]);
            }
        }

        return [...$fields, ...$base];
    }

    private static function representable(string $key, mixed $value): bool
    {
        return \is_string($value) && 'id' !== $key && 1 === preg_match('/^[a-z][\w-]*$/', $key);
    }

    /**
     * @param array<string, mixed> $entry
     * @param list<string>         $skip
     *
     * @return array<string, string>
     */
    private static function scalars(array $entry, array $skip): array
    {
        $out = [];
        foreach ($entry as $key => $value) {
            if (!\in_array($key, $skip, true) && self::representable((string) $key, $value)) {
                $out[(string) $key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param array<string, string>  $attributes
     * @param array<string, ?string> $extra
     *
     * @return array<string, string>
     */
    private static function fields(array $attributes, array $extra): array
    {
        return array_filter([...$attributes, ...$extra], static fn (?string $v): bool => null !== $v);
    }

    /**
     * @param array<string, mixed> $array
     * @param list<string>         $first
     *
     * @return array<string, mixed>
     */
    private static function order(array $array, array $first): array
    {
        $ordered = [];
        foreach ($first as $key) {
            if (\array_key_exists($key, $array)) {
                $ordered[$key] = $array[$key];
            }
        }

        return $ordered + $array;
    }

    public static function slug(string $text): string
    {
        $text = strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text));

        return trim($text, '-');
    }
}
