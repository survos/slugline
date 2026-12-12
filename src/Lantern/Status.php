<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum Status: string
{
    case Draft = 'draft';
    case Review = 'review';
    case Final = 'final';
}
