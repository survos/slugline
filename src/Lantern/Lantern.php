<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapper;

/**
 * Lantern, the strict-XML story format: a script (film, slideshow, documentary, fiction), the catalog its
 * relations point into, or the site manifest that lists both. The classes in this namespace are the schema;
 * see docs/lantern-format.md.
 */
final class Lantern
{
    public const string NS = 'https://survos.com/ns/lantern/1';
    public const string EXTENSION = '.lantern.xml';

    /** The root elements a Lantern file may have. */
    public const array ROOTS = [Script::class, Catalog::class, Site::class];

    /** @var array<class-string, Mapper> */
    private static array $mappers = [];

    /**
     * The mapper for one root. Each root has its own, because names repeat across roots: a script's title page
     * has a <source> line, a catalog has <source> entries.
     *
     * @param class-string $root
     */
    public static function mapper(string $root = Script::class): Mapper
    {
        return self::$mappers[$root] ??= new Mapper(self::NS, [$root]);
    }

    /** Read any Lantern document: a Script, Catalog or Site, by its root element. */
    public static function read(string $xml): Script|Catalog|Site
    {
        $root = match (self::rootName($xml)) {
            'catalog' => Catalog::class,
            'site' => Site::class,
            default => Script::class,
        };

        return self::mapper($root)->read($xml);
    }

    /** Write a Script, Catalog or Site in the saved layout. */
    public static function write(Script|Catalog|Site $doc): string
    {
        return self::mapper($doc::class)->write($doc);
    }

    /** True when the document is already in the saved layout (what lantern:format writes). */
    public static function isFormatted(string $xml): bool
    {
        return self::write(self::read($xml)) === $xml;
    }

    /** The RelaxNG grammar for every root, generated from the classes. */
    public static function schema(): string
    {
        $defs = [];
        $start = [];
        foreach (self::ROOTS as $root) {
            $defs += self::mapper($root)->defines();
            $start[] = (new \ReflectionClass($root))->getAttributes(\Survos\XmlMapper\Mapping\Element::class)[0]->newInstance()->name;
        }

        return Mapper::grammar(self::NS, $defs, $start);
    }

    /**
     * Problems with a Lantern document: well-formedness, then the schema. Empty when it is valid. libxml's
     * vague "Expecting an element X, got nothing" follow-ups are left out; the specific error before them stays.
     *
     * @return list<string>
     */
    public static function validate(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new \DOMDocument();
            if ($doc->loadXML($xml)) {
                $doc->relaxNGValidateSource(self::schema());
            }

            return array_values(array_unique(array_map(
                fn (\LibXMLError $e) => 'line '.$e->line.': '.trim($e->message),
                array_filter(libxml_get_errors(), fn (\LibXMLError $e) => !str_contains($e->message, 'got nothing')),
            )));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Relations that name nothing in the catalog, as "where: kind:key is not in the catalog".
     *
     * @param array<string, array<string, true>> $known keys by ref kind, as CatalogKeys gives them
     *
     * @return list<string>
     */
    public static function unresolved(Script $script, array $known): array
    {
        return self::mapper()->unresolved($script, $known, 'catalog');
    }

    private static function rootName(string $xml): string
    {
        $reader = new \XMLReader();
        if (!$reader->XML($xml)) {
            return '';
        }
        $previous = libxml_use_internal_errors(true);
        try {
            while (@$reader->read()) {
                if (\XMLReader::ELEMENT === $reader->nodeType) {
                    return $reader->localName;
                }
            }

            return '';
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
