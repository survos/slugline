<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

enum RemarkKind: string
{
    case Note = 'note';
    case Boneyard = 'boneyard';
}
