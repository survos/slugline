<?php

declare(strict_types=1);

namespace Survos\Slugline;

/**
 * A source written out as a full citation, after Wikipedia's citation templates, from the fields a catalog
 * source carries (in OMC, the `slugline.source/1` customData value):
 *
 * | Field | Meaning |
 * | --- | --- |
 * | `kind` | news, web, chat, book (else the label alone) |
 * | `title`, `author`, `publisher`, `place` | what it is, who wrote it, the paper/site/platform, where it was printed |
 * | `date` | publication or message date, ISO |
 * | `page` | the page an article is on (news, web, chat; a citation's own `page=` adds a pinpoint) |
 * | `url`, `archiveUrl`, `archiveDate` | the original and an archived copy |
 * | `accessed` | when a web page was read, ISO |
 * | `license` | shown after the citation |
 * | `label` | the whole citation as one string, used when there is no title |
 *
 * `parts()` returns runs for a template to render: `{text}`, with `url` for a link, `em` for italics and
 * `small` for the license.
 */
final class Citation
{
    /**
     * @param array<string, mixed> $source
     *
     * @return list<array{text: string, url?: string, em?: bool, small?: bool}>
     */
    public static function parts(array $source, string $key = ''): array
    {
        $get = static fn (string $field): ?string => isset($source[$field]) && '' !== trim((string) $source[$field]) ? trim((string) $source[$field]) : null;
        $title = $get('title');
        $url = $get('url');
        if (null === $title) {
            $label = $get('label') ?? $key;

            return [null === $url ? ['text' => $label] : ['text' => $label, 'url' => $url]];
        }

        $kind = $get('kind');
        $parts = [];
        $add = static function (?string $text, array $extra = []) use (&$parts): void {
            if (null !== $text) {
                $parts[] = ['text' => $text, ...$extra];
            }
        };
        $linked = static fn (string $text): array => null === $url ? ['text' => $text] : ['text' => $text, 'url' => $url];
        $publisher = $get('publisher');
        if (null !== $publisher && null !== $get('place') && 'news' === $kind) {
            $publisher .= ' ('.$get('place').')';
        }

        if ('book' === $kind) {
            $add(self::sentence($get('author')));
            $parts[] = [...$linked($title), 'em' => true];
            $add('. ');
            $add(self::sentence(implode(', ', array_filter([$publisher, self::date($get('date'))]))));
        } else {
            // news, web, chat: Author. "Title". Publisher. Date.
            $add(self::sentence($get('author')));
            $parts[] = $linked('“'.$title.'”');
            $add(match ($kind) {
                'chat' => ' (chat). ',
                default => '. ',
            });
            if (null !== $publisher) {
                $parts[] = ['text' => $publisher, 'em' => 'news' === $kind || 'web' === $kind];
                $add('. ');
            }
            $add(self::sentence(self::date($get('date'))));
            if (null !== $get('page')) {
                $add(self::sentence(self::pinpoint($get('page'))));
            }
        }
        if (null !== $archive = $get('archiveUrl')) {
            $add('Archived ');
            $parts[] = ['text' => 'copy', 'url' => $archive];
            $add(null === $get('archiveDate') ? '. ' : ' of '.self::date($get('archiveDate')).'. ');
        }
        if (null !== $get('accessed')) {
            $add('Retrieved '.self::date($get('accessed')).'. ');
        }
        if (null !== $get('license')) {
            $add($get('license'), ['small' => true]);
        }
        $last = array_key_last($parts);
        $parts[$last]['text'] = rtrim($parts[$last]['text']);

        return $parts;
    }

    /** The citation as plain text, for exports and credits. */
    public static function text(array $source, string $key = ''): string
    {
        return implode('', array_column(self::parts($source, $key), 'text'));
    }

    /** "3" or "3, col. 2" becomes "p. 3", "3–5" "pp. 3–5"; anything else ("9:55 PM, Elizabeth Crowley") is kept as written. */
    public static function pinpoint(string $page): string
    {
        if (1 !== preg_match('/^\d+(\s*[-–]\s*\d+)?(?=,|$)/u', $page, $m)) {
            return $page;
        }

        return (isset($m[1]) && '' !== $m[1] ? 'pp. ' : 'p. ').$page;
    }

    /** An ISO date (2026-12-09, 2026-12, 1868) as "December 9, 2026"; anything else as written. */
    public static function date(?string $date): ?string
    {
        if (null === $date) {
            return null;
        }
        if (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) {
            return date('F j, Y', (int) mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));
        }
        if (1 === preg_match('/^(\d{4})-(\d{2})$/', $date, $m)) {
            return date('F Y', (int) mktime(0, 0, 0, (int) $m[2], 1, (int) $m[1]));
        }

        return $date;
    }

    private static function sentence(?string $text): ?string
    {
        return null === $text || '' === $text ? null : rtrim($text, '.').'. ';
    }
}
