<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Child;
use Survos\Slugline\Xml\Mapping\Children;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\Ref;
use Survos\Slugline\Xml\Mapping\TextChild;

/** The film: title page, an optional production note, and its scenes, optionally grouped into parts. */
#[Element('script')]
final class Script
{
    #[Attr(pattern: '[a-z][a-z0-9-]*/[0-9]+')] public string $vocabulary;
    #[Attr(pattern: '([a-z]+:)?[a-z0-9-]+')] public string $assets;
    #[Attr] public ?string $story = null;
    #[Attr] public Status $status;
    #[Attr] public ?string $author = null;
    #[Attr(pattern: Pattern::DATE)] public ?string $drafted = null;
    #[Attr(pattern: Pattern::IMG), Ref('img')] public ?string $poster = null;
    #[TextChild] public string $title;
    #[TextChild] public ?string $subtitle = null;
    #[TextChild] public ?string $credit = null;
    #[TextChild] public ?string $dek = null;
    /** Title-page keys Fountain allows (Source, Contact, Copyright) and ours (Format, Look, Poster). */
    #[TextChild] public ?string $source = null;
    #[TextChild] public ?string $license = null;
    #[TextChild] public ?string $contact = null;
    #[TextChild] public ?string $format = null;
    #[TextChild] public ?string $look = null;
    #[Child] public ?Note $note = null;
    /** @var list<Part|Scene> */
    #[Children([Part::class, Scene::class], required: true)] public array $body = [];

    /** @return iterable<Scene> */
    public function scenes(): iterable
    {
        foreach ($this->body as $b) {
            $b instanceof Part ? yield from $b->scenes : yield $b;
        }
    }
}
