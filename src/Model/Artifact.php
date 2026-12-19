<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

/** A named piece of code at HEAD: a class-like, a function or a method. */
final readonly class Artifact
{
    /**
     * @param string $fqn `Ns\Class`, `Ns\Class::method` or `Ns\function`, no leading backslash (D10)
     * @param string $path relative to the project root
     */
    public function __construct(
        public ArtifactKind $kind,
        public string $fqn,
        public string $path,
        public int $startLine,
        public int $endLine,
        public bool $private = false, // methods only (D27)
    ) {
    }
}
