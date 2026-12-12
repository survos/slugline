<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum ImageKind: string
{
    case Image = 'image';
    case Page = 'page';
    case Map = 'map';
}
