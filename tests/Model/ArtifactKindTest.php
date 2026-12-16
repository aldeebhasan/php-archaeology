<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Model;

use CodeArchaeology\Model\ArtifactKind;
use PHPUnit\Framework\TestCase;

final class ArtifactKindTest extends TestCase
{
    public function testValuesMatchTheArtifactsKindColumn(): void
    {
        self::assertSame(
            ['class', 'interface', 'trait', 'enum', 'function', 'method'],
            array_map(static fn (ArtifactKind $k): string => $k->value, ArtifactKind::cases()),
        );
    }
}
