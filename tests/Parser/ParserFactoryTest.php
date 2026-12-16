<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Parser;

use CodeArchaeology\Parser\ParserFactory;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPUnit\Framework\TestCase;

final class ParserFactoryTest extends TestCase
{
    public function testParsesPhp82Syntax(): void
    {
        $ast = ParserFactory::create()->parse(<<<'PHP'
            <?php

            #[Attribute]
            final readonly class Point
            {
                public function __construct(public int $x) {}
            }

            enum Suit: string
            {
                case Hearts = 'h';
            }

            PHP);

        $finder = new NodeFinder();
        self::assertNotNull($ast);
        self::assertCount(1, $finder->findInstanceOf($ast, Stmt\Class_::class));
        self::assertCount(1, $finder->findInstanceOf($ast, Stmt\Enum_::class));
    }
}
