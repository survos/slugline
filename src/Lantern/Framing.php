<?php

declare(strict_types=1);

namespace Survos\Slugline\Lantern;

/** What kind of shot it is, apart from its size: shot=TWO(JESS,CAROL,size=MCU) is framing TWO, size MCU. */
enum Framing: string
{
    case Two = 'TWO';
    case Ots = 'OTS';
    case Insert = 'INSERT';
    case Pov = 'POV';
    case Black = 'BLACK';
}
