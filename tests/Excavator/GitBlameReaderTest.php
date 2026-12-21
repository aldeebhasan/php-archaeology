<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Excavator;

use CodeArchaeology\Excavator\Blame;
use CodeArchaeology\Excavator\GitBlameReader;
use CodeArchaeology\Excavator\GitLogReader;
use CodeArchaeology\Model\Commit;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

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

        $blame = $this->blame('src/Billing/Invoice.php');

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

        $sources = (new GitBlameReader($this->repo))->sources(['src/Support/Money.php']);

        self::assertStringContainsString('final class Money', $sources['src/Support/Money.php']);
    }

    public function testPathsAreRelativeToAProjectInsideALargerRepo(): void
    {
        $this->repo = GitRepoBuilder::create()
            ->commit('2021-01-01', 'Alice <alice@acme.test>', ['app/src/A.php' => "<?php\nclass A {}\n"], 'Add A')
            ->build();
        $reader = new GitBlameReader($this->repo . '/app');

        self::assertSame(['src/A.php' => "<?php\nclass A {}\n"], $reader->sources(['src/A.php']));
        self::assertCount(2, $this->blame('src/A.php', '/app')->lines);
    }

    public function testWhitespaceOnlyReformatsKeepTheOriginalAge(): void
    {
        $this->repo = GitRepoBuilder::create()
            ->commit('2019-01-01', 'Alice <alice@acme.test>', ['A.php' => "<?php\nfunction a() {\nreturn 1;\n}\n"], 'Add a')
            ->commit('2024-01-01', 'Bot <bot@acme.test>', ['A.php' => "<?php\nfunction a() {\n    return 1;\n}\n"], 'Indent')
            ->build();

        self::assertSame(['Add a'], $this->subjects('A.php'));
    }

    public function testCommitsInTheIgnoreRevsFileDoNotCount(): void
    {
        $this->repo = GitRepoBuilder::create()
            ->commit('2019-01-01', 'Alice <alice@acme.test>', ['A.php' => "<?php\n\$list = array(1);\n\$more = array(2);\n"], 'Add lists')
            ->commit('2024-01-01', 'Bot <bot@acme.test>', ['A.php' => "<?php\n\$list = [1];\n\$more = [2];\n"], 'Short arrays')
            ->build();
        $style = trim((new Process(['git', 'rev-parse', 'HEAD'], $this->repo))->mustRun()->getOutput());

        self::assertSame(['Add lists', 'Short arrays'], $this->subjects('A.php'), 'without the file, the style commit owns its lines');
        file_put_contents($this->repo . '/.git-blame-ignore-revs', "# style commits\n{$style}\n");
        self::assertSame(['Add lists'], $this->subjects('A.php'));
    }

    public function testBlamesManyFilesInParallelInTheGivenOrder(): void
    {
        $this->repo = Scenarios::acme();
        $paths = ['src/Support/Money.php', 'src/Missing.php', 'src/Billing/Invoice.php'];

        $results = iterator_to_array((new GitBlameReader($this->repo))->blameAll($paths, 2));

        self::assertSame($paths, array_keys($results));
        self::assertInstanceOf(Blame::class, $results['src/Support/Money.php']);
        self::assertInstanceOf(ProcessFailedException::class, $results['src/Missing.php']);
        $invoice = $results['src/Billing/Invoice.php'];
        self::assertInstanceOf(Blame::class, $invoice);
        self::assertCount(23, $invoice->lines);
    }

    public function testReadsManySourcesAndLeavesOutWhatIsNotAFile(): void
    {
        $this->repo = Scenarios::acme();
        $files = ['src/Billing/Invoice.php', 'src/Missing.php', 'src', 'src/Support/Money.php'];

        $sources = (new GitBlameReader($this->repo))->sources($files);

        self::assertSame(['src/Billing/Invoice.php', 'src/Support/Money.php'], array_keys($sources));
        self::assertStringEndsWith("}\n", $sources['src/Billing/Invoice.php']);
        self::assertStringStartsWith('<?php', $sources['src/Support/Money.php']);
    }

    private function blame(string $path, string $subdir = ''): Blame
    {
        $result = iterator_to_array((new GitBlameReader($this->repo . $subdir))->blameAll([$path], 1))[$path];
        self::assertInstanceOf(Blame::class, $result);

        return $result;
    }

    /** @return list<string> the distinct commit subjects blamed for the file's lines */
    private function subjects(string $path): array
    {
        $blame = $this->blame($path);

        return array_values(array_unique(array_map(static fn (string $hash): string => $blame->commits[$hash]->message, $blame->lines)));
    }
}
