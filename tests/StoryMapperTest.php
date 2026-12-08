<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Annotation;
use Survos\Slugline\Catalog;
use Survos\Slugline\Linter;
use Survos\Slugline\Parser;
use Survos\Slugline\Script;
use Survos\Slugline\Story\StoryMapper;
use Survos\Slugline\Writer;

final class StoryMapperTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/fixtures/';

    private const string CAPITOL = 'desmoines/iowa-state-capitol.story.json';

    /**
     * The Capitol film in the proposed story.v1 form (cast, lines, credit IDs, cropped pages) survives
     * story → Fountain + catalog → story; the script names assets by key only.
     */
    public function testProposedStoryRoundTripsThroughTheCatalog(): void
    {
        $story = $this->story(self::CAPITOL);
        $catalog = Catalog::load(self::FIXTURES.'desmoines/desmoines.assets.yaml');
        $fountain = (new Writer())->write((new StoryMapper())->toScript($story, $catalog));

        self::assertSame(file_get_contents(self::FIXTURES.'desmoines/iowa-state-capitol.fountain'), $fountain);
        self::assertStringNotContainsString('[[def', $fountain);
        self::assertStringContainsString('img=nit-1868-p3#xywh=percent:3.5,52.7,13,4.3', $fountain);
        self::assertSame(self::sorted($story), self::sorted((new StoryMapper())->toStory((new Parser())->parse($fountain), $story, $catalog)));

        $media = $story['blocks'][5]['media'][0];
        self::assertSame(['ref' => 'nit-1868-p3', 'fragment' => 'xywh=percent:3.5,52.7,13,4.3'], array_intersect_key($media, ['ref' => 1, 'fragment' => 1]));
    }

    /** Without a catalog, the same story writes its assets as inline defs and still round-trips exactly. */
    public function testProposedStoryRoundTripsWithInlineDefs(): void
    {
        $story = $this->story(self::CAPITOL);
        $fountain = $this->fountain($story);

        self::assertStringContainsString('[[def img:nit-1868-p3 type=page url=', $fountain);
        self::assertSame(self::sorted($story), self::sorted((new StoryMapper())->toStory((new Parser())->parse($fountain), $story)));
    }

    public function testTheCatalogWinsOverInlineDefs(): void
    {
        $story = $this->story(self::CAPITOL);
        $catalog = Catalog::load(self::FIXTURES.'desmoines/desmoines.assets.yaml');
        $script = (new Parser())->parse(str_replace('Vocabulary: slugline/1', "Vocabulary: slugline/1\n\n[[def img:cs07 url=https://example.org/old.jpg \"Old caption\"]]", $this->fountain($story)));
        $script->notes = array_values(array_filter($script->notes, static fn (string $n): bool => !str_starts_with($n, 'def img:cs07 url=https://www.')));

        $converted = (new StoryMapper())->toStory($script, [], $catalog);
        self::assertSame('West side of the Iowa State Capitol, with its fountain', $converted['resources']['cs07']['title']);
        self::assertStringContainsString('cs07 is also in the catalog, which wins', implode("\n", array_map('strval', (new Linter())->lint($script, [], $catalog))));
    }

    public function testFountainNeverHoldsBuildOutput(): void
    {
        $story = $this->story(self::CAPITOL);
        $fountain = $this->fountain($story);

        foreach (['.mp3', 'headlineAt', 'pullAt', '13.85', 'omnivoice'] as $build) {
            self::assertStringNotContainsString($build, $fountain);
        }

        // Without the previous story, the result is the authored story: no block or story meta.
        $authored = (new StoryMapper())->toStory((new Parser())->parse($fountain));
        $expected = $story;
        unset($expected['meta']);
        foreach ($expected['blocks'] as $i => $block) {
            unset($expected['blocks'][$i]['meta']);
        }
        self::assertSame(self::sorted($expected), self::sorted($authored));
    }

    public function testProposedStoryLintsClean(): void
    {
        $script = (new Parser())->parse($this->fountain($this->story(self::CAPITOL)));

        self::assertSame([], array_map('strval', (new Linter())->lint($script, ['voice' => ['narrator', 'stone']])));
        $stone = $script->find('06c');
        self::assertSame('STONE', $stone?->speaker);
        self::assertSame('stone-portrait', $script->declaration('char', 'STONE')?->get('portrait'));
    }

    /** rut's current story.json: blocks with only body, no IDs or types, legacy resource keys, credits without IDs. */
    public function testCurrentRutStoryIsNormalized(): void
    {
        $legacy = $this->story('desmoines-iowa-state-capitol.story.json');
        $mapper = new StoryMapper();
        $story = $mapper->toStory((new Parser())->parse($this->fountain($legacy)), $legacy);

        foreach ($story['blocks'] as $i => $block) {
            $before = $legacy['blocks'][$i];
            self::assertSame(sprintf('%02d', $i + 1), $block['id']);
            self::assertSame('media_text', $block['type']);
            self::assertSame($before['body'], $block['body'], 'Body is unchanged.');
            self::assertSame($before['meta']['voice'], $block['meta']['voice'], 'Build output is carried from the base.');
            self::assertSame($before['meta']['clipping'] ?? null, $block['meta']['clipping'] ?? null);
            self::assertArrayNotHasKey('sources', $block['meta']);
            self::assertSame($before['meta']['sources'], $block['lines'][1]['cite'], 'Block sources become the narration line\'s cite.');
            self::assertSame([['ref' => $before['media'][0]['ref']]], $block['media']);
        }

        $dome = $story['resources']['cs07'];
        self::assertSame('image', $dome['type']);
        self::assertSame('West side of the Iowa State Capitol, with its fountain', $dome['title']);
        self::assertSame(['start' => '1895', 'precision' => 'year'], $dome['when']);
        self::assertArrayNotHasKey('image', $dome);
        self::assertSame('credit-1', $story['credits'][0]['id']);
        self::assertSame($legacy['meta'], $story['meta']);

        // A second pass changes nothing.
        $again = $mapper->toStory((new Parser())->parse($this->fountain($story)), $story);
        self::assertSame(self::sorted($story), self::sorted($again));

        // The credits have no IDs, so the cites cannot resolve: story.v1 gap 3.
        $errors = (new Linter())->errors((new Parser())->parse($this->fountain($legacy)));
        self::assertNotEmpty($errors);
        self::assertStringContainsString('cite=C refers to src:C', (string) $errors[0]);
    }

    /** rph's fiction script survives Fountain → story → Fountain: every element, annotation and boneyard. */
    public function testFictionRoundTripsThroughStory(): void
    {
        $mapper = new StoryMapper();
        $script = (new Parser())->parseFile(self::FIXTURES.'christmas-facing-west-film.fountain');
        $story = $mapper->toStory($script);
        $again = (new Parser())->parse((new Writer())->write($mapper->toScript($story)));

        self::assertSame(self::semantic($script), self::semantic($again));
        self::assertSame($story, $mapper->toStory($again));

        self::assertSame('christmas-facing-west', $story['id']);
        self::assertSame(['type' => 'section', 'title' => "Act One: She can't come home, then she has to"], array_intersect_key($story['blocks'][0], ['type' => 1, 'title' => 1]));
        self::assertSame(['type' => 'music', 'title' => 'Original piano motif, five rising notes. Only four play until the end.', 'kind' => 'score'], $story['resources']['theme']);
        $line = $story['blocks'][1]['lines'][2];
        self::assertSame(['id' => '01c', 'type' => 'dialogue', 'speaker' => 'JESS', 'parenthetical' => 'still typing, apologizing', 'text' => "Mom, I'm sorry. I can't come home for Christmas this year. Work is crazy.", 'direction' => ['to' => 'CAROL', 'emo' => 'worried:2,guilty:1', 'act' => 'placate']], $line);
        self::assertSame(['at' => '0:00', 'dur' => '21.7'], $story['blocks'][1]['direction']);
        self::assertStringStartsWith('DIRECTOR', $story['blocks'][1]['meta']['fountain']['boneyard'][0]);
        self::assertSame('rph-annotations/1', $story['meta']['fountain']['titlePage']['Vocabulary']);
    }

    public function testTourStructureStaysInTheStory(): void
    {
        $story = [
            'version' => 1, 'id' => 'tour', 'title' => 'Tour',
            'path' => ['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]],
            'blocks' => [['id' => 'block:stop-1', 'type' => 'stop', 'title' => 'First stop', 'body' => 'Here.', 'geo' => ['type' => 'Point', 'coordinates' => [-93.6, 41.6]], 'radius' => 40, 'tags' => ['capitol']]],
        ];
        $fountain = $this->fountain($story);

        self::assertStringContainsString('.First stop[[type=stop block=block:stop-1]]', $fountain);
        self::assertStringNotContainsString('-93.6', $fountain);

        $back = (new StoryMapper())->toStory((new Parser())->parse($fountain), $story);
        self::assertSame($story['path'], $back['path']);
        self::assertSame('block:stop-1', $back['blocks'][0]['id']);
        self::assertSame(40, $back['blocks'][0]['radius']);
        self::assertSame($story['blocks'][0]['geo'], $back['blocks'][0]['geo']);
        self::assertSame('Here.', $back['blocks'][0]['body']);
    }

    /** @return array<string, mixed> */
    private function story(string $file): array
    {
        return json_decode((string) file_get_contents(self::FIXTURES.$file), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $story */
    private function fountain(array $story): string
    {
        return (new Writer())->write((new StoryMapper())->toScript($story));
    }

    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /** @return array<string, mixed> the script with each note read as attributes, so key order does not matter */
    private static function semantic(Script $script): array
    {
        $scenes = [];
        foreach ($script->scenes as $scene) {
            $elements = [];
            foreach ($scene->elements as $e) {
                $elements[] = [$e->type->value, $e->text, $e->speaker, $e->extensions, $e->opensCue, $e->centered, $e->beforeHeading, self::sorted($e->attributes()), $e->annotation()->text];
            }
            $scenes[] = [$scene->heading, $scene->number, self::sorted($scene->attributes()), $scene->boneyard, $elements];
        }

        return [$script->titlePage, array_map(static fn (string $n): string => (string) Annotation::parse($n), $script->notes), $script->boneyard, $scenes];
    }
}
