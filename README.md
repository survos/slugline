# survos/slugline

Slugline is a PHP library for **Lantern XML** scripts, catalogs and site manifests. Fountain authoring is deprecated in Bardado and Scriptado. Convert an external [Fountain](https://fountain.io/syntax/) script once, review the result and edit only Lantern.

```sh
composer require survos/slugline
```

## Working with Lantern

Use `.lantern.xml` for editable scripts. A script contains scenes, optionally grouped into parts. A catalog identifies characters, images, sounds and sources. A site manifest connects scripts and catalogs.

```php
use Survos\Slugline\Lantern\{Lantern, Script};

$xml = file_get_contents('play.lantern.xml');
if ($errors = Lantern::validate($xml)) {
    throw new DomainException(implode("\n", $errors));
}

$script = Lantern::read($xml);
if (!$script instanceof Script) {
    throw new DomainException('Expected a Lantern script.');
}
foreach ($script->scenes() as $scene) {
    echo $scene->id, ' ', $scene->title, PHP_EOL;
}
$formatted = Lantern::write($script);
```

The [Lantern classes](src/Lantern) define the format. The namespace is `https://survos.com/ns/lantern/1`. The value `slugline/1` identifies the [direction vocabulary](resources/vocabulary/slugline-1.json).

| Task | PHP API |
| --- | --- |
| Read XML into a Script, Catalog or Site | `Lantern::read($xml)` |
| Generate the current Relax NG grammar | `Lantern::schema()` |
| Check XML against the grammar | `Lantern::validate($xml)` |
| Check the saved layout | `Lantern::isFormatted($xml)` |
| Check references against MovieLabs OMC catalog keys | `Lantern::unresolved($script, CatalogKeys::fromOmc($directory))` |

Validation, formatting and reference checks are separate. The [Lantern tests](tests/Lantern) demonstrate each step. See the [format guide](docs/lantern-format.md) for design history and examples.

## Fountain compatibility

The two script classes have distinct roles. `Survos\Slugline\Lantern\Script` represents a Lantern document. `Survos\Slugline\Script` represents an annotated Fountain screenplay. The top-level Parser, Writer and Linter, the standalone `slugline-lint` executable and the story.v1 adapter operate on the Fountain model.

Use [FountainToLantern](src/Lantern/FountainToLantern.php) for imports and review its conversion report. See the [Fountain reference](docs/fountain.md) for note syntax, legacy catalogs, voice tooling and linting.

## Symfony integration

The separate [survos/slugline-bundle](https://github.com/survos/slugline-bundle) supplies `lantern:convert`, `lantern:format`, `lantern:check`, `lantern:schema` and `lantern:catalog`. Its Twig components display annotated Fountain scripts and catalogs. The PHP library works without the bundle.

## XML mapping

[survos/xml-mapper](https://github.com/survos/xml-mapper) uses PHP attributes and sabre/xml to read and write typed documents and generate schema and reference checks. Lantern uses this mapper internally. The separate [survos/tei](https://github.com/survos/tei) package reuses the mapper for TEI body content. Slugline has no dependency on TEI.

For new XML mappings import `Survos\XmlMapper\Mapper` and `Survos\XmlMapper\Mapping` attributes directly. The former `Survos\Slugline\Xml` namespace remains available through deprecated aliases. See the [mapping guide](https://github.com/survos/xml-mapper/blob/main/AGENTS.md).
