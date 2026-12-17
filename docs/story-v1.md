# Fountain and story.v1

> Legacy compatibility reference. Fountain authoring is deprecated in Bardado and Scriptado. See the [Lantern workflow](../README.md).

**Status:** proposal for Tac. Nothing here changes [story-contract](https://github.com/tacman/story-contract) yet. Every field proposed below is allowed today, because story.v1 has `additionalProperties: true` on the story, block, credit and ref objects. The proposal is to document these fields and add them to the schema, so readers can rely on them.

`Survos\Slugline\Story\StoryMapper` converts both ways:

```php
$script = (new StoryMapper())->toScript($story);         // story.v1 array → Script
$fountain = (new Writer())->write($script);

$story = (new StoryMapper())->toStory($script, $previous); // Script → story.v1; $previous supplies build output
```

## The relationship

| | story.v1 | Fountain |
| --- | --- | --- |
| Role | The contract and the machine form. docent, exhibit and the players read it | The text form people read and edit |
| Holds | Everything | Everything authored for the film |
| Never holds | — | Build output and tour structure (below) |

Fountain → story → Fountain and story → Fountain → story are both lossless for what Fountain holds. The tests check this with the Capitol film and rph's Christmas script. `toStory($script, $previous)` takes everything Fountain does not hold from the previous story and matches blocks by ID.

**Not in Fountain, by design:**
- **Build output:**
  - `block.meta.voice`: audio file, seconds, model, parts, word times;
  - `block.meta.clipping`: page size, boxes, `headlineAt`, `pullAt`, speaker times.
- **Tour and catalog structure:** `geo`, `radius`, `when` on blocks, `tags`, `layout`, `query`, and at story level `path`, `bookmarks`, `queries`, `connections`, `projections`.

  Fountain is a screenplay. Coordinates and saved queries are not something an editor should meet in it. If a tour author later wants to place stops in the text, `geo=` and `radius=` would be easy keys to add.

**Pushback on the proposed relationship:**
- rut's current `.fountain` breaks the build-output rule: `audio=` and the measured `dur=` on every scene are build output. slugline/1 now marks `audio=` as deprecated (a lint warning). `dur=` stays, because in rph it is a *planned* duration, which is authored.
- "Highlight the whole quote at once" is a player rule, not per-clipping data. Only `quote` and `attribution` are authored. The highlight behavior belongs in docent's player.
- `spoken` must be stored, not worked out at synthesis. All 11 Capitol segments differ from their captions, and not only in numbers. Stop 01 adds "every round of", and stop 06 changes punctuation for the ear. That is editorial work.

## The assets catalog

Resources, cast and keyed credits now live in the project's assets catalog (`*.assets.yaml`, see the README), not in each script. `toStory($script, $previous, $catalog)` writes the catalog entries a script uses into `resources`, `cast` and `credits`. `toScript($story, $catalog)` leaves out the defs that the catalog already holds. `Catalog::fromStory()` builds a catalog from an existing story.

- A ref with a media fragment keeps it: `media: [{ref: "nit-1868-p3", fragment: "xywh=percent:3.5,52.7,13,4.3", quote, attribution}]`. Proposed: `ref.fragment`.
- A source that is not a URL (`harvest:…`, `loc:…`, `voice:…`) goes in `resource.pointer`. Proposed: `resource.pointer`.
- Generated narration is not a resource. A line's recording is found by its line ID at build time. Draft or final voicing and the timings worked out from the audio are build output, in `block.meta.voice`.

## Mapping

| story.v1 | Fountain |
| --- | --- |
| `title`, `subtitle`, `dek`, `status`, `language` | Title page `Title:`, `Subtitle:`, `Dek:`, `Status:`, `Language:` |
| `id` | `Story:`, written only when it differs from the slug of the title |
| other title-page keys (`Author:`, `Credit:`, `Draft date:`…) | `meta.fountain.titlePage` |
| `cast.CUE {name, role, wikidata, voice, portrait, look…}`, `description` | `[[def char:CUE name= role= wikidata= voice= portrait= "description"]]` |
| `credits[] {id, label, url, role, license}` | `[[def src:ID url= role= license= "label"]]` |
| `resources.ID {type, title, url, credit, rights, when…}` | `[[def img:ID url= credit= rights= year= "title"]]`. Music is `def mus:`, other types `def img:ID type=video` |
| `resource.when {start: "1895", precision: "year"}` | `year=1895`; any other shape `when=START/END when-label= precision= circa=` |
| `blocks[]` of type `section` | A Fountain section `# Title`. Its ID is `section-<slug>`, or `[[block=ID]]` |
| other `blocks[]` | A scene. The heading is the block's `title`, kept as written (not uppercased) |
| `block.id` | Scene number `#01#`. IDs a scene number can't hold (`block:stop-1`) go in `[[block=…]]` |
| `block.type` | `[[type=…]]` on the heading when it is not `media_text` |
| `block.summary` | Synopsis `= …` |
| `block.direction {key: value}` | The heading's other notes (`at=`, `dur=`) |
| `block.lines[]` type `action` | An action paragraph; `media: [ref]` is `img=`. `centered` is `>TEXT<` |
| `block.media[] {ref, quote, attribution}` | `img=`, `quote=`, `attribution=` on the action line that places the image |
| `block.lines[]` type `dialogue` | Cue (`speaker`, `extensions`, `dual`), `parenthetical`, text. Notes hold `id`, `cite`, `quote`, `attribution`, `portrait`, `spoken`, then `direction` |
| `block.lines[]` type `transition` | A transition |
| `block.body` | Derived when there are dialogue lines: narrator lines as written, other speakers in quotation marks. This reproduces rut's current `body` exactly for all 11 Capitol blocks |
| A block with only `body` (current rut) | Its media as action lines, then one `NARRATOR (V.O.)` line, with `cite=` from `meta.sources` |
| `meta.fountain.boneyard`, `block.meta.fountain.boneyard` | Boneyard `/* */` before the first scene, and in each scene |

## Proposed story.v1 additions

All of these are additive, and v1 documents stay valid.

1. **`cast`** (gap 1): `{CUE: {name?, role?, wikidata?, voice?, portrait?, description?, look?}}`.
   - The key is the Fountain cue (`STONE`, `NARRATOR`), so speakers round-trip without guessing at case. Christmas has both `PA-VOLUNTEER` and `PA VOLUNTEER`.
   - `voice` is a character ID (rut `data/voices/{id}.json`).
   - `portrait` is a resource ID, so its credit and rights live with the image (`stone-portrait`). rut's `speakers.stone.portrait {source, credit, rights}` becomes `resources.stone-portrait`.
2. **`block.lines[]`** (gap 2): the block's ordered script.
   ```json
   {"id": "06c", "type": "dialogue", "speaker": "STONE", "extensions": ["V.O."],
    "text": "In my judgment every year's delay…", "attribution": "Gov. William M. Stone, January 14, 1868", "portrait": true}
   ```
   - `type` is one of `action`, `dialogue`, `transition`.
   - Dialogue fields: `speaker`, `extensions`, `dual`, `continues`, `parenthetical`, `text`, `spoken`, `cite[]`, `quote`, `attribution`, `portrait`.
   - Action fields: `media[]` and `centered`.
   - Any line may have `id`, `direction {key: value}` and `comment`.
   - `body` stays, derived, for readers that only want prose.
3. **`credits[].id`** (gap 3): cited sources need IDs.
   - `lines[].cite` refers to them. It replaces `block.meta.sources`, which is authored and doesn't belong in `meta`.
   - rut's credits are already in the same order as its source IDs (C, T, I1…), so adding `id` is a one-line change.
4. **`lines[].spoken`** (gap 4): stored, present only when it differs from `text`.
5. **`block.media[].quote`, `.attribution`** (gap 5): the authored clipping direction lives on the ref to the clipping image. `meta.clipping` keeps only build output. rut can keep writing `meta.clipping.quote` for docent until docent reads the ref.
6. **`block.summary`** and **`block.direction`**:
   - `summary` is what a beat is for (Fountain synopsis).
   - `direction` holds film direction in the shared annotation vocabulary (`shot`, `move`, `sfx`, `mus`, `emo`…). The vocabulary is `slugline/1`, [resources/vocabulary/slugline-1.json](../resources/vocabulary/slugline-1.json).
   - These let rph's fiction live in story.v1 too.
7. **`meta.fountain`**: Fountain-only text (boneyard, extra title-page keys, notes that aren't declarations). It is kept so the Fountain round trip is exact.

Schema sketch, to add under `$defs`, with `cast` at the top level and `lines`, `summary`, `direction` on `block`:

```json
"castMember": {"type": "object", "additionalProperties": true, "properties": {
  "name": {"type": "string"}, "role": {"type": "string"}, "wikidata": {"type": "string", "pattern": "^Q\\d+$"},
  "voice": {"type": "string"}, "portrait": {"type": "string", "description": "Resource ID or URL"},
  "description": {"type": "string"}, "look": {"type": "string"}}},
"line": {"type": "object", "required": ["type", "text"], "additionalProperties": true, "properties": {
  "id": {"type": "string"}, "type": {"enum": ["action", "dialogue", "transition"]},
  "speaker": {"type": "string"}, "extensions": {"type": "array", "items": {"type": "string"}},
  "dual": {"type": "boolean"}, "continues": {"type": "boolean"}, "parenthetical": {"type": "string"},
  "text": {"type": "string"}, "spoken": {"type": "string"},
  "cite": {"type": "array", "items": {"type": "string"}}, "quote": {"type": "string"},
  "attribution": {"type": "string"}, "portrait": {"type": "boolean"},
  "media": {"type": "array", "items": {"type": "string"}}, "centered": {"type": "boolean"},
  "direction": {"type": "object", "additionalProperties": {"type": "string"}}, "comment": {"type": "string"}}}
```

`credit` gets `"id": {"type": "string"}` and `"license": {"type": "string"}`. `ref` gets `"quote"` and `"attribution"`.

## rut's story.json today is not valid story.v1

These are separate from the proposal:
- **Blocks have no `id` or `type`,** and the schema requires both. `toStory()` writes `01`…`11` and `media_text`.
- **Resources use `label`, `image`, `sourceUrl`, `year`.** The schema has `title`, `url`, `source`, `when`, and `type` is required. `toStory()` writes the schema keys.
  - **Coordinated change:** docent's `StoryTimeline` reads `resources[ref]['image']` and `['year']`. It should fall back to `url` and `when.start` before rut switches to this writer.
- **`credits[].label` carries the license in parentheses** ("… (CC BY-NC)"). With `license` as its own field, the label can drop it.

## Test cases

In `tests/StoryMapperTest.php`:
- `desmoines-iowa-state-capitol.story-lines.json` (the proposed form, generated once from rut's `data/narrations/desmoines-iowa-state-capitol.json` and its current story.json):
  - story → Fountain → story is exact;
  - Fountain output equals `desmoines-iowa-state-capitol.from-story.fountain`, the reference for rut's writer;
  - lint is clean;
  - the Fountain contains no build output.
- `desmoines-iowa-state-capitol.story.json` (rut's current output):
  - normalizes as described above;
  - build output is carried from the previous story;
  - a second pass changes nothing.
- `christmas-facing-west-film.fountain`: Fountain → story → Fountain keeps every element, annotation and boneyard.
- A tour block with `geo`, `radius` and a non-numeric ID keeps its tour data through the round trip.
