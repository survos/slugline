<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** How close the camera is. */
enum Size: string
{
    case ECU = 'ECU';
    case CU = 'CU';
    case MCU = 'MCU';
    case MS = 'MS';
    case MLS = 'MLS';
    case LS = 'LS';
    case ELS = 'ELS';
}
