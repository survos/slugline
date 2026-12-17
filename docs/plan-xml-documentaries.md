# Historical proposal for documentary XML

**Superseded.** [Lantern](lantern-format.md) is now used for both documentary and fiction scripts. This December 2026 design note describes the earlier prototype, including its hand-written schema. See the [current API](../README.md) for implementation guidance.

## Decision

- **Fiction stays in Fountain.** *Christmas Facing West* and its cut and trailer, and *Last Train*,
  are scenes and dialogue. Fountain is made for those.
- **Documentaries are strict XML**, checked against a RelaxNG schema. *Staying Rural*, *Fort Des
  Moines 1917* and the documentaries after them are written mostly by agents and MCP tools, and only
  sometimes by a person. They need a format that can be read only one way and that reports every
  mistake. They don't need one that forgives a person typing.
- **Text is the source of truth.** The `.xml` or `.fountain` file and the OMC catalog beside it are
  the source. Any database (the SQLite working catalog, a search index) is rebuilt from them. MCP
  tools edit the text: they read it, change it, check it against the schema, and write it back.
- **Everything after the reader is shared.** Both formats are read into the same
  `Survos\Slugline\Script`. The linter, catalog, voice casting and takes, `StoryTimeline`, OTIO, the
  Remotion projector, otio-player and delivery don't change.

```
staying-rural.xml  ──schema check──XmlReader──┐
                                               ├──> Script ──> linter, catalog, voices, timeline, OTIO, render
christmas.fountain ──Parser───────────────────┘
```

## Why XML won

We tested it on 2026-12-11 with *Staying Rural*, written as both Djot and strict XML. The spike
files are in `rph/var/formats/`.

- **Both read back exactly.** All 77 scenes, shots and lines matched slugline's reading of the
  Fountain: ids, pictures, camera moves, focus, headlines, quotes, speakers, text, spoken readings,
  sources, and lower thirds with portraits.
- **Only XML catches mistakes.** We planted five: a misspelled setting, a bad value, a missing
  speaker, an unclosed line, and an unquoted value. The schema rejected every one, each with a line
  number. Djot accepted all five without a word. The last two silently restructured the document: an
  unclosed block swallowed the rest of the script, and a value without quotes turned a spoken line
  into a scene heading.
- **PHP handles all of it** with no pandoc and no parser of our own:
  - `Dom\XMLDocument` and libxml's RelaxNG check;
  - sabre/xml for reading into objects and writing back.

  Djot's PHP library can't write Djot back, so a tool that edits a Djot script couldn't save it
  except as raw text.
- **The size is close.** For scene 3 the XML is 1,218 bytes against Fountain's 1,015, and each shot
  or line fits on one line.

## The format

A trimmed example; the full schema is `resources/schema/slugline-1.rng`.

```xml
<script xmlns="https://survos.com/ns/slugline/1" vocabulary="slugline/1" assets="staying-rural" status="draft">
  <title>Staying rural</title>
  <scene id="03" title="Vinyl honky-tonks">
    <shot id="03a" img="clip-harris" headline="Letter To Editor" quote="Surely in time …">A letter to the editor, October 28, 1965.</shot>
    <line id="03b" speaker="NARRATOR" ext="V.O.">By fall nothing had passed. Edward A. Harris of Huntly wrote to the paper.<cite ref="R2"/></line>
    <line id="03c" speaker="HARRIS" ext="V.O.">Surely in time …<lower-third portrait="yes"><l>Edward A. Harris, Huntly</l><l>Letter to the editor, Oct. 28, 1965</l><l><i>simulated voice</i></l></lower-third></line>
  </scene>
</script>
```

| Part | XML |
|---|---|
| Title page | attributes on `<script>`, plus `<title>`, `<subtitle>` and `<dek>` |
| Production note | `<note><p>…</p></note>` |
| Scene | `<scene id="03" title="…">` |
| Picture or clipping | `<shot id img move focus headline quote attribution>caption</shot>` |
| Spoken line | `<line id speaker ext pace pre>` |
| Reading | `<say as="nineteen forty">1940</say>`, only on the words that change |
| Source | `<cite ref="R16"/><cite ref="R17"/>`, one per source, placed where the claim is |
| Quote in narration | the quotation marks in the text; the clipping's `quote` is what gets highlighted |
| Lower third | `<lower-third portrait="yes"><l>…</l></lower-third>` |
| Planned timing | `dur`, `at`, `pre`, `ovl` and `pace` attributes; measured timing stays a build product |

### Saved formatted

The file is always saved in one canonical layout, so a diff shows exactly what changed:

- Two-space indent. Each scene, shot and line starts on its own line.
- Attributes are always in the same order: `id` first, then the order the schema lists them.
- Text is broken one sentence per line. Inside a line's text, any run of whitespace counts as a
  single space: the reader collapses it, and HTML does the same. Rewording one sentence changes
  one line of the diff.
- Long values that are really text, such as a clipping's headline and quote, are child elements
  (`<headline>`, `<quote>`), not attributes, so they can be broken across lines too.
