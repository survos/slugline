# Lantern: our own story format

Name decided 2026-12-11 (Tac: "Yes, Lantern"). Lantern is one strict XML format for films, slideshows and
linked wiki pages. It is named after the magic lantern show, where slides, a narrator and music told a
story together.

- Files are `*.lantern.xml`, in the namespace `https://survos.com/ns/lantern/1`. The schema is
  `lantern-1.rng`, generated from the PHP classes.
- `vocabulary="slugline/1"` stays. It names the shared vocabulary of keys and values
  (`resources/vocabulary/slugline-1.json`), which the Fountain linter also reads.
- The PHP library stays survos/slugline. It reads and writes both Fountain and Lantern.
- The demo is the repo `~/sites/slugline-xml` (local, no remote): four Lantern files and two catalogs. `build.sh`
  validates them with `xmllint` and renders them with one XSLT stylesheet into linked pages, with a
  sidebar, a contents page for each catalog, and "what links here" on every page.

Status: proposal, 2026-12-11. It follows `plan-xml-documentaries.md` and widens it. Tac wants strict XML
for fiction as well: "our fountain already has too many ad-hoc directives."

The code is in `lib/slugline/src/Lantern` (the classes, which are the schema), `src/Xml` (the Mapper and its
mapping attributes) and the `lantern:*` commands of slugline-bundle. `Lantern::read()`, `write()`,
`validate()` and `schema()` are the entry points. Tests: `tests/Lantern/`.

## Recommendation

1. **One XML format for every script, documentary and fiction alike.** Elements are short, and we name them
   ourselves. Fountain becomes an import format only, through `slugline:convert x.fountain --to=xml`.
2. **The schema is a set of PHP classes.** Mapping attributes (`#[Element]`, `#[Attr]`, `#[Ref]` and the
   rest) say how each class appears in XML. One `Mapper` reads them by reflection and does four jobs:
   - streams a file into typed objects through sabre/xml;
   - writes the objects back in one fixed layout;
   - generates the RelaxNG schema;
   - lists every relation, for the catalog check and the "what links here" index.

   No hand-written schema is needed, and none can drift out of step with the classes.
3. **The format's classes are a document layer of their own (`Survos\Slugline\Doc\*`), not mapping
   attributes added to `Script`, `Scene` and `Element`.** A converter (`DocToScript`) builds the existing
   `Script` from them, so the linter, catalog, voices, `StoryTimeline`, OTIO and render keep working
   unchanged. Consumers move onto the Doc classes one at a time. The reasons:
   - The slugline entities have Fountain's shape. An `Element` holds a type, flat text and a list of
     `[[key=value]]` note strings. Its citations are byte offsets into that text (`noteAnchors`), and it
     learns its attributes by parsing those strings (`Annotation::parse`).
   - The XML format needs typed attributes, inline elements inside text (`<say>`, `<cite>`, `<link>`),
     emotions with levels, and sound cues placed in time order. Adding mapping attributes to `Element`
     would mean either flattening all of that back into note strings, which would drop the typing that is
     the point of the change, or reshaping `Element`, which would break every consumer at once.
4. **Relations are catalog keys, checked against the OMC catalog.** Wikidata ids belong in the OMC entry,
   not in the script.

## What it proves (2026-12-11)

*Staying Rural* (`rph/var/formats/staying-rural.xml`):

```
source passes the generated schema: yes
read 1.1 ms: 15 scenes, 28 shots, 34 lines
write, read, write byte-identical: yes (18550 bytes, 303 lines)
same objects as the source: yes
canonical file passes the schema: yes
catalog: char 7, img 28, location 1, page 10, src 22, voice 7     (rph/data/staying-rural/*.json, OMC)
unresolved relations: 0
```

Checks (`checks.php`). Every planted mistake is refused, with its line number:

```
misspelled attribute   rejected: line 72: Invalid attribute mvoe for element shot
bad value (ext="VO")   rejected: line 24: Invalid attribute ext for element line
missing speaker        rejected: line 0: Element line failed to validate attributes
unclosed line          not well-formed: Opening and ending tag mismatch (line 76)
unquoted value         not well-formed: AttValue: " or ' expected (line 98)
unknown element        rejected: line 76: Did not expect element sfx there
bad move (/medium)     rejected: line 72: Invalid attribute move for element shot
planted relations:     03d: src:R99 is not in the catalog
                       11c: char:LUKES is not in the catalog
rewording one sentence: a one-line diff
what links to char:DAVIS: staying-rural#07d #07c #08d
what links to src:R4:     staying-rural#06b #06d #07b #07d #07e
```

