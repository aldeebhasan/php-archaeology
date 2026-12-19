<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

/** An artifact nothing references that has not changed for a long time: probably dead code. */
final readonly class Fossil
{
    public function __construct(
        public Artifact $artifact,
        public string $lastChangedAt,
        public Confidence $confidence,
    ) {
    }
}
