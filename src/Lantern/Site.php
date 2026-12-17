<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\XmlMapper\Mapping\Children;
use Survos\XmlMapper\Mapping\Element;
use Survos\XmlMapper\Mapping\TextChild;

/** The site: the scripts and catalogs it renders. */
#[Element('site')]
final class Site
{
    #[TextChild] public string $title;
    /** @var list<SiteCatalog|SiteScript> */
    #[Children([SiteCatalog::class, SiteScript::class], required: true)] public array $files = [];
}
