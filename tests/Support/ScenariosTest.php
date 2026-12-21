<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Support;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ScenariosTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
    }

    protected function tearDown(): void
    {
        GitRepoBuilder::remove($this->repo);
    }

    public function testAcmeHistoryHasTheScriptedDatesAndAuthors(): void
    {
        self::assertSame([
            '2024-05-30T12:00:00+00:00|2024-05-30T12:00:00+00:00|Carol|carol@acme.test|Invoice totals',
            '2023-11-05T12:00:00+00:00|2023-11-05T12:00:00+00:00|Bob|bob@acme.test|Invoice discounts',
            '2022-03-20T12:00:00+00:00|2022-03-20T12:00:00+00:00|Carol|carol@acme.test|Add cart',
            '2020-09-01T12:00:00+00:00|2020-09-01T12:00:00+00:00|Alice|alice@acme.test|Add tax to invoices',
            '2019-06-10T12:00:00+00:00|2019-06-10T12:00:00+00:00|Bob|bob@acme.test|Add invoices',
            '2018-01-15T12:00:00+00:00|2018-01-15T12:00:00+00:00|Alice|alice@acme.test|Initial import',
        ], str_replace('Z|', '+00:00|', $this->lines('log', '--format=%aI|%cI|%an|%ae|%s'))); // newer git prints UTC as Z
    }

    public function testAcmeChurnMatchesTheDocumentedFacts(): void
    {
        $churn = array_count_values(array_filter($this->lines('log', '--format=', '--name-only')));

        self::assertSame(4, $churn['src/Billing/Invoice.php']);
        self::assertSame(1, $churn['src/Support/Money.php']);
        self::assertSame('main', $this->lines('branch', '--show-current')[0]);
    }

    public function testRejectsAMalformedAuthor(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        GitRepoBuilder::create()->commit('2020-01-01', 'no-email', [], 'x')->build();
    }

    /** @return list<string> */
    private function lines(string ...$args): array
    {
        return explode("\n", trim((new Process(['git', ...$args], $this->repo))->mustRun()->getOutput()));
    }
}
