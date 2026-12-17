<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests\Lantern;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Xml\Mapper;
use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;

#[Element('legacy')]
final class LegacyDocument
{
    #[Attr] public string $id;
}

final class LegacyMapperTest extends TestCase
{
    public function testOlderConsumersCanStillUseSluglineMappingAttributes(): void
    {
        $mapper = new Mapper('urn:legacy', [LegacyDocument::class]);
        self::assertSame('abc', $mapper->read('<legacy xmlns="urn:legacy" id="abc"/>')->id);
    }
}
