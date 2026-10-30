<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Excavator;

use CodeArchaeology\Excavator\GitBlameReader;
use CodeArchaeology\Excavator\GitLogReader;
use CodeArchaeology\Model\Commit;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class GitBlameReaderTest extends TestCase
{
    private ?string $repo = null;

    protected function tearDown(): void
    {
        if ($this->repo !== null) {
            GitRepoBuilder::remove($this->repo);
        }
    }

    public function testMapsEveryAcmeInvoiceLineToTheCommitThatLastChangedIt(): void
    {
        $this->repo = Scenarios::acme();
        $subjects = [];
        foreach ((new GitLogReader($this->repo))->read()->commits as $commit) {
            $subjects[$commit->hash] = $commit->message;
        }

        $blame = (new GitBlameReader($this->repo))->blame('src/Billing/Invoice.php');

        $born = 'Add invoices';
        $tax = 'Add tax to invoices';
        $discount = 'Invoice discounts';
        self::assertSame([
            1 => $born, $born, $born, $born, $born, $born, $born, $born, $born, $born,
            11 => 'Invoice totals', // total() body: a method changed after its class was born
            12 => $born,
            13 => $tax, $tax, $tax, $tax, $tax,
            18 => $discount, $discount, $discount, $discount, $discount,
            23 => $born,
        ], array_map(static fn (string $hash): string => $subjects[$hash], $blame->lines));

        self::assertEquals(
            new Commit($blame->lines[11], 'Carol', 'carol@acme.test', '2024-05-30T12:00:00Z', 'Invoice totals'),
            $blame->commits[$blame->lines[11]],
        );
        self::assertCount(4, $blame->commits);
    }

    public function testSourceIsTheHeadVersionNotTheWorkingTree(): void
    {
        $this->repo = Scenarios::acme();
        file_put_contents($this->repo . '/src/Support/Money.php', '<?php // uncommitted edit');

        $source = (new GitBlameReader($this->repo))->source('src/Support/Money.php');

        self::assertStringContainsString('final class Money', $source);
    }

    public function testPathsAreRelativeToAProjectInsideALargerRepo(): void
    {
        $this->repo = GitRepoBuilder::create()
            ->commit('2021-01-01', 'Alice <alice@acme.test>', ['app/src/A.php' => "<?php\nclass A {}\n"], 'Add A')
            ->build();
        $reader = new GitBlameReader($this->repo . '/app');

        self::assertSame("<?php\nclass A {}\n", $reader->source('src/A.php'));
        self::assertCount(2, $reader->blame('src/A.php')->lines);
    }
}
