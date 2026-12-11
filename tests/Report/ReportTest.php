<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\Report;

use CoreCommerce\PHPStanOpenMage\Report\Comparison;
use CoreCommerce\PHPStanOpenMage\Report\ReportBuilder;
use CoreCommerce\PHPStanOpenMage\Report\ReportWriter;
use CoreCommerce\PHPStanOpenMage\Report\TerminalSummary;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    private const ROOT = __DIR__ . '/../data/report';

    /**
     * PHPStan JSON as produced in a container that mounts the shop at /shop.
     *
     * @return array<mixed>
     */
    private static function phpstanResult(): array
    {
        $message = static fn (string $identifier, int $line, string $text): array => ['message' => $text, 'line' => $line, 'identifier' => $identifier];

        return ['files' => [
            '/shop/app/code/local/Acme/Shop/controllers/IndexController.php' => ['messages' => [
                $message('openmage.unguardedFrontendWrite', 7, 'Frontend action writes.'),
                $message('staticMethod.notFound', 8, 'Call to an undefined static method X::missingMethod().'),
                $message('method.notFound', 7, 'Generic noise, left out.'),
            ]],
            '/shop/app/code/community/Foo/Legacy/Model/Thing.php' => ['messages' => [
                $message('class.notFound', 3, 'Class Foo_Legacy_Model_Thing extends unknown class Foo_Legacy_Model_Unknown.'),
                $message('class.notFound', 5, 'Parameter $x has invalid type Unknown.'),
                $message('openmage.loadInLoop', 8, 'Avoid calling load() inside a loop.'),
            ]],
            '/shop/app/code/local/Acme/Old/Model/Thing.php' => ['messages' => [
                $message('openmage.loadInLoop', 8, 'Avoid calling load() inside a loop.'),
            ]],
        ]];
    }

    /**
     * @return list<array<string, string>>
     */
    private static function rows(): array
    {
        $builder = new ReportBuilder(self::ROOT);
        $rows = [
            ...$builder->fromPhpstan(self::phpstanResult()),
            ...$builder->fromCheck([['file' => 'app/code/local/Acme/Shop/etc/config.xml', 'line' => 12, 'value' => 'acme', 'kind' => 'adminRouter', 'note' => 'Own admin frontName.']]),
        ];
        usort($rows, ReportWriter::sorter($rows));

        return $rows;
    }

    public function testBuildsRowsWithOwnerContextGroupAndCode(): void
    {
        $byLocation = [];
        foreach (self::rows() as $row) {
            $byLocation[$row['rule'] . ' ' . $row['location']] = $row;
        }

        self::assertSame([
            'openmage.unguardedFrontendWrite app/code/local/Acme/Shop/controllers/IndexController.php:7',
            'check.adminRouter app/code/local/Acme/Shop/etc/config.xml:12',
            // Acme has more findings than Foo, so they come first.
            'openmage.loadInLoop app/code/local/Acme/Old/Model/Thing.php:8',
            'openmage.loadInLoop app/code/community/Foo/Legacy/Model/Thing.php:8',
            'class.notFound app/code/community/Foo/Legacy/Model/Thing.php:3',
            'staticMethod.notFound app/code/local/Acme/Shop/controllers/IndexController.php:8',
        ], array_keys($byLocation));

        $write = $byLocation['openmage.unguardedFrontendWrite app/code/local/Acme/Shop/controllers/IndexController.php:7'];
        self::assertSame('Acme', $write['owner']);
        self::assertSame('frontend or shared', $write['context']);
        self::assertSame('security', $write['category']);
        self::assertSame("Mage::getModel('acme_shop/item')->save();", $write['code']);
        self::assertSame(ReportBuilder::GROUP_OPENMAGE, $write['group']);

        self::assertSame('Foo', $byLocation['openmage.loadInLoop app/code/community/Foo/Legacy/Model/Thing.php:8']['owner']);
        self::assertSame(ReportBuilder::GROUP_INACTIVE, $byLocation['openmage.loadInLoop app/code/local/Acme/Old/Model/Thing.php:8']['group']);
        self::assertSame(ReportBuilder::GROUP_GENERIC, $byLocation['class.notFound app/code/community/Foo/Legacy/Model/Thing.php:3']['group']);
        self::assertSame('acme: Own admin frontName.', $byLocation['check.adminRouter app/code/local/Acme/Shop/etc/config.xml:12']['message']);
    }

    public function testReadsInactiveModulesAndIgnoresComments(): void
    {
        self::assertSame(['Acme_Old'], (new ReportBuilder(self::ROOT))->inactiveModules());
    }

    public function testComparisonMatchesByCodeLineNotByLineNumber(): void
    {
        $rows = self::rows();
        $baseline = $rows;
        // Same finding, shifted by edits above it: not new.
        $baseline[0]['location'] = (string) preg_replace('/:\d+$/', ':3', $baseline[0]['location']);
        // A finding that was fixed since.
        $baseline[] = ['rule' => 'openmage.loadInLoop', 'owner' => 'Acme', 'context' => 'other', 'location' => 'app/code/local/Acme/Shop/Model/Gone.php:5', 'code' => '$x->load($id);', 'message' => '', 'group' => 'openmage'];
        // The adminRouter finding is new.
        unset($baseline[1]);

        $comparison = Comparison::compare($rows, array_values($baseline));

        self::assertSame([1 => true], $comparison->newIndexes);
        self::assertCount(1, $comparison->gone);
        self::assertSame(['check.adminRouter' => 1, 'openmage.loadInLoop' => -1], $comparison->delta);
        self::assertFalse($comparison->openMageOnly);
    }

    public function testBaselineWithoutGroupColumnComparesOpenMageFindingsOnly(): void
    {
        $rows = self::rows();
        $comparison = Comparison::compare($rows, [['rule' => 'openmage.loadInLoop', 'location' => 'x.php:1', 'code' => 'y']]);

        self::assertTrue($comparison->openMageOnly);
        foreach ($comparison->new as $row) {
            self::assertStringStartsWith('openmage.', $row['rule']);
        }
    }

    public function testCsvRoundTrip(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'report');
        self::assertIsString($file);
        $rows = self::rows();
        ReportWriter::writeCsv($file, $rows);
        $read = ReportWriter::readCsv($file);
        unlink($file);

        self::assertCount(count($rows), $read);
        self::assertSame([], Comparison::compare($rows, $read)->new);
        self::assertSame([], Comparison::compare($rows, $read)->gone);
    }

    public function testHtmlEmbedsTheDataSafely(): void
    {
        $rows = self::rows();
        $rows[0]['code'] = '</script><script>alert(1)</script>';
        $html = ReportWriter::html('Title', '2026-01-01 00:00', null, $rows, [], [], ['Acme_Old']);

        self::assertStringNotContainsString('/*DATA*/null', $html);
        self::assertStringNotContainsString('</script><script>alert(1)', $html);
        self::assertSame(1, substr_count($html, '</script>'));
        self::assertStringContainsString('\\u003C\\/script\\u003E', $html);
    }

    public function testTerminalSummary(): void
    {
        $rows = self::rows();
        $baseline = array_slice($rows, 1);
        $output = TerminalSummary::render('Title', '2026-01-01 00:00', $rows, ['Acme_Old'], Comparison::compare($rows, $baseline), 'old.csv', false, false);

        self::assertStringContainsString('SECURITY', $output);
        self::assertMatchesRegularExpression('/unguardedFrontendWrite\s+1\s+\+1  Acme 1/', $output);
        self::assertStringContainsString('+ 1 findings in 1 inactive modules, not counted', $output);
        self::assertStringContainsString('Compared with old.csv: 1 new, 0 gone', $output);
        self::assertStringNotContainsString("\033[", $output);
    }

    public function testMarksFindingsThatOnlyBreakOnUpgrade(): void
    {
        $builder = new ReportBuilder(self::ROOT, '20.16.0');
        $rows = $builder->fromCheck([
            ['file' => 'app/code/local/Acme/Shop/etc/config.xml', 'line' => 3, 'value' => 'Mage_Later_Class', 'kind' => 'class', 'note' => 'Removed in 20.17.0.'],
            ['file' => 'app/code/local/Acme/Shop/etc/config.xml', 'line' => 5, 'value' => 'Mage_Gone_Class', 'kind' => 'class', 'note' => 'Removed in 20.0.1.'],
        ]);

        self::assertSame(['20.17.0', ''], array_column($rows, 'upgrade'));
        self::assertStringContainsString('breaks on upgrade to 20.17.0', ReportWriter::markdown('Title', '2026-01-01 00:00', $rows, []));
        self::assertStringContainsString(
            '1 of them only break on upgrade, the installed OpenMage 20.16.0',
            TerminalSummary::render('Title', '2026-01-01 00:00', $rows, [], null, null, false, false, '20.16.0'),
        );
    }
}
