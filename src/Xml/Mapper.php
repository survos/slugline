<?php

declare(strict_types=1);

namespace Survos\Slugline\Xml;

use Sabre\Xml\Reader;
use Sabre\Xml\Service;
use Sabre\Xml\Writer;
use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\AttrMap;
use Survos\Slugline\Xml\Mapping\Child;
use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;
use Survos\Slugline\Xml\Mapping\Ref;
use Survos\Slugline\Xml\Mapping\Text;
use Survos\Slugline\Xml\Mapping\TextChild;

/**
 * Reads and writes XML through annotated PHP classes, on sabre/xml (which streams through XMLReader).
 * The same reflection produces the RelaxNG schema and the relation check, so the classes are the only definition.
 *
 * The writer owns the layout, so a file always has one form: two-space indent, every non-inline element on
 * its own line, attributes in property order, mixed text one sentence per line. The reader collapses every
 * run of whitespace in text to one space, so the layout carries no meaning and write(read(write(x))) === write(x).
 */
final class Mapper
{
    private const string INDENT = '  ';
    /** A capitalized word of up to four letters before the period (Jr., Mrs., Oct., Jed., U.S.) is an abbreviation, not a sentence end. */
    private const string ABBREV = '/(?:^|[\s(])\p{Lu}[\p{L}.]{0,3}\.$/u';

    private Service $service;
    /** @var array<class-string, array{element: string, inline: bool, props: list<array{prop: \ReflectionProperty, kind: string, meta: object, ref: ?Ref}>}> */
    private array $classes = [];

    /** @param list<class-string> $roots */
    public function __construct(private string $ns, array $roots)
    {
        $this->service = new Service();
        $this->service->namespaceMap[$ns] = '';
        foreach ($roots as $class) {
            $this->register($class);
        }
        $this->checkNames();
    }

    /**
     * One element name means one thing to a mapper: the reader looks names up in a single map, so two classes
     * with the same element name, or a class whose name is also a text child somewhere, would read back wrong.
     * Use one mapper per root when roots disagree (a script's <source> text, a catalog's <source> entry).
     */
    private function checkNames(): void
    {
        $byName = [];
        foreach ($this->classes as $class => $info) {
            if (isset($byName[$info['element']]) && $byName[$info['element']] !== $class) {
                throw new \LogicException(sprintf('<%s> is both %s and %s', $info['element'], $byName[$info['element']], $class));
            }
            $byName[$info['element']] = $class;
        }
        foreach ($this->classes as $class => $info) {
            foreach ($info['props'] as ['prop' => $p, 'kind' => $kind, 'meta' => $m]) {
                if (TextChild::class === $kind && isset($byName[$this->name($p, $m)])) {
                    throw new \LogicException(sprintf('<%s> is a text child of %s and also the element %s', $this->name($p, $m), $class, $byName[$this->name($p, $m)]));
                }
            }
        }
    }

    public function read(string $xml): object
    {
        return $this->service->parse($xml);
    }

    public function write(object $root): string
    {
        $w = $this->service->getWriter();
        $w->openMemory();
        $w->setIndent(false);
        $w->startDocument('1.0', 'UTF-8');
        $this->writeObject($w, $root, 0);
        $w->endDocument();

        // exactly one newline at the end of the file
        return rtrim($w->outputMemory(), "\n")."\n";
    }

    // ---- registration --------------------------------------------------------------------------------

    private function clark(string $class): string
    {
        return '{'.$this->ns.'}'.$this->classes[$class]['element'];
    }

    private function register(string $class): void
    {
        if (isset($this->classes[$class])) {
            return;
        }
        $rc = new \ReflectionClass($class);
        $el = ($rc->getAttributes(Element::class)[0] ?? throw new \LogicException("$class has no #[Element]"))->newInstance();
        $this->classes[$class] = ['element' => $el->name, 'inline' => $el->inline, 'oneLine' => $el->oneLine, 'props' => []];
        foreach ($rc->getProperties() as $prop) {
            foreach ([Attr::class, AttrMap::class, TextChild::class, Child::class, Children::class, Text::class, MixedContent::class] as $kind) {
                if ($a = $prop->getAttributes($kind)[0] ?? null) {
                    $meta = $a->newInstance();
                    $ref = ($prop->getAttributes(Ref::class)[0] ?? null)?->newInstance();
                    $this->classes[$class]['props'][] = ['prop' => $prop, 'kind' => $kind, 'meta' => $meta, 'ref' => $ref];
                    foreach ($this->classesOf($prop, $meta) as $c) {
                        $this->register($c);
                    }
                }
            }
        }
        $this->service->elementMap[$this->clark($class)] = fn (Reader $r) => $this->hydrate($class, $r);
    }

