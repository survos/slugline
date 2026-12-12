<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Annotation;
use Survos\Slugline\Element;
use Survos\Slugline\ElementType;
use Survos\Slugline\Parser;
use Survos\Slugline\Script as FountainScript;

/**
 * Annotated Fountain to Lantern. Everything Lantern has no place for is reported in the Conversion, never
 * dropped silently: [[def …]] declarations (they belong in the catalog), boneyard before the first scene,
 * extensions outside the vocabulary, unknown title-page keys.
 */
final class FountainToLantern
{
    public function convertString(string $fountain, string $assets): Conversion
    {
        return $this->convert((new Parser())->parse($fountain), $assets);
    }

    public function convert(FountainScript $src, string $assets): Conversion
    {
        $report = new Conversion();

        $letters = fn (int $i): string => $i < 26 ? chr(97 + $i) : chr(97 + intdiv($i, 26) - 1).chr(97 + $i % 26);
        $enum = function (string $class, ?string $v, string $what, string $at) use ($report) {
            if (null === $v || '' === $v) {
                return null;
            }
            $e = $class::tryFrom($v);
            if (null === $e) {
                $report->add("$what \"$v\" is not in the vocabulary", $at);
            }

            return $e;
        };
        $plain = fn (?string $s) => null === $s ? null : trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['_', '*'], '', $s))));

        // a draft date as precise as it is written: 2026-11-23, November 2019 -> 2019-11, 2019
        $drafted = null;
        if ($dd = $src->meta('draft date')) {
            foreach (['Y-m-d' => 'Y-m-d', 'F j, Y' => 'Y-m-d', 'M j, Y' => 'Y-m-d', 'n/j/Y' => 'Y-m-d', 'F jS, Y' => 'Y-m-d', 'F Y' => 'Y-m', 'M Y' => 'Y-m', 'Y' => 'Y'] as $fmt => $outFmt) {
                $d = \DateTimeImmutable::createFromFormat('!'.$fmt, trim($dd));
                if ($d && $d->format($fmt) === trim($dd)) {
                    $drafted = $d->format($outFmt);
                    break;
                }
            }
            if (null === $drafted) {
                $report->add('draft date "'.$dd.'" is not a date', 'title page');
            }
        }
        $notes = $src->meta('notes');
        $script = self::make(Script::class, [
            'vocabulary' => $src->meta('vocabulary') ?? 'slugline/1',
            'assets' => $src->meta('assets') ?? $assets,
            'story' => $src->meta('story'),
            'status' => Status::tryFrom(strtolower((string) $src->meta('status'))) ?? Status::Draft,
            'author' => $plain($src->meta('author') ?? $src->meta('authors') ?? $src->meta('written by')),
            'drafted' => $drafted,
            'poster' => $src->meta('poster'),
            'title' => $plain($src->title()),
            'subtitle' => $plain($src->meta('subtitle')),
            'credit' => $plain($src->meta('credit')),
            'dek' => $plain($src->meta('dek')),
            'source' => $plain($src->meta('source')),
            'license' => $plain($src->meta('license') ?? $src->meta('copyright')),
            'contact' => $plain($src->meta('contact')),
            'format' => $plain($src->meta('format')),
            'look' => $plain($src->meta('look')),
            'note' => null === $notes ? null : self::make(Note::class, ['paras' => array_map(fn ($p) => self::make(Para::class, ['content' => [trim($p)]]), array_values(array_filter(preg_split('/\n\s*\n/', $notes), fn ($p) => '' !== trim($p))))]),
            'body' => [],
        ]);
        $mapped = ['title', 'credit', 'author', 'authors', 'written by', 'draft date', 'vocabulary', 'assets', 'story', 'status', 'poster', 'subtitle', 'dek', 'source', 'license', 'copyright', 'contact', 'format', 'look', 'notes'];
        foreach ($src->titlePage as $k => $v) {
            if (!in_array(strtolower((string) $k), $mapped, true)) {
                $report->add("title-page key \"$k\"", 'title page');
            }
        }
        if ($src->meta('license') && $src->meta('copyright')) {
            $report->add('both License and Copyright (kept License)', 'title page');
        }
        if ($src->meta('status') && !Status::tryFrom(strtolower($src->meta('status')))) {
            $report->add('status "'.$src->meta('status').'"', 'title page');
        }
        foreach ($src->declarations() as $kind => $defs) {
            foreach ($defs as $id => $d) {
                $report->add("[[def $kind:…]] (belongs in the catalog)", "$kind:$id");
            }
        }
        if ($src->boneyard) {
            $report->add('boneyard /* */ before the first scene (no scene to keep it in)', 'script');
        }

        $part = null;
        $n = 0;
        foreach ($src->scenes as $scene) {
            ++$n;
            $sid = $scene->number ?? sprintf('%02d', $n);
            if (!preg_match('/^'.Pattern::ID.'$/', $sid)) {
                $report->add("scene number \"$sid\" doesn't fit the id pattern", $sid);
            }
            $sa = $scene->annotation();
            $doc = self::make(Scene::class, [
                'id' => $sid,
                'heading' => '' === trim($scene->heading) ? null : $scene->heading,
                'at' => $sa->get('at'),
                'dur' => $sa->float('dur'),
                'place' => $sa->get('place') ?? $sa->get('location'),
                'items' => [],
            ]);
            foreach ($scene->boneyard as $b) {
                $doc->items[] = self::make(Remark::class, ['kind' => RemarkKind::Boneyard, 'text' => trim($b)]);
            }
            $i = 0;
            $nextId = function (?string $id) use (&$i, $sid, $letters): string { return $id ?? $sid.$letters($i++); };
            $direction = null;
            foreach ($scene->elements as $el) {
                $a = $el->annotation();
                $at = $el->id() ?? "$sid line {$el->line}";
                $remarks = [];
                foreach ($el->annotations() as $note) {
                    if (null !== $note->text && null === $note->kind && [] === $note->attributes) {
                        $remarks[] = self::make(Remark::class, ['kind' => RemarkKind::Note, 'text' => $note->text]);
                    }
                }
                switch ($el->type) {
                    case ElementType::Section:
                        if ($el->depth > 1) {
                            $report->add('section deeper than one #', $at);
                            break;
                        }
                        $part = self::make(Part::class, ['title' => $el->text, 'scenes' => []]);
                        $script->body[] = $part;
                        break;
                    case ElementType::Synopsis:
                        if (null === $doc->summary) {
                            $doc->summary = $el->text;
                        } else {
                            $report->add('second synopsis in a scene', $at);
                        }
                        break;
                    case ElementType::Transition:
                        $doc->items[] = self::make(Transition::class, ['cut' => self::cut($el->text), 'text' => $el->text]);
                        break;
                    case ElementType::Parenthetical:
                        $direction = trim($el->text, '() ');
                        break;
                    case ElementType::Action:
                        $fx = $enum(Fx::class, $a->get('fx'), 'fx', $at);
                        array_push($doc->items, ...self::cues($a, $report, $at, $fx), ...$remarks);
                        $framing = $size = $on = $from = $to = $props = null;
                        if ($shot = $a->get('shot')) {
                            preg_match('/^([A-Z]+)(?:\(([^)]*)\))?$/', $shot, $mm);
                            $head = $mm[1] ?? $shot;
                            $framing = Framing::tryFrom($head);
                            $size = $framing ? null : $enum(Size::class, $head, 'shot size', $at);
                            foreach (isset($mm[2]) ? array_map('trim', explode(',', $mm[2])) : [] as $item) {
                                if (preg_match('/^(size|from|to)=(.+)$/', $item, $kv)) {
                                    match ($kv[1]) {
                                        'size' => $size = $enum(Size::class, $kv[2], 'shot size', $at),
                                        'from' => $from = $kv[2],
                                        'to' => $to = $kv[2],
                                    };
                                } elseif (str_contains($item, '=')) {
                                    $report->add('shot=…('.$item.') an unknown setting inside the shot', $at);
                                } elseif (preg_match('/^'.Pattern::CUE.'$/', $item)) {
                                    $on[] = $item;
                                } elseif (preg_match('/^'.Pattern::KEY.'$/', $item)) {
                                    $props[] = $item;
                                } else {
                                    $report->add('shot=…('.$item.') neither a character nor a prop key', $at);
                                }
                            }
                        }
                        if ($el->centered || $a->get('card')) {
                            $kind = CardKind::tryFrom($a->get('card') ?? 'title');
                            if (!$kind) {
                                $report->add('card kind "'.$a->get('card').'"', $at);
                            }
                            if (!$a->get('card')) {
                                $report->add('centered text >…< with no card= (read as a title card)', $at);
                            }
                            $doc->items[] = self::make(Card::class, ['id' => $nextId($el->id()), 'kind' => $kind ?? CardKind::Title, 'dur' => $a->float('dur'), 'text' => $el->text]);
                            break;
                        }
                        $known = ['id', 'shot', 'move', 'img', 'focus', 'dur', 'at', 'headline', 'quote', 'attribution', 'amb', 'mus', 'sfx', 'fx', 'bridge', 'card', 'note', 'where', 'place', 'stage', 'draw', 'ovl', 'pre', 'cite'];
                        foreach (array_diff(array_keys($a->attributes), $known) as $k) {
                            $report->add("action key $k=", $at);
                        }
                        if ($fx && !$a->get('sfx')) {
                            $report->add('fx= on action with no sfx=', $at);
                        }
                        $content = self::content($el, null, $report, $at, true);
                        // where= is a key when it is one, else a secondary slugline
                        $place = $a->get('place');
                        $heading = null;
                        if (null !== ($w = $a->get('where'))) {
                            preg_match('/^'.Pattern::KEY.'$/', $w) ? $place = $w : $heading = $w;
                        }
                        foreach ($a->list('cite') as $c) {
                            $content[] = self::make(Cite::class, ['ref' => $c]);
                        }
                        $doc->items[] = self::make(Shot::class, [
                            'id' => $nextId($el->id()), 'img' => $a->list('img') ?: null,
                            'framing' => $framing, 'size' => $size, 'on' => $on, 'from' => $from, 'to' => $to, 'props' => $props,
                            'place' => $place, 'heading' => $heading, 'stage' => $a->get('stage'),
                            'move' => $a->get('move'), 'focus' => $a->get('focus'), 'at' => $a->get('at'), 'dur' => $a->float('dur'),
                            'pre' => $a->float('pre'), 'ovl' => $a->float('ovl'),
                            'headline' => $a->get('headline'), 'quote' => $a->get('quote'), 'attribution' => $a->get('attribution'),
                            'draw' => $a->get('draw'), 'note' => $a->get('note'),
                            'content' => $content,
                        ]);
                        break;
                    case ElementType::Dialogue:
                        $ext = null;
                        $cont = null;
                        foreach ($el->extensions as $x) {
                            if ("CONT'D" === strtoupper($x) || 'CONT’D' === strtoupper($x)) {
                                $cont = true;
                                continue;
                            }
                            $e = Ext::tryFrom(strtoupper($x));
                            if ($e && !$ext) {
                                $ext = $e;
                            } elseif ($e) {
                                $report->add("second speaker extension ($x)", $at);
                            } else {
                                $report->add("speaker extension ($x)", $at);
                            }
                        }
                        if ($el->dual) {
                            $report->add('dual dialogue ^', $at);
                        }
                        if (!preg_match('/^'.Pattern::CUE.'$/', (string) $el->speaker)) {
                            $report->add('speaker "'.$el->speaker.'" not a cue', $at);
                        }
                        $content = self::content($el, $a->get('spoken'), $report, $at, true);
                        foreach ($a->list('cite') as $c) {
                            $content[] = self::make(Cite::class, ['ref' => $c]);
                        }
                        $fx = $enum(Fx::class, $a->get('fx'), 'fx', $at);
                        // cues written on a speech happen as it starts
                        $content = [...self::cues($a, $report, $at, $fx), ...$content, ...$remarks];
                        if ($a->get('attribution') || $a->get('portrait')) {
                            $content[] = self::make(LowerThird::class, [
                                'portrait' => null === $a->get('portrait') ? null : 'yes' === $a->get('portrait'),
                                'lines' => array_map(fn ($l) => self::make(L::class, ['content' => self::emphasis(trim($l), $report, $at, Italic::class)]), explode('|', (string) $a->get('attribution'))),
                            ]);
                        }
                        $emo = null;
                        if ($pairs = $a->pairs('emo')) {
                            $levels = [];
                            foreach ($pairs as [$k, $lvl]) {
                                if (Emotion::tryFrom($k)) {
                                    $levels[$k] = (int) $lvl;
                                } else {
                                    $report->add("emotion \"$k\"", $at);
                                }
                            }
                            $emo = $levels ? self::make(Emo::class, ['levels' => $levels]) : null;
                        }
                        $known = ['id', 'to', 'act', 'fx', 'pace', 'pre', 'post', 'emo', 'spoken', 'cite', 'amb', 'mus', 'sfx', 'bridge', 'vol', 'stress', 'end', 'quote', 'attribution', 'portrait', 'note'];
                        foreach (array_diff(array_keys($a->attributes), $known) as $k) {
                            $report->add("dialogue key $k=", $at);
                        }
                        $doc->items[] = self::make(Line::class, [
                            'id' => $nextId($el->id()), 'speaker' => (string) $el->speaker, 'ext' => $ext, 'cont' => $cont, 'to' => $a->get('to'),
                            'act' => $a->get('act'), 'fx' => $fx, 'pace' => $enum(Pace::class, $a->get('pace'), 'pace', $at),
                            'vol' => $enum(Vol::class, $a->get('vol'), 'vol', $at), 'stress' => $a->get('stress'), 'end' => $enum(End::class, $a->get('end'), 'end', $at),
                            'pre' => $a->float('pre'), 'post' => $a->float('post'), 'quote' => $a->get('quote'), 'note' => $a->get('note'),
                            'direction' => $direction, 'emo' => $emo, 'content' => $content,
                        ]);
                        $direction = null;
                        break;
                }
                if (null !== $direction && ElementType::Parenthetical !== $el->type) {
                    $report->add('parenthetical with no line after it', $at);
                    $direction = null;
                }
            }
            if ([] === $doc->items) {
                $report->add('scene with nothing in it', $sid);
                $doc->items[] = self::make(Shot::class, ['id' => $sid.'a', 'content' => ['(empty scene)']]);
            }
            if ($part) {
                $part->scenes[] = $doc;
            } else {
                $script->body[] = $doc;
            }
        }
        foreach ($script->body as $b) {
            if ($b instanceof Part && [] === $b->scenes) {
                $report->add('part with no scenes: "'.$b->title.'"', 'script');
            }
        }
        $script->body = array_values(array_filter($script->body, fn ($b) => !($b instanceof Part && [] === $b->scenes)));

        $report->script = $script;

        return $report;
    }

    /** Every property null (or []) unless given. */
    private static function make(string $class, array $v = []): object
    {
        $o = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach ((new \ReflectionClass($class))->getProperties() as $p) {
            if (array_key_exists($p->getName(), $v)) {
                $p->setValue($o, $v[$p->getName()]);
            } elseif ($p->hasDefaultValue()) {
                // keep
            } elseif ($p->getType()?->allowsNull()) {
                $p->setValue($o, null);
            }
        }

        return $o;
    }

    /**
     * Fountain emphasis in a string: ***bold italic***, **bold**, *italic*, _underline_.
     *
     * @return list<string|object>
     */
    private static function emphasis(string $s, Conversion $r, string $at, string $underline = Underline::class): array
    {
        $parts = preg_split('/(\*\*\*[^*\n]+\*\*\*|\*\*[^*\n]+\*\*|\*[^*\s][^*\n]*\*|(?<!\w)_[^_\s][^_\n]*_(?!\w))/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($parts as $p) {
            if (str_starts_with($p, '***') && strlen($p) > 6 && str_ends_with($p, '***')) {
                $r->add('bold italic *** (written as bold)', $at);
                $out[] = self::make(Bold::class, ['text' => substr($p, 3, -3)]);
            } elseif (str_starts_with($p, '**') && strlen($p) > 4 && str_ends_with($p, '**')) {
                $out[] = self::make(Bold::class, ['text' => substr($p, 2, -2)]);
            } elseif (str_starts_with($p, '*') && strlen($p) > 2 && str_ends_with($p, '*')) {
                $out[] = self::make(Italic::class, ['text' => substr($p, 1, -1)]);
            } elseif (str_starts_with($p, '_') && strlen($p) > 2 && str_ends_with($p, '_')) {
                $out[] = self::make($underline, ['text' => substr($p, 1, -1)]);
            } else {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** A node's written text in the Fountain line (Say counts its written text; marks count nothing). */
    private static function written(string|object $n): string
    {
        return is_string($n) ? $n : ($n instanceof Say ? $n->text : '');
    }

    /**
     * Put $obj into $nodes at byte offset $at of the written text, after any marks already standing there.
     *
     * @param list<string|object> $nodes
     *
     * @return list<string|object>
     */
    private static function insertAt(array $nodes, int $at, object $obj): array
    {
        $pos = 0;
        foreach ($nodes as $i => $n) {
            $len = strlen(self::written($n));
            if (is_string($n) && $at > $pos && $at < $pos + $len) {
                return [...array_slice($nodes, 0, $i), substr($n, 0, $at - $pos), $obj, substr($n, $at - $pos), ...array_slice($nodes, $i + 1)];
            }
            $pos += $len;
            if ($len > 0 && $at === $pos) {
                $j = $i + 1;
                while ($j < count($nodes) && is_object($nodes[$j]) && '' === self::written($nodes[$j])) {
                    ++$j;
                }

                return [...array_slice($nodes, 0, $j), $obj, ...array_slice($nodes, $j)];
            }
        }

        return 0 === $at ? [$obj, ...$nodes] : [...$nodes, $obj];
    }

    /**
     * A speech or action as Lantern content: readings (say), inline sources and footnotes where they stand,
     * emphasis, and verse lines (<l>, sung for ~) when a speech breaks lines.
     *
     * @return list<string|object>
     */
    private static function content(Element $el, ?string $spoken, Conversion $r, string $at, bool $verseAllowed): array
    {
        $text = $el->text;
        $nodes = [$text];
        if (null !== $spoken && $spoken !== $text) {
            if (str_contains($text, "\n")) {
                $r->add('spoken= on a line that breaks into verse (kept the written text only)', $at);
            } else {
                $w = preg_split('/(\s+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
                $s = preg_split('/(\s+)/', $spoken, -1, PREG_SPLIT_DELIM_CAPTURE);
                $p = 0;
                while ($p < min(count($w), count($s)) && $w[$p] === $s[$p]) {
                    ++$p;
                }
                $q = 0;
                while ($q < min(count($w), count($s)) - $p && $w[count($w) - 1 - $q] === $s[count($s) - 1 - $q]) {
                    ++$q;
                }
                $nodes = array_values(array_filter([
                    implode('', array_slice($w, 0, $p)),
                    self::make(Say::class, ['as' => implode('', array_slice($s, $p, count($s) - $p - $q)), 'text' => implode('', array_slice($w, $p, count($w) - $p - $q))]),
                    implode('', array_slice($w, count($w) - $q)),
                ], fn ($x) => '' !== $x));
            }
        }
        // sources and footnotes where their note stood; insert the last first so earlier offsets stay valid
        $marks = [];
        foreach ($el->citations() as $c) {
            $objs = array_map(fn ($k) => self::make(Cite::class, ['ref' => $k, 'page' => $c['page'], 'quote' => $c['quote']]), $c['cite']);
            if (null !== $c['note']) {
                $objs[] = self::make(Footnote::class, ['text' => $c['note']]);
            }
            $marks[] = [$c['at'], $objs];
        }
        usort($marks, fn ($a, $b) => $b[0] <=> $a[0]);
        foreach ($marks as [$pos, $objs]) {
            foreach (array_reverse($objs) as $o) {
                $nodes = self::insertAt($nodes, $pos, $o);
            }
        }
        $flat = [];
        foreach ($nodes as $n) {
            is_string($n) ? array_push($flat, ...self::emphasis($n, $r, $at)) : $flat[] = $n;
        }
        if (!str_contains(implode('', array_map(fn ($n) => is_string($n) ? $n : '', $flat)), "\n")) {
            return $flat;
        }
        if (!$verseAllowed) {
            $r->add('line breaks inside action (joined)', $at);

            return $flat;
        }
        $lines = [[]];
        foreach ($flat as $n) {
            if (!is_string($n)) {
                $lines[array_key_last($lines)][] = $n;
                continue;
            }
            foreach (explode("\n", $n) as $k => $piece) {
                if ($k > 0) {
                    $lines[] = [];
                }
                if ('' !== $piece) {
                    $lines[array_key_last($lines)][] = $piece;
                }
            }
        }
        $out = [];
        foreach ($lines as $l) {
            if ([] === $l) {
                continue;
            }
            $sung = false;
            if (is_string($l[0]) && str_starts_with(ltrim($l[0]), '~')) {
                $sung = true;
                $l[0] = ltrim(substr(ltrim($l[0]), 1));
            }
            $l = array_values(array_filter($l, fn ($x) => '' !== $x));
            if ([] !== $l) {
                $out[] = self::make(L::class, ['sung' => $sung ?: null, 'content' => $l]);
            }
        }

        return $out;
    }

    /** Fountain transition text to a kind. */
    private static function cut(string $t): ?Cut
    {
        $t = strtoupper($t);

        return match (true) {
            str_contains($t, 'SMASH') => Cut::Smash,
            str_contains($t, 'MATCH') => Cut::Match,
            str_contains($t, 'THE END') => Cut::End,
            str_contains($t, 'BLACK') => Cut::Black,
            str_contains($t, 'CROSSFADE'), str_contains($t, 'DISSOLVE') => Cut::Crossfade,
            str_contains($t, 'FADE') => Cut::Fade,
            str_contains($t, 'CUT TO') => Cut::Hard,
            default => null,
        };
    }

    /** Sound cues written on an element: amb=a:in,b:out mus=theme:in sfx=x bridge=sfx:a>mus:b. @return list<object> */
    private static function cues(Annotation $a, Conversion $r, string $at, ?Fx $fx): array
    {
        $out = [];
        foreach (['amb' => Amb::class, 'mus' => Mus::class] as $k => $class) {
            foreach ($a->list($k) as $cue) {
                [$ref, $do] = array_pad(explode(':', $cue, 2), 2, 'amb' === $k ? 'in' : 'play');
                $act = 'amb' === $k ? BedAction::tryFrom($do) : MusicAction::tryFrom($do);
                if (!$act) {
                    $r->add("$k cue action \"$do\"", $at);
                    continue;
                }
                $out[] = self::make($class, ['ref' => $ref, 'do' => $act]);
            }
        }
        foreach ($a->list('sfx') as $fxRef) {
            $out[] = self::make(Sfx::class, ['ref' => $fxRef, 'fx' => $fx]);
        }
        if ($b = $a->get('bridge')) {
            if (preg_match('/^(sfx|mus|amb):([\w.-]+)>mus:([\w.-]+)$/', $b, $m)) {
                $found = false;
                foreach ($out as $o) {
                    if ($o instanceof Mus && $o->ref === $m[3]) {
                        $o->from = "$m[1]:$m[2]";
                        $found = true;
                    }
                }
                if (!$found) {
                    $out[] = self::make(Mus::class, ['ref' => $m[3], 'do' => MusicAction::In, 'from' => "$m[1]:$m[2]"]);
                }
            } else {
                $r->add("bridge=$b (only a bridge into music has a place: <mus from=…>)", $at);
            }
        }

        return $out;
    }
}
