<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Support;

use CodeArchaeology\Command\ExcavateCommand;
use CodeArchaeology\Storage\Database;
use Symfony\Component\Console\Tester\CommandTester;

/** Shared scripted repos. Phases 2–4 assert against the facts documented here, so change them only together. */
final class Scenarios
{
    private const ALICE = 'Alice <alice@acme.test>';
    private const BOB = 'Bob <bob@acme.test>';
    private const CAROL = 'Carol <carol@acme.test>';

    /**
     * Six commits, 2018–2024, three authors. All dates are 12:00 UTC.
     *
     * | # | Date       | Author | Subject             | Files                                                                  |
     * |---|------------|--------|---------------------|------------------------------------------------------------------------|
     * | 1 | 2018-01-15 | Alice  | Initial import      | README.md, src/Support/Money.php, src/Legacy/FaxGateway.php            |
     * | 2 | 2019-06-10 | Bob    | Add invoices        | src/Billing/Invoice.php                                                |
     * | 3 | 2020-09-01 | Alice  | Add tax to invoices | src/Billing/Invoice.php                                                |
     * | 4 | 2022-03-20 | Carol  | Add cart            | src/Shop/Cart.php, src/Http/Controllers/HomeController.php             |
     * | 5 | 2023-11-05 | Bob    | Invoice discounts   | src/Billing/Invoice.php                                                |
     * | 6 | 2024-05-30 | Carol  | Invoice totals      | src/Billing/Invoice.php, vendor/acme/lib/Helper.php                    |
     *
     * Facts:
     * - Churn: Invoice.php 4 (the erosion zone); every other file 1.
     * - Dead class: `Acme\Legacy\FaxGateway` — nothing references it, last changed 2018-01-15.
     * - Heavily used old class: `Acme\Support\Money` — born and last changed 2018-01-15 (Alice only),
     *   referenced from other classes at HEAD 8 times (Invoice: 3 return types + 3 `new`; Cart: return type + `Money::zero()`),
     *   comfortably above `living_fossil_min_refs` = 5.
     * - Method changed after its class was born: `Acme\Billing\Invoice::total` — class born 2019-06-10 (Bob),
     *   `total` body line last changed 2024-05-30 (Carol). `Invoice` has 3 authors.
     * - Entry point: `Acme\Http\Controllers\HomeController` is unreferenced; only an `entry_points` match keeps it off the fossil list.
     * - Not dug by default config: README.md (not .php), vendor/acme/lib/Helper.php (excluded).
     */
    /** Runs a full `excavate` in $repo (as a host project with $config as its archaeology.php) and opens the dig. */
    public static function dig(string $repo, string $config = '<?php return [];'): Database
    {
        file_put_contents($repo . '/composer.json', '{}');
        file_put_contents($repo . '/archaeology.php', $config);
        $cwd = (string) getcwd();
        chdir($repo);
        try {
            (new CommandTester(new ExcavateCommand()))->execute([]);
        } finally {
            chdir($cwd);
        }

        return Database::open($repo . '/.archaeology/dig.sqlite');
    }

    public static function acme(): string
    {
        return GitRepoBuilder::create()
            ->commit('2018-01-15', self::ALICE, [
                'README.md' => "# Acme\n",
                'src/Support/Money.php' => <<<'PHP'
                    <?php

                    namespace Acme\Support;

                    final class Money
                    {
                        public function __construct(public int $cents)
                        {
                        }

                        public static function zero(): self
                        {
                            return new self(0);
                        }
                    }

                    PHP,
                'src/Legacy/FaxGateway.php' => <<<'PHP'
                    <?php

                    namespace Acme\Legacy;

                    final class FaxGateway
                    {
                        public function send(string $number): bool
                        {
                            return false;
                        }
                    }

                    PHP,
            ], 'Initial import')
            ->commit('2019-06-10', self::BOB, ['src/Billing/Invoice.php' => self::invoice(
                total: 'return new Money(100);',
            )], 'Add invoices')
            ->commit('2020-09-01', self::ALICE, ['src/Billing/Invoice.php' => self::invoice(
                total: 'return new Money(100);',
                tax: true,
            )], 'Add tax to invoices')
            ->commit('2022-03-20', self::CAROL, [
                'src/Shop/Cart.php' => <<<'PHP'
                    <?php

                    namespace Acme\Shop;

                    use Acme\Support\Money;

                    final class Cart
                    {
                        public function total(): Money
                        {
                            return Money::zero();
                        }
                    }

                    PHP,
                'src/Http/Controllers/HomeController.php' => <<<'PHP'
                    <?php

                    namespace Acme\Http\Controllers;

                    final class HomeController
                    {
                        public function index(): string
                        {
                            return 'home';
                        }
                    }

                    PHP,
            ], 'Add cart')
            ->commit('2023-11-05', self::BOB, ['src/Billing/Invoice.php' => self::invoice(
                total: 'return new Money(100);',
                tax: true,
                discount: true,
            )], 'Invoice discounts')
            ->commit('2024-05-30', self::CAROL, [
                'src/Billing/Invoice.php' => self::invoice(
                    total: 'return new Money($this->tax()->cents + 100 - $this->discount()->cents);',
                    tax: true,
                    discount: true,
                ),
                'vendor/acme/lib/Helper.php' => "<?php\n\nnamespace Acme\\Lib;\n\nfinal class Helper\n{\n}\n",
            ], 'Invoice totals')
            ->build();
    }

    private static function invoice(string $total, bool $tax = false, bool $discount = false): string
    {
        $methods = "    public function total(): Money\n    {\n        {$total}\n    }\n";
        if ($tax) {
            $methods .= "\n    public function tax(): Money\n    {\n        return new Money(20);\n    }\n";
        }
        if ($discount) {
            $methods .= "\n    public function discount(): Money\n    {\n        return new Money(5);\n    }\n";
        }

        return "<?php\n\nnamespace Acme\\Billing;\n\nuse Acme\\Support\\Money;\n\nfinal class Invoice\n{\n{$methods}}\n";
    }
}