    /** @return list<class-string> */
    private function classesOf(\ReflectionProperty $prop, object $meta): array
    {
        return match (true) {
            $meta instanceof Children, $meta instanceof MixedContent => $meta->of,
            $meta instanceof Child => [$prop->getType()->getName()],
            default => [],
        };
    }

    private function name(\ReflectionProperty $p, object $meta): string
    {
        return $meta->name ?? $p->getName();
    }

    // ---- reading --------------------------------------------------------------------------------------

    private function hydrate(string $class, Reader $r): object
    {
        $info = $this->classes[$class];
        $attrs = $r->parseAttributes();
        $content = $this->mixedContent($r);
        $o = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $byElement = [];
        $mixed = null;
        foreach ($info['props'] as ['prop' => $p, 'kind' => $kind, 'meta' => $m]) {
            match ($kind) {
                Attr::class => $this->setScalar($o, $p, $attrs[$this->name($p, $m)] ?? null, $m),
                AttrMap::class => $p->setValue($o, $this->readMap($m, $attrs)),
                Text::class => $p->setValue($o, self::squash($this->text($content))),
                Children::class => $p->setValue($o, []),
                default => null,
            };
            if (MixedContent::class === $kind) {
                $mixed = $p;
            } elseif (TextChild::class === $kind) {
                $byElement[$this->name($p, $m)] = $p;
            } elseif (Child::class === $kind) {
                $byElement[$this->classes[$p->getType()->getName()]['element']] = $p;
            } elseif (Children::class === $kind) {
                foreach ($m->of as $c) {
                    $byElement[$this->classes[$c]['element']] = $p;
                }
            }
        }
        $rest = [];
        foreach ($content as $node) {
            $p = \is_array($node) ? ($byElement[substr($node['name'], strpos($node['name'], '}') + 1)] ?? null) : null;
            if (null === $p) {
                $rest[] = \is_array($node) ? $node['value'] : $node;
                continue;
            }
            $kind = $this->kindOf($class, $p);
            if (Children::class === $kind) {
                $p->setValue($o, [...$p->getValue($o), $node['value']]);
            } elseif (TextChild::class === $kind) {
                $p->setValue($o, self::squash(\is_array($node['value']) ? $this->text($node['value']) : (string) $node['value']));
            } else {
                $p->setValue($o, $node['value']);
            }
        }
        $mixed?->setValue($o, $this->normalize($rest));
        foreach ($info['props'] as ['prop' => $p]) {
            if (!$p->isInitialized($o) && $p->getType()?->allowsNull()) {
                $p->setValue($o, null);
            }
        }

        return $o;
    }

    /**
     * sabre's Deserializer\mixedContent(), keeping whitespace-only text too: XMLReader reports the space in
     * `<u>a</u> <u>b</u>` as SIGNIFICANT_WHITESPACE, which sabre's version skips.
     *
     * @return list<string|array{name: string, value: mixed, attributes: array}>
     */
    private function mixedContent(Reader $r): array
    {
        if ($r->isEmptyElement) {
            $r->next();

            return [];
        }
        $depth = $r->depth;
        $content = [];
        $r->read();
        while (true) {
            if (Reader::ELEMENT === $r->nodeType) {
                $content[] = $r->parseCurrentElement();
            } elseif ($r->depth >= $depth && \in_array($r->nodeType, [Reader::TEXT, Reader::CDATA, Reader::WHITESPACE, Reader::SIGNIFICANT_WHITESPACE], true)) {
                $content[] = $r->value;
                $r->read();
            } elseif (Reader::END_ELEMENT === $r->nodeType) {
                $r->read();
                break;
            } else {
                $r->read();
            }
        }

        return $content;
    }

    private function kindOf(string $class, \ReflectionProperty $p): string
    {
        foreach ($this->classes[$class]['props'] as $e) {
            if ($e['prop']->getName() === $p->getName()) {
                return $e['kind'];
            }
        }
        throw new \LogicException();
    }

    private function text(array|string|null $content): string
    {
        return \is_array($content) ? implode('', array_filter($content, 'is_string')) : (string) $content;
    }

