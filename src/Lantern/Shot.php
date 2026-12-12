<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

use Survos\Slugline\Xml\Mapping\Attr;
use Survos\Slugline\Xml\Mapping\Element;
use Survos\Slugline\Xml\Mapping\MixedContent;
use Survos\Slugline\Xml\Mapping\Ref;

/**
 * What is on screen: a picture with its caption (documentary) or the action (fiction).
 * A clipping carries the headline and the quote that gets highlighted.
 */
#[Element('shot')]
final class Shot
{
    #[Attr(pattern: Pattern::ID)] public string $id;
    /** One picture, or several for a montage, in order. */
    #[Attr(pattern: Pattern::IMG, list: true), Ref('img')] public ?array $img = null;
    #[Attr] public ?Framing $framing = null;
    #[Attr] public ?Size $size = null;
    #[Attr(pattern: Pattern::CUE, list: true), Ref('char')] public ?array $on = null;
    /** Over the shoulder of, and onto: OTS(from=BEN,to=JESS). */
    #[Attr(pattern: Pattern::CUE), Ref('char')] public ?string $from = null;
    #[Attr(pattern: Pattern::CUE), Ref('char')] public ?string $to = null;
    /** Objects the shot is on: INSERT(bumper). */
    #[Attr(pattern: Pattern::KEY, list: true), Ref('prop')] public ?array $props = null;
    #[Attr(pattern: Pattern::KEY), Ref('location')] public ?string $place = null;
    /** A secondary slugline inside the scene: EXT. MIDTOWN MANHATTAN - NIGHT. */
    #[Attr] public ?string $heading = null;
    #[Attr(pattern: Pattern::STAGE)] public ?string $stage = null;
    #[Attr(pattern: Pattern::MOVE)] public ?string $move = null;
    #[Attr(pattern: '[0-9]{1,3}(\.[0-9]+)?,[0-9]{1,3}(\.[0-9]+)?')] public ?string $focus = null;
    #[Attr(pattern: Pattern::AT)] public ?string $at = null;
    #[Attr] public ?float $dur = null;
    #[Attr] public ?float $pre = null;
    #[Attr] public ?float $ovl = null;
    #[Attr] public ?string $headline = null;
    #[Attr] public ?string $quote = null;
    #[Attr] public ?string $attribution = null;
    /** What a generated picture should show, when the text doesn't say it. */
    #[Attr] public ?string $draw = null;
    /** A production note, not shown. */
    #[Attr] public ?string $note = null;
    /** Prose, or <l> lines when the action is set out line by line (a sign, a list). @var list<string|Link|Italic|Bold|Underline|Cite|Footnote|L> */
    #[MixedContent([Link::class, Italic::class, Bold::class, Underline::class, Cite::class, Footnote::class, L::class])] public array $content = [];
}
