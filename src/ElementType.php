<?php

declare(strict_types=1);

namespace Survos\Slugline;

enum ElementType: string
{
    case Action = 'action';
    case Dialogue = 'dialogue';
    case Parenthetical = 'parenthetical';
    case Section = 'section';
    case Synopsis = 'synopsis';
    case Transition = 'transition';

    public function isSpoken(): bool
    {
        return self::Dialogue === $this || self::Parenthetical === $this;
    }
}