    /** Whitespace in text means one space; none at either end. */
    private static function squash(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /**
     * Mixed content in its one normal form: adjacent strings merged, whitespace runs collapsed to one space,
     * no whitespace at either end or next to a block element (it stands on its own line), no empty strings.
     *
     * @param list<string|object> $nodes
     *
     * @return list<string|object>
     */
    private function normalize(array $nodes): array
    {
        $merged = [];
        foreach ($nodes as $n) {
            if (\is_string($n) && [] !== $merged && \is_string($merged[array_key_last($merged)])) {
                $merged[array_key_last($merged)] .= $n;
            } else {
                $merged[] = $n;
            }
        }
        $out = [];
        $last = \count($merged) - 1;
        foreach ($merged as $i => $n) {
            if (!\is_string($n)) {
                $out[] = $n;
                continue;
            }
            $n = (string) preg_replace('/\s+/u', ' ', $n);
            if (0 === $i || $this->isBlock($merged[$i - 1])) {
                $n = ltrim($n);
            }
            if ($last === $i || $this->isBlock($merged[$i + 1])) {
                $n = rtrim($n);
            }
            if ('' !== $n) {
                $out[] = $n;
            }
        }

        return $out;
    }

    private function isBlock(mixed $n): bool
    {
        return \is_object($n) && !$this->classes[$n::class]['inline'];
    }

    private function setScalar(object $o, \ReflectionProperty $p, ?string $v, Attr $m): void
    {
        $t = $p->getType();
        if (null === $v) {
            if ($t->allowsNull()) {
                $p->setValue($o, null);
            }

            return;
        }
        $name = $t->getName();
        $p->setValue($o, match (true) {
            $m->list => preg_split('/\s+/', trim($v)),
            'int' === $name => (int) $v,
            'float' === $name => (float) $v,
            'bool' === $name => 'yes' === $v,
            enum_exists($name) => $name::from($v),
            default => $v,
        });
    }

    /** @return array<string, int> keyed by enum value, in enum order */
    private function readMap(AttrMap $m, array $attrs): array
    {
        $out = [];
        foreach ($m->enum::cases() as $case) {
            if (isset($attrs[$case->value])) {
                $out[$case->value] = (int) $attrs[$case->value];
            }
        }

        return $out;
    }

    // ---- writing --------------------------------------------------------------------------------------

    private function writeObject(Writer $w, object $o, int $depth): void
    {
        $info = $this->classes[$o::class];
        $w->startElement($this->clark($o::class));
        foreach ($info['props'] as ['prop' => $p, 'kind' => $kind, 'meta' => $m]) {
            $v = $p->isInitialized($o) ? $p->getValue($o) : null;
            if (Attr::class === $kind && null !== $v) {
                $w->writeAttribute($this->name($p, $m), $this->scalar($v));
            } elseif (AttrMap::class === $kind) {
                foreach ($m->enum::cases() as $case) {
                    if (isset($v[$case->value])) {
                        $w->writeAttribute($case->value, (string) $v[$case->value]);
                    }
                }
            }
        }
        // Lay the content out as lines: each block child is a line, mixed text is a line per sentence.
        $lines = [];
        foreach ($info['props'] as ['prop' => $p, 'kind' => $kind, 'meta' => $m]) {
            $v = $p->isInitialized($o) ? $p->getValue($o) : null;
            match ($kind) {
                Text::class => $lines[] = [self::squash((string) $v)],
                TextChild::class => null === $v ? null : $lines[] = [[$this->name($p, $m), self::squash($v)]],
                Child::class => null === $v ? null : $lines[] = [$v],
                Children::class => array_push($lines, ...array_map(fn ($c) => [$c], $v ?? [])),
                MixedContent::class => $info['oneLine']
                    ? $lines[] = $this->normalize($v ?? [])
                    : array_push($lines, ...$this->sentences($this->normalize($v ?? []))),
                default => null,
            };
        }
        $lines = array_values(array_filter($lines, fn ($l) => [] !== $l && [''] !== $l));
        $inline = $info['inline'] || (1 === \count($lines) && !$this->isBlock($lines[0][0]) && !\is_array($lines[0][0]));
        foreach ($lines as $line) {
            if (!$inline) {
                $w->writeRaw("\n".str_repeat(self::INDENT, $depth + 1));
            }
            foreach ($line as $n) {
                match (true) {
                    \is_string($n) => $w->writeRaw(htmlspecialchars($n, \ENT_XML1 | \ENT_NOQUOTES)),
                    \is_array($n) => $w->writeElement('{'.$this->ns.'}'.$n[0], $n[1]),
                    default => $this->writeObject($w, $n, $depth + 1),
                };
            }
        }
        if (!$inline && [] !== $lines) {
            $w->writeRaw("\n".str_repeat(self::INDENT, $depth));
        }
        $w->endElement();
    }

    private function scalar(mixed $v): string
    {
        return match (true) {
            $v instanceof \BackedEnum => (string) $v->value,
            \is_bool($v) => $v ? 'yes' : 'no',
            \is_array($v) => implode(' ', $v),
            \is_float($v) => rtrim(rtrim(sprintf('%.3F', $v), '0'), '.'),
            default => (string) $v,
        };
    }

    /**
     * Normalized mixed content split into lines: a new line after each sentence (at the space that follows
     * . ! or ?, an optional closing quote and any inline elements such as cites) and around each block child.
     *
     * @param list<string|object> $nodes
     *
     * @return list<list<string|object>>
     */
    private function sentences(array $nodes): array
    {
        $lines = [[]];
        $written = '';
        foreach ($nodes as $n) {
            if ($this->isBlock($n)) {
                $lines[] = [$n];
                $lines[] = [];
                $written = '';
                continue;
            }
            if (\is_object($n)) {
                $lines[array_key_last($lines)][] = $n;
                $written .= $this->writtenOf($n);
                continue;
            }
            $start = 0;
            $len = \strlen($n);
            for ($i = 0; $i < $len; ++$i) {
                if (' ' !== $n[$i]) {
                    continue;
                }
                $before = $written.substr($n, $start, $i - $start);
                if (preg_match('/[.!?][”"’)]*$/u', $before) && !preg_match(self::ABBREV, $before)
                    && preg_match('/^[\p{Lu}“"‘(]/u', substr($n, $i + 1, 4))) {
                    $lines[array_key_last($lines)][] = substr($n, $start, $i - $start);
                    $lines[] = [];
                    $written = '';
                    $start = $i + 1;
                }
            }
            $tail = substr($n, $start);
            if ('' !== $tail) {
                $lines[array_key_last($lines)][] = $tail;
                $written .= $tail;
            }
        }

        return array_values(array_filter(array_map(
            fn ($l) => array_values(array_filter($l, fn ($x) => '' !== $x)), $lines), fn ($l) => [] !== $l));
    }

    /** The written text of an inline element, for finding sentence ends. */
    private function writtenOf(object $o): string
    {
        foreach ($this->classes[$o::class]['props'] as ['prop' => $p, 'kind' => $kind]) {
            if (Text::class === $kind) {
                return (string) $p->getValue($o);
            }
            if (MixedContent::class === $kind) {
                return implode('', array_map(fn ($x) => \is_string($x) ? $x : $this->writtenOf($x), $p->getValue($o)));
            }
        }

        return '';
    }

    // ---- schema ---------------------------------------------------------------------------------------

    /** The RelaxNG schema, generated from the same classes; any of the given roots may start a document. */
    public function relaxNg(string ...$roots): string
    {
        return self::grammar($this->ns, $this->defines(), array_map(fn ($r) => $this->classes[$r]['element'], $roots ?: array_keys(\array_slice($this->classes, 0, 1))));
    }

    /**
     * A RelaxNG grammar from the defines of one or more mappers (one per root, when names repeat across roots).
     *
     * @param array<string, string> $defs
     * @param list<string>          $start element names that may start a document
     */
    public static function grammar(string $ns, array $defs, array $start): string
    {
        ksort($defs);
        $refs = array_map(fn ($e) => '<ref name="'.$e.'"/>', $start);
        $start = 1 === \count($refs) ? $refs[0] : '<choice>'.implode('', $refs).'</choice>';

        return sprintf("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!-- Generated from the PHP classes by Mapper::relaxNg(); do not edit. -->\n<grammar xmlns=\"http://relaxng.org/ns/structure/1.0\" ns=\"%s\" datatypeLibrary=\"http://www.w3.org/2001/XMLSchema-datatypes\">\n<start>%s</start>\n%s\n</grammar>\n", $ns, $start, implode("\n", $defs));
    }

    /** @return array<string, string> one RelaxNG define per element */
    public function defines(): array
    {
        $defs = [];
        foreach ($this->classes as $info) {
            $attrs = $kids = [];
            $mixedOf = null;
            foreach ($info['props'] as ['prop' => $p, 'kind' => $kind, 'meta' => $m]) {
                $t = $p->getType();
                $opt = fn (string $x) => $t && $t->allowsNull() ? "<optional>$x</optional>" : $x;
                match ($kind) {
                    Attr::class => $attrs[] = $opt(sprintf('<attribute name="%s">%s</attribute>', $this->name($p, $m), $this->dataType($t->getName(), $m))),
                    AttrMap::class => array_push($attrs, ...array_map(fn ($c) => sprintf('<optional><attribute name="%s"><data type="integer"><param name="minInclusive">%d</param><param name="maxInclusive">%d</param></data></attribute></optional>', $c->value, $m->min, $m->max), $m->enum::cases())),
                    Text::class => $kids[] = '<text/>',
                    TextChild::class => $kids[] = $opt(sprintf('<element name="%s"><text/></element>', $this->name($p, $m))),
                    Child::class => $kids[] = $opt('<ref name="'.$this->classes[$t->getName()]['element'].'"/>'),
                    Children::class => $kids[] = sprintf('<%1$s><choice>%2$s</choice></%1$s>', $m->required ? 'oneOrMore' : 'zeroOrMore', implode('', array_map(fn ($c) => '<ref name="'.$this->classes[$c]['element'].'"/>', $m->of))),
                    MixedContent::class => $mixedOf = $m->of,
                };
            }
            if (null !== $mixedOf) {
                // text anywhere; the block children first, in order, then the inline ones in any order
                $kids[] = [] === $mixedOf ? '' : '<zeroOrMore><choice>'.implode('', array_map(fn ($c) => '<ref name="'.$this->classes[$c]['element'].'"/>', $mixedOf)).'</choice></zeroOrMore>';
                $body = '<mixed><group>'.implode('', $kids).'<empty/></group></mixed>';
            } else {
                $body = implode('', $kids) ?: '<empty/>';
            }
            $defs[$info['element']] = sprintf('<define name="%1$s"><element name="%1$s">%2$s%3$s</element></define>', $info['element'], implode('', $attrs), $body);
        }

        return $defs;
    }

    private function dataType(string $type, Attr $m): string
    {
        if (enum_exists($type)) {
            return '<choice>'.implode('', array_map(fn ($c) => '<value>'.htmlspecialchars((string) $c->value).'</value>', $type::cases())).'</choice>';
        }
        $one = match ($type) {
            'int' => '<data type="integer"/>',
            'float' => '<data type="decimal"><param name="minInclusive">0</param></data>',
            'bool' => '<choice><value>yes</value><value>no</value></choice>',
            default => null !== $m->pattern ? '<data type="token"><param name="pattern">'.htmlspecialchars($m->pattern).'</param></data>' : '<text/>',
        };

        return $m->list ? "<list><oneOrMore>$one</oneOrMore></list>" : $one;
    }

    // ---- relations ------------------------------------------------------------------------------------

    /**
     * Every relation in the tree, as [kind, key, where]: where is the id of the nearest element that has one.
     *
     * @return \Generator<array{0: string, 1: string, 2: string}>
     */
    public function refs(object $root): \Generator
    {
        $walk = function (mixed $node, string $at) use (&$walk): \Generator {
            if (\is_array($node)) {
                foreach ($node as $n) {
                    yield from $walk($n, $at);
                }

                return;
            }
            if (!\is_object($node) || !isset($this->classes[$node::class])) {
                return;
            }
            $at = (isset($node->id) && \is_string($node->id)) ? $node->id : $at;
            foreach ($this->classes[$node::class]['props'] as ['prop' => $p, 'ref' => $ref]) {
                $v = $p->isInitialized($node) ? $p->getValue($node) : null;
                if (null !== $ref && null !== $v) {
                    foreach ((array) $v as $key) {
                        [$kind, $key] = null === $ref->kind ? explode(':', $key, 2) + [1 => ''] : [$ref->kind, $key];
                        yield [$kind, $key, $at];
                    }
                } elseif (null !== $v) {
                    yield from $walk($v, $at);
                }
            }
        };

        yield from $walk($root, 'script');
    }

    /**
     * Relations whose key is not in $known[kind].
     *
     * @param array<string, array<string, mixed>> $known
     *
     * @return list<string>
     */
    public function unresolved(object $root, array $known): array
    {
        $bad = [];
        foreach ($this->refs($root) as [$kind, $key, $at]) {
            // a fragment (#03, #xywh=…) points inside the target; the target is what must exist
            if (!isset($known[$kind][explode('#', $key, 2)[0]])) {
                $bad[] = sprintf('%s: %s:%s is not in the catalog', $at, $kind, $key);
            }
        }

        return $bad;
    }
}
