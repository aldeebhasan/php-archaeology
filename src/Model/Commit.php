<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

final readonly class Commit
{
    /**
     * @param string $committedAt author date as ISO-8601 UTC, `Y-m-d\TH:i:s\Z` (D6)
     * @param string $message subject line only (D8)
     */
    public function __construct(
        public string $hash,
        public string $authorName,
        public string $authorEmail,
        public string $committedAt,
        public string $message,
    ) {
    }
}
