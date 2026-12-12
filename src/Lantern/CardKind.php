<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum CardKind: string
{
    case Title = 'title';
    case LowerThird = 'lower-third';
    case Credits = 'credits';
}
