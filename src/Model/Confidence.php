<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

/** How sure we are that a fossil is dead code (D13). */
enum Confidence: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
}
