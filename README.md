# survos/slugline

Annotated [Fountain](https://fountain.io/syntax/) screenplays: parse, write and lint scripts whose machine-readable direction lives in Fountain notes, `[[key=value "free text"]]`. The library has no framework dependencies. rph (fiction) and rut (documentary) share it, so both read and write the same annotated Fountain.

Fountain is the text form of a [story.v1](https://github.com/tacman/story-contract) document: any Fountain app opens the script, and it hides the notes. `Story\StoryMapper` converts between the two both ways (see [docs/story-v1.md](docs/story-v1.md)). Build output (voice files, timings, clipping boxes) stays in story.v1 and never goes into the script.

```php
use Survos\Slugline\{Parser, Writer, Linter};

$script = (new Parser())->parseFile('desmoines-iowa-state-capitol.fountain');

$script->title();                                    // "Iowa's State Capitol"
$script->declaration('char', 'STONE')->get('voice'); // "stone"
$script->declaration('src', 'C')->text;              // the citation
$line = $script->find('06b');                        // element by its id=
$line->annotation()->list('cite');                   // ['I4', 'S', 'P', 'T']
$script->find('01c')->annotation()->pairs('emo');    // [['worried', '2'], ['guilty', '1']]
$script->scenes[0]->annotation()->float('dur');      // 13.85

$problems = (new Linter())->lint($script, ['voice' => ['narrator', 'stone']]);
$fountain = (new Writer())->write($script);
```

## story.v1

```php
$script = (new StoryMapper())->toScript($story);             // story.v1 array → Script
$story = (new StoryMapper())->toStory($script, $previous);   // Script → story.v1
```

`toStory()` takes everything Fountain does not hold from `$previous`, matching blocks by ID: build output in `block.meta` and tour structure (`geo`, `radius`, `when`, `path`, `queries`, `connections`). The mapping, the story.v1 additions it relies on (`cast`, `block.lines[]`, `credits[].id`, `spoken`, quotes on media refs) and the ways rut's current story.json breaks the schema are in [docs/story-v1.md](docs/story-v1.md), as a proposal for story-contract.

## Assets catalog

One `*.assets.yaml` (or `.json`, format `slugline-assets/1`) per project sits beside its scripts. It holds `assets` (key → `kind` image|page|audio|interview|music|sfx|voice, `source` URL or pointer such as `harvest:`/`loc:`/`voice:`, `label`, `credit`, `rights`, `year`), `characters` (cue → `name`, `role`, `wikidata`, `portrait` asset key, `voice` asset key) and `sources` (ID → `label`, `url`, `license`). Voice assets have `draft` (a VoiceStudio preset) and `final` (the approved voice).

Sound effects (`sfx=`) are kind `sfx`, ambience beds (`amb=`) kind `audio`, and a music cue (`mus=`) kind `music`, with any per-action recordings under `actions`.

Scripts refer to entries by key, with W3C Media Fragments for a part: `img=nit-1868-p3#xywh=percent:3.5,52.7,13,4.3`, `audio=stone-msg#t=1.5,6`. Inline `[[def …]]` stays allowed; the catalog wins. `Catalog::forScript($path)` finds a script's catalog (title page `Assets:`, else `assets.yaml`, else the one `*.assets.yaml`); `MediaRef::parse()` reads fragments; `Linter::lintProject()` lints a catalog with its scripts (unknown keys, unused entries, malformed fragments).

### OMC as the catalog

A project can keep its catalog in MovieLabs OMC instead of a file. Its scripts say `Assets: omc:<work>` (`Catalog::forScript()` returns null for such a pointer; the app resolves it), and each entity a script names carries a second identifier in the `slugline` scope, `kind:id`: `img:office-airshaft`, `sfx:vehicle.siren-approach`, `char:JESS`, `src:loc-1868`. `Omc\OmcCatalog::fromEntities($entities)` (or `fromDirectory()` for exported JSON) builds the `Catalog`: `img`, `page`, `sfx`, `amb`, `audio`, `mus`, `interview` and `voice` become assets with the selected media file, credit, rights and provenance; `mus:<cue>-<action>` becomes that cue's `actions`; `char` becomes characters, `src` sources, and any other kind (`location`, `prop`, `shot`, …) is kept under `entries`. Duplicate and malformed keys go into `$catalog->problems`, which `lintProject()` reports. rph's Christmas, Facing West (`tests/fixtures/omc-xmas`) is the first user.

## Voicing

`Voice\Voicer` makes a recording for every spoken line: in draft mode it synthesizes through a `Synthesizer` (`VoiceStudio`, Kokoro via mlx-audio at `http://127.0.0.1:3900/generate`), cached by a hash of text and preset; in final mode it uses approved takes found by line ID (`DirectoryTakes`). `Voice\Timing` works out scene and quote timings from the audio in use. Timings never go into the script.

## Rendering

[survos/slugline-bundle](../../bu/slugline-bundle) has Twig components that render scripts and catalogs: `<twig:Slugline:Project dir="…" />`.

## Model

| Class | Holds |
| --- | --- |
| `Script` | Title page (keys as written), script-level notes (`def` declarations), boneyard before the first scene, scenes |
| `Scene` | Heading, scene number `#01#` (`number`, its stable ID), heading notes, boneyard, elements |
| `Element` | `ElementType` (action, dialogue, parenthetical, section, synopsis, transition), text, speaker, cue extensions (`V.O.`), `dual`, `opensCue`, `centered`, `beforeHeading`, section `depth`, notes, source `line` |
| `Annotation` | One note: `directive` (`def`), `kind` and `id` (`def img:cs07`), `attributes`, quoted `text`, `stray` tokens |

`Script`, `Scene` and `Element` all have `notes` (raw strings), `annotations()`, `attributes()` (plain notes merged; later notes win) and `annotation()` (the merged attributes as one `Annotation`, for typed reads). `Annotation` reads values as `get()`, `float()`, `list()` (comma lists, ignoring commas inside parentheses such as `TWO(A,B,size=MS)`) and `pairs()` (`name:arg` items). Build notes with `Annotation::make()` and `Annotation::def()`. Building them this way escapes quoted values and keeps notes in canonical order.

## Parsing rules

Slugline reads everything rph's `FountainParser` did:
- Notes never become element text. A note on its own line belongs to the script. A note at the end of a line belongs to that line's element, or to the scene if the line is a heading.
- Scene numbers (`#01#`), forced headings (`.TITLE`), centered text (`>TEXT<`) and boneyard.
- rph's `XXX` stage-direction cue.

Slugline also handles:
- **Boneyard is kept.** A block before the first scene goes on the script; any later block goes on the scene it is in. Notes inside a boneyard are ignored.
- **Cue details:** extensions (`NARRATOR (V.O.)`), dual dialogue (`^`), forced cues (`@McCLANE`) and forced action (`!`).
- **Sections before a heading belong to the next scene.** rph left `# Act Two` at the end of the previous scene. Slugline moves it into the scene it heads and marks it `beforeHeading`.
- **Source line numbers** on scenes, elements and script notes, so lint messages can point to a line.
- **Headingless content:** what comes before the first heading goes in an `implicit` scene, unless it is only sections and synopses.

Not read: lyrics (`~`), page breaks (`===`), emphasis markup, title-page alignment.

## Writer

`Writer::write()` turns a `Script` back into Fountain. Parsing the output gives the same model, which the tests check for both example scripts. The layout is canonical: a blank line between elements, script notes grouped by declaration kind, and a scene's boneyard after its elements. When a line would read as something else, the writer forces it: `!` for action, `@` for a mixed-case cue, `> ` for a transition. Use the builder methods to write a narration from data:

```php
$script = Script::create('The Dome', ['Vocabulary' => 'slugline/1']);
$script->annotate(Annotation::def('char', 'NARRATOR', ['voice' => 'narrator']));
$script->annotate(Annotation::def('img', 'cs01', ['url' => $url, 'credit' => $credit], 'The gilded dome'));
$scene = $script->addScene(Scene::create('THE DOME', '11', ['audio' => $mp3, 'dur' => 13.75]));
$scene->action('The gilded dome of the Iowa State Capitol.', ['id' => '11a', 'img' => 'cs01']);
$scene->dialogue('NARRATOR', 'Twenty-nine kinds of marble.', ['id' => '11b', 'cite' => 'C'], ['V.O.']);
echo (new Writer())->write($script);
```

## Vocabulary `slugline/1`

The vocabulary is data: [`resources/vocabulary/slugline-1.json`](resources/vocabulary/slugline-1.json). Scripts name it on the title page with `Vocabulary: slugline/1`. It replaces `rph-annotations/1` and the draft `rutado-documentary/0`; both stay as aliases, so existing scripts lint without changes. A new version gets a new file (`slugline-2.json`), and `Vocabulary::bundled('slugline/1')` keeps loading the old one.

The performance, picture and sound keys are rph's, unchanged: `emo pace vol pre post ovl end stress act to fx say take shot move card cut sfx amb mus bridge at dur id note`. The emotion list gains `hopeful` and `vulnerable`, which the Christmas script uses. `id` allows a suffix (`02drive-a`). `compile` keeps rph's VRM-expression and OTIO-motion mappings.

Documentary additions:

| Where | Key | Meaning |
| --- | --- | --- |
| `def char:CUE` | `voice=` | Voice ID; in rut, `data/voices/{id}.json` plus its frozen reference recording |
| | `name=` `role=` `wikidata=` `portrait=` `look=`, quoted description | The real person and their portrait (a `def img:` ID or a URL); `look` describes a generated character |
| `def src:ID` | `url=` `license=` `role=`, quoted label (required) | A credit or cited source |
| `def img:ID` | `url=` `source=` `thumb=` `alt=` `credit=` `rights=` `license=` `type=`, `year=` or `when=` `when-label=` `precision=` `circa=`, quoted title | A story.v1 resource, an image unless `type=` says otherwise. Public archival media carries `url=`. Generated media has no URL, and a media manifest maps the ID to a file |
| `def mus:ID` | `kind=score\|diegetic` | A music cue (rph) |
| element | `cite=` | Sources the line rests on: `cite=I4,S`; inline after a sentence with `page=` `quote=`, and `footnote=` (see Citations) |
| element | `quote=` `attribution=` | The exact words quoted and who printed them. A quote is highlighted whole, never word by word |
| element | `portrait=yes` | Show the speaker's portrait during the line |
| element | `spoken=` | What the voice says when it differs from the written line; the line stays the caption |
| element | `img=` | Still ID(s), now references rather than free slugs |
| scene | `type=` `block=` | story.v1 block type (when not `media_text`) and block ID (when it can't be a scene number) |
| scene/element | `audio=` | A catalog audio key with an optional fragment (`stone-msg#t=1.5,6`). A file path or URL is a lint warning: generated narration is found by line ID at build time |
| scene/element | `dur=` | Planned seconds |

## Citations

Scripts cite the way Wikipedia does: a reference goes right after the sentence or quotation it supports, and covers the text back to the previous reference.

```fountain
NARRATOR (V.O.)
It cost $2.9 million.[[cite=C]][[footnote="Project Des Moines also gives close to 375 million dollars, apparently in today's money."]] When the money ran out, the Capitol was still unfinished.[[cite=C page="4"]][[id=09b spoken="…"]]
```

| Inline key | Meaning |
| --- | --- |
| `cite=` | The source key or keys (`src:` in the catalog) |
| `page=` | Where in the source. `3`, `3, col. 2` and `3–5` print as p. 3 and pp. 3–5; anything else (`9:55 PM, Elizabeth Crowley`) prints as written |
| `quote=` | The source's exact words |
| `footnote=` | An explanation, not a citation; lettered a, b, c under Notes. It may carry `cite=` too |

An inline reference has no `id=`. It is not merged into the line's attributes, so its `quote=` is never the line's pull quote. `id=`, `spoken=` and the rest stay in the line's closing note, and a `cite=` there still counts, at the end of that line. Notes are never part of an element's text, so none of this reaches spoken or voiced text. The parser records where each note stood (`Element::$noteAnchors`), `Element::citations()` lists them in order, and the Writer puts inline references back where they were.

`References` numbers sources by first use, and a source cited again keeps its number. `segments()` splits a line's text at its marks for superscripts, and `references()` and `notes()` are the two lists that end the page. The bundle's `Slugline:Script` component renders both, with ↩ links back to each use. A title page with `Citations: required` makes the linter warn about narration after a line's last citation; a lead-in ending in a colon is exempt.

### Sources

A source is a catalog `src:` entry. In OMC it is an Asset (`functionalType` creativeReferenceMaterial) with the identifier `src:<key>` in the `slugline` scope. Its fields go in a customData value with namespace `slugline.source/1`. `Citation::parts()` writes it out by `kind`:

| `kind` | Fields | Renders as |
| --- | --- | --- |
| `news` | `title`, `author`, `publisher`, `place`, `date`, `page`, `url`, `archiveUrl`, `archiveDate` | Author. “Title”. *Publisher (Place)*. Date. p. N. Archived copy of date. |
| `web` | `title`, `author`, `publisher`, `date`, `url`, `accessed`, `archiveUrl`, `archiveDate` | Author. “Title”. *Publisher*. Date. Archived copy. Retrieved date. |
| `chat` | `title`, `author` (participants), `date`; usually no `url` | “Title” (chat). Date. |
| `book` | `title`, `author`, `publisher`, `date`, `url` | Author. *Title*. Publisher, date. |

Dates are ISO (`2026-12-09`, `2026-12`, `1868`) and print as December 9, 2026. The title links to `url`, and `license` prints last. A source without `title` prints its `label`, the whole citation as one string, as rut's newspaper pages do. Cite one message of a chat with `page=`: `[[cite=CHAT page="9:55 PM, Elizabeth Crowley"]]`.

```json
{"entityType": "Asset", "name": "Annville plans its Christmas walk",
 "identifier": [{"identifierScope": "slugline", "identifierValue": "src:LDN-1202"}],
 "assetFC": {"functionalType": "creativeReferenceMaterial"},
 "customData": [{"domain": "slugline", "namespace": "slugline.source/1", "value": {
   "kind": "news", "title": "Annville plans its Christmas walk", "publisher": "Lebanon Daily News", "place": "Lebanon, Pa.",
   "date": "2026-12-02", "url": "https://…", "archiveUrl": "https://web.archive.org/…", "archiveDate": "2026-12-03"}}]}
```

## Lint

`Linter::lint($script, $known)` returns `Problem`s, each with a severity and a line number. It reports:
- unknown directives, keys, declaration kinds and bare tokens;
- invalid values;
- keys out of scope (`audio=` on a line);
- missing required parts of a def;
- duplicate defs and `id`s;
- dialogue speakers with no `def char:` (a warning, and only once the script declares characters). A note token has no spaces, so a cue with spaces is declared with hyphens: `[[def char:PA-VOLUNTEER]]` declares `PA VOLUNTEER` (`Script::cueId()`);
- references to undeclared IDs. With a catalog, every reference (`img=`, `audio=`, `mus=`, `sfx=`, `amb=`, `cite=`) must be in it or declared inline. Without one, it depends on the kind's `refs` policy:
  - `cite=`→`src` and `mus=`→`mus` must be declared in the script;
  - `img=` is checked when the script declares any `def img:`, or when the caller passes known image IDs (rph's media manifest);
  - `voice=` is checked only against IDs the caller passes.

```bash
vendor/bin/slugline-lint --known=voice:data/voices data/scripts/*.fountain
```

It exits 1 if there is any error; warnings alone exit 0.

## Lantern (strict XML)

Lantern is the strict-XML form of the same stories (`.lantern.xml`): scripts, the catalog their relations
point into, and a site manifest. The classes in `src/Lantern` are the schema: `Lantern::read()` streams a file
into them through sabre/xml, `Lantern::write()` writes the one saved layout (so diffs stay small),
`Lantern::validate()` checks the RelaxNG grammar generated from them, and `Lantern::unresolved()` checks the
relations against `CatalogKeys::fromOmc()`. `FountainToLantern` converts annotated Fountain. See
[docs/lantern-format.md](docs/lantern-format.md); slugline-bundle has the `lantern:*` commands.

## Moving rph and rut over

This comes after the package is published and registered on Packagist; neither app uses it yet.
- **rph:**
  - Replace `App\Service\FountainParser` and `App\Model\Parsed*` with `Survos\Slugline\Parser`, `Script`, `Scene` and `Element`. `ParsedScene::$sourceId` becomes `Scene::$number`, and `ParsedScript::$title` becomes `title()`.
  - Replace `FountainAnnotations` with `Annotation` and `Linter`. Vocabulary `compileTargets()` stays as it is.
  - Delete `data/vocabulary/rph-annotations-1.json` and change scripts to `Vocabulary: slugline/1` (optional, because the alias works).
- **rut:**
  - Emit story.json in the proposed form (`cast`, `lines`, `credits[].id`); [tests/fixtures/desmoines/iowa-state-capitol.story.json](tests/fixtures/desmoines/iowa-state-capitol.story.json) shows it.
  - Move images, characters and sources into `desmoines.assets.yaml` and write scripts that use keys only, as in [tests/fixtures/desmoines](tests/fixtures/desmoines).
  - Lint with `--known=voice:data/voices`.
