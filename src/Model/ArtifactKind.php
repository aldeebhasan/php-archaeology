<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

/** What an artifact is (D10). The value is stored in `artifacts.kind`. */
enum ArtifactKind: string
{
    case Class_ = 'class';
    case Interface_ = 'interface';
    case Trait_ = 'trait';
    case Enum_ = 'enum';
    case Function_ = 'function';
    case Method = 'method';
}
