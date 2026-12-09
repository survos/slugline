<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Citation;

final class CitationTest extends TestCase
{
    public function testNewsWebChatAndBookReadLikeWikipediaCitations(): void
    {
        self::assertSame(
            'Jane Smith. “Annville plans its Christmas walk”. Lebanon Daily News (Lebanon, Pa.). December 2, 2026. p. 3. Archived copy of December 3, 2026.',
            Citation::text(['kind' => 'news', 'title' => 'Annville plans its Christmas walk', 'author' => 'Jane Smith', 'publisher' => 'Lebanon Daily News', 'place' => 'Lebanon, Pa.', 'date' => '2026-12-02', 'page' => '3', 'url' => 'https://example.org/a', 'archiveUrl' => 'https://web.archive.org/x', 'archiveDate' => '2026-12-03']),
        );
        self::assertSame(
            '“About us”. Allen Theatre. Retrieved December 9, 2026.',
            Citation::text(['kind' => 'web', 'title' => 'About us', 'publisher' => 'Allen Theatre', 'url' => 'https://example.org/about', 'accessed' => '2026-12-09']),
        );
        self::assertSame(
            '“Crowley–Tacelosky family WhatsApp chat” (chat). December 2026.',
            Citation::text(['kind' => 'chat', 'title' => 'Crowley–Tacelosky family WhatsApp chat', 'date' => '2026-12']),
        );
        self::assertSame(
            'Benjamin F. Shambaugh. The Messages and Proclamations of the Governors of Iowa. State Historical Society of Iowa, 1903. Public domain',
            Citation::text(['kind' => 'book', 'title' => 'The Messages and Proclamations of the Governors of Iowa', 'author' => 'Benjamin F. Shambaugh', 'publisher' => 'State Historical Society of Iowa', 'date' => '1903', 'license' => 'Public domain']),
        );
    }

    public function testTheTitleLinksAndALabelStandsInWhenThereIsNoTitle(): void
    {
        $parts = Citation::parts(['kind' => 'web', 'title' => 'About us', 'publisher' => 'Allen Theatre', 'url' => 'https://example.org/about']);
        self::assertSame(['text' => '“About us”', 'url' => 'https://example.org/about'], $parts[0]);
        self::assertSame(['text' => 'Allen Theatre', 'em' => true], $parts[2]);
        self::assertSame([['text' => 'Project Des Moines', 'url' => 'https://example.org/c']], Citation::parts(['label' => 'Project Des Moines', 'url' => 'https://example.org/c']));
    }

    public function testPinpoints(): void
    {
        self::assertSame('p. 3, col. 2', Citation::pinpoint('3, col. 2'));
        self::assertSame('pp. 3–5', Citation::pinpoint('3–5'));
        self::assertSame('9:55 PM, Elizabeth Crowley', Citation::pinpoint('9:55 PM, Elizabeth Crowley'));
    }
}