The first three scenes of the *Christmas, Facing West* teaser, converted by hand into the same format
(`samples/christmas-facing-west.xml`):

```
read 0.5 ms: 3 scenes, 9 shots, 5 lines, 11 cues/cards
write, read, write byte-identical: yes;  passes the schema: yes
catalog: amb 26, audio 27, char 7, img 34, location 11, mus 11, sfx 16 … (rph/data/xmas)
unresolved relations: 2    01, 02: mus:theme is not in the catalog
```

The two unresolved relations are a real finding. The xmas catalog keys its music by cue (`theme-in`,
`theme-play`, `theme-drop`), not by piece. In the XML, the piece and the action are separate:
`<mus ref="theme" do="in"/>`. Either the catalog adds `mus:theme`, or the cue keys become the piece.

## A sample

Documentary:

```xml
<scene id="03" title="Vinyl honky-tonks">
  <shot id="03a" img="clip-harris" headline="Letter To Editor" quote="Surely in time lack of zoning will also bring us …" attribution="Rappahannock News, October 28, 1965">
    A letter to the editor, Rappahannock News, October 28, 1965.
    The quote is marked, then lifted out as he speaks.
  </shot>
  <line id="03b" speaker="NARRATOR" ext="V.O.">
    By fall nothing had passed.
    Edward A. Harris of Huntly wrote to the paper.<cite ref="R2"/>
  </line>
  <line id="03c" speaker="HARRIS" ext="V.O.">
    Surely in time lack of zoning will also bring us smudgey smokestacks, foul acrid air, vinyl honky-tonks, cheap signboards and dusty rock quarries.
    <lower-third portrait="yes">
      <l>Edward A. Harris, Huntly</l>
      <l>Letter to the editor, Oct. 28, 1965</l>
      <l><i>simulated voice</i></l>
    </lower-third>
  </line>
  <shot id="03p" img="quarry-1965" move="pan-right/slow">
    The Flint Hill Stone Company quarry pit, November 1965, a week after the letter.
    Rappahannock News.
  </shot>
  <line id="03d" speaker="NARRATOR" ext="V.O.">There was already a quarry near Flint Hill.<cite ref="R2"/></line>
</scene>
```

Fiction. These Fountain lines

```
Jess at her desk at nine at night. …[[id=01b shot=MS(JESS) move=push-in/slow img=office-airshaft amb=office-hvac:in,keyboard:in]]

JESS
(still typing, apologizing)
Mom, I'm sorry. I can't come home for Christmas this year. Work is crazy.[[id=01c to=CAROL emo=worried:2,guilty:1 act=placate]]
```

become:

```xml
<part title="Stage 1: She refuses, then she has to come home">
  <scene id="01" heading="INT. MANHATTAN OFFICE - NIGHT" place="office" at="0:00" dur="9">
    <summary>Jess turns down Christmas; the siren answers for her.</summary>
    <amb ref="office-hvac" do="in"/>
    <amb ref="keyboard" do="in"/>
    <shot id="01b" img="office-airshaft" size="MS" on="JESS" move="push-in/slow">
      Jess at her desk at nine at night.
      Her window faces a brick airshaft lit by someone else's fluorescent light.
    </shot>
    <line id="01c" speaker="JESS" to="CAROL" act="placate">
      <direction>still typing, apologizing</direction>
      <emo worried="2" guilty="1"/>
      Mom, I'm sorry.
      I can't come home for Christmas this year.
      Work is crazy.
    </line>
    <mus ref="theme" do="in" from="sfx:vehicle.siren-approach"/>
    …
```

## The model

