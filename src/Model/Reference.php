<?php

declare(strict_types=1);

namespace CodeArchaeology\Model;

/** One use of a name in the source, resolved statically (D11). */
final readonly class Reference
{
    /**
     * @param ?string $fromFqn the innermost enclosing artifact (D10), null at file level
     * @param string $toFqn `Ns\X`, `Ns\X::m`, `::m` (any method m), a function name,
     *                      or for `dynamic`: `*` (some class), `*::` (some method) or `*()` (some callable) (D27)
     * @param string $kind call|method|property|static|new|extends|implements|use_trait|type_hint|instanceof|callable|dynamic|string
     */
    public function __construct(
        public ?string $fromFqn,
        public string $toFqn,
        public string $kind,
    ) {
    }
}
