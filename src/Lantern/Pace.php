<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum Pace: string
{
    case XSlow = 'x-slow';
    case Slow = 'slow';
    case Medium = 'medium';
    case Fast = 'fast';
    case XFast = 'x-fast';
}
