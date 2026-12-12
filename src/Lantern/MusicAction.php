<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum MusicAction: string
{
    case In = 'in';
    case Out = 'out';
    case Play = 'play';
    case Hold = 'hold';
    case Drop = 'drop';
    case Swell = 'swell';
    case Duck = 'duck';
    case Sting = 'sting';
    case Stop = 'stop';
    case Resolve = 'resolve';
}
