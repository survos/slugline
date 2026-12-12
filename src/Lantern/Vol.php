<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** Prosody volume, SSML. */
enum Vol: string
{
    case XSoft = 'x-soft';
    case Soft = 'soft';
    case Medium = 'medium';
    case Loud = 'loud';
    case XLoud = 'x-loud';
}