- One writer, `XmlWriter`, produces this layout. `slugline:format` rewrites a file into it, and
  `slugline:format --check` fails if a file isn't in it. Run the check in a pre-commit hook or in
  CI, and have MCP tools always save through the writer.

### Rendered with XSLT

The research page comes from an XSLT stylesheet, not from PHP code. PHP's `xsl` extension (libxslt,
XSLT 1.0) runs it on the server. The spike stylesheet, `resources/xslt/research-page.xsl`, is
about 100 lines. It renders all of *Staying Rural* in about 2 ms: contents, 28 thumbnails, and
sources numbered by first use, with reused sources keeping their number. The output matches the
PHP spike renderer.

- The stylesheet reads image URLs and source names from a small catalog view
  (`<catalog><image key url/><source key name/></catalog>`) written from the OMC catalog. The script
  itself never holds URLs.
- Load the script and stylesheet with `DOMDocument`. `XSLTProcessor` given PHP 8.4's
  `Dom\XMLDocument` saw none of the namespaced elements and returned an empty page.
- Every app image that renders these pages needs the `xsl` extension (`apt install php-xsl`, or
  `docker-php-ext-install xsl`).
- Render on the server, never in the browser. Chrome removes XSLT on Stable in Chrome 158
  (November 17, 2026), with an opt-out that ends August 2027. Firefox and WebKit plan to follow, so
  `<?xml-stylesheet?>` pages will stop working.

The other things the catalog holds — what `img`, `cite` and `speaker` point to, along with URLs,
credits and rights — stay in the OMC catalog, not in the script.

## Steps

1. **One definition of the vocabulary.** Generate `slugline-1.rng` from `slugline-1.json`, the file
   the Fountain linter already uses, so allowed keys and values are defined once for both formats.
   The schema in `resources/schema/` is written by hand for the spike and covers what *Staying Rural*
   uses.
2. **`XmlReader` → `Script`.** Check the file against the schema, then read it with sabre/xml.
   Lines and lower thirds mix text with elements, so use `Deserializer\mixedContent` for those; the
   default deserializer drops that text. The spike reader is `compare.php`.
3. **`XmlWriter` and `slugline:format`.** Write a `Script` through sabre/xml's `Writer` in the
   saved layout described above. Add `slugline:format [--check]` and
   `slugline:convert staying-rural.fountain --to=xml`. Writing the same script twice must give
   identical bytes.
4. **Round-trip test.** For each documentary: Fountain → `Script` → XML → `Script`, comparing
   `toArray()`. The spike already passes on *Staying Rural*. Its only differences are two pause marks
   that exist only in the spoken text; decide whether `say` should carry pauses.
5. **The linter checks what the schema can't.** Every `img`, `cite` and `speaker` exists in the
   catalog, and ids are unique across the script.
6. **Find scripts by either name.** A `ScriptLocator` returns `data/originals/{id}.xml` or
   `{id}.fountain`. In rph this replaces the hard-coded `.fountain` in `Films`, `WorkIndex`,
   `PreviewReel`, `OmcController`, `ScriptController` and `FilmDelivery`. In slugline-bundle it does
   the same in `Presenter` and the `ScriptProject` glob.
7. **MCP tools edit through the reader and writer.** For example: set a shot's move, rewrite a line,
   add a source. Each tool checks the result against the schema before it writes the file, and the
   schema goes into the tools' descriptions.
8. **Research page.** Render it with `research-page.xsl` through PHP's `xsl` extension, using a
   catalog view written from the OMC catalog. Cache the result by the hash of the script. No pandoc,
   and no rendering code in PHP beyond loading the files and running the transform.
9. **Move *Staying Rural* first.** Build its timeline from the `.xml` and compare it with the one from
   the `.fountain`; they should be identical. Voice takes are keyed by spoken text and voice, so
   nothing gets voiced again, and the draft should still run 6:32. Then *Fort Des Moines 1917*.
10. **Docs.** Point rph's `docs/fountain-annotations.md` at the XML spec for documentaries.

## Done when

- *Staying Rural* builds the same timeline and the same 6:32 render from `staying-rural.xml`.
- The same file renders as its research page.
- An MCP edit with a bad value or a misspelled setting is refused, with the line number.
- `slugline:format --check` passes on every documentary, and a one-sentence edit is a one-line diff.
- The Christmas films build exactly as before.

## What happens to the wikitext work

wiki-bundle's `WikitextRenderer` stays for research pages written in wikitext, such as the
Statehouse pages, including the `[[File:]]` thumbnails added today. Documentary scripts don't use
it.

## Open questions

- **File name:** plain `.xml`, or `.slug.xml` so the type is clear from the name?
- **Music and sound:** the Fountain films use `mus`, `amb` and `sfx` beds and `audio=key#t=…`.
  These need elements, such as `<audio ref start end/>`. *Staying Rural* doesn't use any of them yet.
- **Pauses in readings:** should `say` carry pauses ("steps, into"), or should pauses be their own
  mark?
