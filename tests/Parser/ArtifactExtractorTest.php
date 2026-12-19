<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Parser;

use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Parser\ArtifactExtractor;
use PHPUnit\Framework\TestCase;

final class ArtifactExtractorTest extends TestCase
{
    public function testExtractsEveryNamedArtifactWithItsLines(): void
    {
        $source = <<<'PHP'
            <?php

            namespace Acme\Shop;

            interface Priced
            {
                public function price(): int;
            }

            trait Discounts
            {
            }

            enum Status: string
            {
                case Open = 'open';
            }

            final class Cart implements Priced
            {
                public function price(): int
                {
                    $tax = new class {
                        public function rate(): int { return 20; }
                    };

                    return array_sum(array_map(fn (int $p): int => $p, [1]));
                }

                public static function empty(): self
                {
                    return new self();
                }
            }

            function cart(): Cart
            {
                return new Cart();
            }

            PHP;

        self::assertSame(
            [
                ['interface', 'Acme\Shop\Priced', 5, 8],
                ['method', 'Acme\Shop\Priced::price', 7, 7],
                ['trait', 'Acme\Shop\Discounts', 10, 12],
                ['enum', 'Acme\Shop\Status', 14, 17],
                ['class', 'Acme\Shop\Cart', 19, 34],
                ['method', 'Acme\Shop\Cart::price', 21, 28],
                ['method', 'Acme\Shop\Cart::empty', 30, 33],
                ['function', 'Acme\Shop\cart', 36, 39],
            ],
            array_map(
                static fn (Artifact $a): array => [$a->kind->value, $a->fqn, $a->startLine, $a->endLine],
                ArtifactExtractor::extract('src/Shop/Cart.php', $source),
            ),
        );
    }

    public function testGlobalNamespaceAndPath(): void
    {
        [$artifact] = ArtifactExtractor::extract('helpers.php', "<?php\nfunction helper() {}\n");

        self::assertSame(['helpers.php', 'helper'], [$artifact->path, $artifact->fqn]);
    }

    public function testMarksPrivateMethods(): void
    {
        $artifacts = ArtifactExtractor::extract('a.php', "<?php\nclass A { private function p() {} protected function q() {} }\n");

        self::assertSame(['A' => false, 'A::p' => true, 'A::q' => false], array_column(
            array_map(static fn (Artifact $a): array => [$a->fqn, $a->private], $artifacts),
            1,
            0,
        ));
    }

    public function testThrowsOnSyntaxErrors(): void
    {
        $this->expectException(\PhpParser\Error::class);

        ArtifactExtractor::extract('broken.php', '<?php class {');
    }
}