| Element | Holds | Fountain today |
|---|---|---|
| `script` | `vocabulary assets story status author drafted`; `title subtitle credit dek note`; parts or scenes | title page |
| `part` | `title`; scenes | `# Section` |
| `scene` | `id title heading place at dur`; `summary`; items in screen order | heading, `#01#`, `= synopsis` |
| `shot` | `id img size on move focus at dur headline quote attribution`; caption or action text | action + `img= shot= move=` |
| `card` | `id kind` (title, lower-third, credits); text | `>TEXT<[[card=…]]` |
| `line` | `id speaker ext to act fx pace pre`; `direction`, `emo`, then the words | cue, parenthetical, dialogue |
| `emo` | one attribute per EmotionML category, level 1–3: `<emo worried="2" guilty="1"/>` | `emo=worried:2,guilty:1` |
| `say` | `<say as="nineteen forty">1940</say>` | `spoken=` / `say=` |
| `cite`, `footnote` | `<cite ref="R4" page="3, col. 2"/>`, `<footnote>…</footnote>`, inline | `[[cite=… page=…]]`, `[[footnote=…]]` |
| `link` | `<link to="location:rappahannock-county">the county</link>` | wikitext `[[…]]` |
| `mus`, `amb`, `sfx` | `ref do from` / `ref do` / `ref fx`, placed between shots and lines where they happen | `mus= amb= sfx= bridge=` |
| `lower-third`, `l`, `i` | as before | `portrait=`, `attribution=` |

Enums and patterns come from `resources/vocabulary/slugline-1.json`: ext, pace, fx, shot sizes, card
kinds, the music and bed actions, the 27 emotions, and the move, focus and id patterns. They are copied by
hand into `Model.php` for now; step 2 below generates them. A value list such as `emo=worried:2,guilty:1`,
`amb=a:in,b:in` or `shot=MS(JESS)`, each a small grammar of its own, becomes typed attributes or separate
elements, so the schema checks each part.

Definitions (`[[def char:JESS …]]`, `def mus:`, `def src:`) leave the script and go into the OMC catalog,
where the reader of *Staying Rural* already looks them up.

## Q1: our own element names, not TEI's

Use our own names. TEI was compared element by element:

| Need | TEI | Ours |
|---|---|---|
| a speech | `<sp who="#harris"><speaker>HARRIS</speaker><p>…</p></sp>` | `<line id speaker>…</line>` |
| written vs spoken | `<choice><orig>1940</orig><reg>nineteen forty</reg></choice>` | `<say as="nineteen forty">1940</say>` |
| stage direction | `<stage type="delivery">…</stage>` | `<direction>…</direction>` |
| sources | `<listBibl><bibl xml:id="R4">…</bibl></listBibl>` + `<ptr target="#R4"/>` | OMC `src:R4` + `<cite ref="R4"/>` |
| image regions | `<facsimile><surface><zone ulx uly lrx lry/>` | `img="key#xywh=percent:…"`, as the vocabulary already allows |

- TEI's speech is three nested elements where ours is one, and `choice/orig/reg` takes three where `say`
  takes one. Every line would be longer and harder to read. The length wasn't measured.
- TEI keeps its sources inside the document. We keep them in the catalog.
- TEI's schema is far too big for an agent to keep in a tool description. Our generated schema has 19
  definitions.
- What we borrow is TEI's ideas: written and spoken readings kept apart, typed stage directions, and
  regions on a facsimile. If a TEI copy is ever wanted, an XSLT can produce one.

## Q2: relations

