<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use CodeArchaeology\Model\Commit;

final readonly class GitLog
{
    /**
     * @param list<Commit> $commits newest first
     * @param array<string, int> $churn path => number of commits that touched it (D7)
     */
    public function __construct(
        public array $commits,
        public array $churn,
    ) {
    }
}
