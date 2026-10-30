<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use CodeArchaeology\Model\Commit;

final readonly class Blame
{
    /**
     * @param array<int, string> $lines line number (1-based) => commit hash
     * @param array<string, Commit> $commits hash => commit, built from the porcelain author fields
     */
    public function __construct(
        public array $lines,
        public array $commits,
    ) {
    }
}
