<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** How a line ends. */
enum End: string
{
    case Full = 'full';
    case Trail = 'trail';
    case Cutoff = 'cutoff';
}
