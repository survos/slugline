# Plan: documentaries in wikitext, fiction in Fountain

Status: proposal, 2026-12-11.

## Decision

- **Fiction stays in Fountain.** *Christmas Facing West*, its film cut and trailer, and *Last Train*
  are scenes and dialogue. Fountain is made for those.
- **Documentaries move to wikitext.** *Staying Rural*, *Fort Des Moines 1917* and the research pages
  are mostly narration with sources. Wikitext already has the parts they need: footnotes, named
  footnotes you can reuse, sections, quotations, links to people and thumbnails. Our `[[key=value]]`
  annotations were rebuilding those by hand.
- **Everything after the reader is shared.** Both formats are read into the same
  `Survos\Slugline\Script` (scenes → elements → annotations). The linter, the OMC catalog, voice
  casting and takes, `StoryTimeline`, the OTIO export, the Remotion projector, otio-player and
  delivery all see the same `Script` and don't care which file it came from.

```
staying-rural.wiki  ──WikitextReader──┐
                                       ├──> Script ──> Linter, catalog, voices, StoryTimeline, OTIO, render
christmas.fountain  ──Parser──────────┘
```

The only parts that change are the reader, a writer used for converting, and the code that finds
the script file.

## The wikitext conventions (slugline/1 in wikitext)

These stay within what `Survos\WikiBundle\Service\WikitextRenderer` reads. The film-only pieces
are templates that the renderer leaves out of the research page. The film build reads them.

| Script part | Fountain now | Wikitext |
|---|---|---|
| Title page | `Title:`, `Status:`, `Assets:` … | front matter between `---` lines (YAML), removed before rendering; any sidebar is built from it as data |
| Production note | `/* … */` | `<!-- … -->` |
| Scene | `.Standing room only #02#` | `== Standing room only ==` followed by `{{id\|02}}` |
| Picture | action line + `[[id=02a img=paper-1965 move=… focus=…]]` | `[[File:paper-1965\|thumb\|caption]]` and `{{shot\|02a\|move=…\|focus=…}}` |
| Newspaper clipping | action line + `[[img=clip-1965 headline= quote= attribution=]]` | `[[File:clip-1965\|thumb\|caption]]`, the quote as `<blockquote>`, and `{{shot\|02c}}` |
| Speaker and line | `NARRATOR (V.O.)` / text | `; NARRATOR (V.O.)` / `: text` (a definition list) |
| Line id | `[[id=02b]]` | `{{id\|02b}}` at the start of the line |
| Source | `[[cite=R1]]` | `<ref name="R1"/>`, defined once under `== References ==` |
| Quote in narration | `[[quote="…"]]` | nothing: the quotation marks in the line are the quote |
| Reading | `[[spoken="the whole line again"]]` | `{{say\|1965\|nineteen sixty-five}}` on the words that change |
| Lower third | `[[attribution="A \| B \| _simulated voice_" portrait=yes]]` | `{{lower third\|A\|B\|''simulated voice''\|portrait=yes}}` |
| A person | plain text | `[[Harry F. Byrd]]`, or `[[Sponsor::Thomas B. Stanley\|Governor Stanley]]` for a fact |

Pictures are named by their catalog key, as Fountain names them now. The OMC catalog stays the
only place that holds image URLs, credits and rights. The renderer looks names up through a
`name → URL` map built from the catalog.

Source definitions under `== References ==` are written from the catalog by a command, not by hand
(`slugline:refs`). The page stays readable on its own, and the catalog stays the source of truth.

## Steps

1. **Spec.** Write `lib/slugline/docs/wikitext.md` from the table above, with *Staying Rural* as the
   worked example.
2. **Shared wikitext helpers.** The pandoc runner, the template parameter splitter and the
   named-ref handling are now private to `WikitextRenderer`. Move them into a small class with no
   Symfony dependency, so the slugline library can use them too. Suggested home: `lib/wikitext`, or
   inside slugline if nothing else needs it.
3. **`WikitextReader` → `Script`.** Read the page's structure from pandoc's JSON AST (headings,
   definition lists, figures, block quotes, notes) and the film templates with the shared splitter.
   Named footnotes lose their names in pandoc, so mark them first, as the renderer already does.
   Don't write a new wikitext parser.
4. **`WikitextWriter` and `slugline:convert`.** Write `Script` → wikitext, so existing documentaries
   convert in one step (`slugline:convert staying-rural.fountain --to=wiki`).
5. **Round-trip test.** For each documentary: Fountain → `Script` → wikitext → `Script`, then
   compare `toArray()`. The only allowed differences are the narration `quote=` values, which the
   quotation marks now carry, and identical `spoken=` values (05b's was identical to its text).
6. **Find scripts by either name.** A `ScriptLocator` returns `data/originals/{id}.wiki` or
   `{id}.fountain`. In rph this replaces the hard-coded `.fountain` in `Films`, `WorkIndex`,
   `PreviewReel`, `OmcController`, `ScriptController` (source download) and `FilmDelivery`. In
   slugline-bundle it replaces the same in `Presenter` and the `ScriptProject` glob.
7. **Research page view.** The script page for a documentary is the wikitext rendered by
   `WikitextRenderer`, with thumbnails from the catalog and the film templates shown as small
   production notes. Fiction keeps the screenplay view.
8. **Move *Staying Rural* first.** Convert it, build its timeline from the `.wiki` and compare it
   with the timeline from the `.fountain`. They should be identical. Voice takes are keyed by line
   text and voice, so identical spoken text means nothing is voiced again. Re-render the draft and
   check it's still 6:32. Then move *Fort Des Moines 1917*.
9. **Docs.** Update rph's `docs/fountain-annotations.md` to point documentaries at the wikitext spec.

## Done when

- *Staying Rural* builds the same timeline and the same 6:32 render from `staying-rural.wiki`.
- The same file renders as its research page, with thumbnails, contents and footnotes.
- The Christmas films build exactly as before.
- `.fountain` appears only in the locator and in the Fountain parser.

## Open questions

- **Front matter or a template for the title page?** The proposal is YAML front matter, because the
  renderer forbids infoboxes and the sidebar should be built from data.
- **Can `[[Property::Value]]` facts replace a film template?** That would work for single values,
  such as a reading (`[[Say::nineteen forty|1940]]`). Shots need several settings, so they stay
  templates.
- **Should the renderer show the film templates as production notes**, or leave them out of the
  research page entirely?

## Done already (2026-12-11)

- `wiki-bundle`: `[[File:name|thumb|caption]]` renders as a thumbnail figure, 220 px by default.
  Names come from a `name → URL` map (`render(..., files:)`, `wiki:render --files=map.json`) or a
  `--file-prefix`. `wiki:render --page` writes a complete HTML page with the contents box.
  Uncommitted.
- A scratch conversion of *Staying Rural* is in `rph/var/wiki/`: the full film version
  (`staying-rural.wiki`), the research-page version (`staying-rural.plain.wiki`), its file map, and
  the rendered page (`staying-rural.page.html`).
