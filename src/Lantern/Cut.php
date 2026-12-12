<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** A transition's kind, from the vocabulary's cut key plus Fountain's named transitions. */
enum Cut: string
{
    case Hard = 'hard';
    case Black = 'black';
    case Fade = 'fade';
    case Crossfade = 'crossfade';
    case Smash = 'smash';
    case Match = 'match';
    case End = 'end';
}