- **`#[Ref(kind)]` on an attribute** makes it a relation. Its value is a catalog key of that kind:
  - `img` on shot (resolves to img, page or map, from the vocabulary's `catalogKinds`)
  - `speaker`, `to` and `on` → `char`
  - `cite@ref` → `src`
  - `place` → `location`
  - `mus`, `amb` and `sfx` → their own kinds
  - `link@to` and `mus@from` carry their kind in the value (`location:…`, `sfx:…`)
- **The catalog is OMC JSON.** A key is the entry's identifier with scope `slugline`, such as `char:DAVIS`
  or `img:clip-davis`. That is what slugline already writes into `rph/data/*/characters.json` and
  `assets.json`. `Omc::keys()` reads those files directly, with no database involved.
- **Wikidata ids stay on the OMC entry** (`identifierScope: "wikidata"`, as
  `staying-rural/locations.json` already does). The script names the person or place by its catalog key:
  `<link to="location:rappahannock-county">`. That one entry then carries its Wikidata id, its
  portrait, its voice and its rights.
- **"What links here"** comes from `Mapper::refs()`, which returns `[kind, key, element id]` for every
  relation in a file. An index over every script is the inverted map
  `kind:key → [file#id]`. *Staying Rural* has 57 targets and 96 links. The index is rebuilt from the
  files, so a SQLite table or search facet built from it is disposable, like any other build.
- The schema checks the form of a key. `Mapper::unresolved()` checks that it exists, which the linter
  does now for Fountain.

## Q3: the saved layout

The writer owns the layout. The reader treats every run of whitespace in text as a single space and drops
it at the edges. A file therefore has exactly one form, and saving is idempotent: the spike checks
`write(read(write(x))) === write(x)`.

- XML declaration, then a two-space indent. Each element that is not inline (scene, shot, line, cue,
  direction, emo, lower-third) starts its own line.
- **Attributes always come in the order the class declares its properties.** `id` comes first, then
  the relations, then the timing.
- **Mixed text has one sentence per line.** A break goes at the space after `.`, `!` or `?`, after any
  closing quote, and after inline elements such as `<cite>`, so a citation stays with its sentence. A
  capitalized word of up to four letters before the period (`Jr.`, `Mrs.`, `Oct.`, `U.S.`) doesn't end
  a sentence. Text with a single sentence and no block children stays on one line with its tags.
- In text, only `&`, `<` and `>` are escaped, so quotation marks stay readable.
- `slugline:format --check` is just `write(read(file)) === file`. MCP tools save through the writer, so
  rewording one sentence changes one line of the diff (shown above).

Limits found:

- The sentence splitter is a heuristic. "Jed. Hotchkiss" stays whole, but a sentence that ends in a short
  capitalized word, such as "by Tom.", won't break. Either way the file reads the same and stays stable,
  because the layout is a pure function of the content.
- Clipping `headline`, `quote` and `attribution` are still attributes, so those `shot` lines run long. The
  plan suggested child elements; that would mean changing `research-page.xsl` (`@quote`). Worth doing in
  step 3.
- libxml's RelaxNG messages around mixed content can be vague ("Expecting an element link, got
  nothing"). Report the other errors first; they are specific (`Invalid attribute mvoe for element
  shot`). A missing required attribute is reported at line 0.

## Q4: fiction and archival letters

**Fiction:** yes, as Tac decided. The teaser sample covers sections, headings, synopses, shots, cards,
parentheticals, emotions, beds, music bridges and the phone effect, all with typed attributes. Missing
before the whole of *Christmas, Facing West* can convert:

- transitions (`CUT TO:`), as `<cut kind="hard|black|fade|crossfade"/>` from the vocabulary's `cut` key
- dual dialogue
- `stage=` blocking
- `take`, `vol`, `stress` and `end` on lines
- `audio=key#t=…`

Each is an attribute or an empty element taken from the vocabulary, with nothing new to design. A Fountain
importer, Fountain → `Script` → Doc, does the bulk of the conversion.

**An archival letter read over its scan:** this fits with nothing new. Each line of the reading gets a
shot on its region of the page, using the media fragment the vocabulary already defines:

```xml
<shot id="05a" img="harris-letter-p1#xywh=percent:8,22,80,9" move="push-in/slow">Harris's letter, page 1, lines 3–5.</shot>
<line id="05b" speaker="HARRIS" ext="V.O.">I write to you as one who has farmed this county forty years.</line>
```

The `KEY` pattern on `img` needs to allow the `#xywh=` fragment. A highlighted-transcription overlay,
with words lit as they are read, would need `<l>`-level regions; leave that until a film asks for it.

## Steps

1. Done (2026-12-12): the classes are in `src/Lantern` and `src/Xml`, with tests for the round trip,
   the schema, the planted mistakes and the relations. `FountainToLantern` and `OmcToLantern` convert,
   and slugline-bundle has `lantern:convert`, `lantern:format [--check]`, `lantern:check`,
   `lantern:schema` and `lantern:catalog`. Bard writes its plays with `bard:lantern`. All 17 rph
   scripts and all 43 Bard works convert valid and byte-stable.
2. Generate the enums from `slugline-1.json`, or check them against it in a test. Replace the
   hand-written `resources/schema/slugline-1.rng` with the generated one.
3. Write `LanternToFountain` (the other direction), so the renderer and the timeline can read Lantern
   before they are moved over.
4. Convert *Staying Rural* and compare timelines (it should still run 6:32). Then *Fort Des Moines
   1917*, then the Christmas films.
5. Build the links index as a disposable build product, and expose a `what_links_here` MCP tool.
6. Decide the open points:
   - the music catalog keys (`theme` vs `theme-in`)
   - clipping text as attributes or child elements.
