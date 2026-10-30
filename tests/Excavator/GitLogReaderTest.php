<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Excavator;

use CodeArchaeology\Excavator\GitLogReader;
use CodeArchaeology\Model\Commit;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class GitLogReaderTest extends TestCase
{
    public function testParsesCapturedOutput(): void
    {
        // Newest first, as git prints it: a merge (no files), an empty commit, a unicode subject, a plain commit.
        $output = "\x1e" . "m3rg3\x1fBob\x1fbob@x\x1f2024-05-30T14:00:00+02:00\x1fMerge branch 'feature'\n"
            . "\x1e" . "3mpty\x1fCarol\x1fcarol@x\x1f2023-01-01T00:00:00-05:00\x1fEmpty commit\n"
            . "\x1e" . "un1c0de\x1fJosé Müller\x1fjose@x\x1f2020-02-02T12:00:00+00:00\x1fFix café ☕ rendering\n\n"
            . "src/Café.php\nsrc/A.php\n"
            . "\x1e" . "f1rst\x1fAlice\x1falice@x\x1f2019-01-01T12:00:00+00:00\x1fInitial\n\n"
            . "src/A.php\nREADME.md\n";

        $log = GitLogReader::parse($output);

        self::assertEquals([
            new Commit('m3rg3', 'Bob', 'bob@x', '2024-05-30T12:00:00Z', "Merge branch 'feature'"),
            new Commit('3mpty', 'Carol', 'carol@x', '2023-01-01T05:00:00Z', 'Empty commit'),
            new Commit('un1c0de', 'José Müller', 'jose@x', '2020-02-02T12:00:00Z', 'Fix café ☕ rendering'),
            new Commit('f1rst', 'Alice', 'alice@x', '2019-01-01T12:00:00Z', 'Initial'),
        ], $log->commits);
        self::assertSame(['src/Café.php' => 1, 'src/A.php' => 2, 'README.md' => 1], $log->churn);
    }

    public function testParsesEmptyOutput(): void
    {
        $log = GitLogReader::parse('');

        self::assertSame([], $log->commits);
        self::assertSame([], $log->churn);
    }

    public function testReadsAcme(): void
    {
        $repo = Scenarios::acme();

        try {
            $log = (new GitLogReader($repo))->read();
        } finally {
            GitRepoBuilder::remove($repo);
        }

        self::assertCount(6, $log->commits);
        self::assertSame('2024-05-30T12:00:00Z', $log->commits[0]->committedAt);
        self::assertSame('Carol', $log->commits[0]->authorName);
        self::assertSame('Invoice totals', $log->commits[0]->message);
        self::assertSame('2018-01-15T12:00:00Z', $log->commits[5]->committedAt);
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $log->commits[5]->hash);
        self::assertSame(4, $log->churn['src/Billing/Invoice.php']);
        self::assertSame(1, $log->churn['src/Support/Money.php']);
        self::assertSame(1, $log->churn['vendor/acme/lib/Helper.php']);
    }
}
