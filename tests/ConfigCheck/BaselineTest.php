<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\Baseline;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\ConfigClassFinding;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BaselineTest extends TestCase
{
    private const ROOT = '/var/www/shop';

    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'baseline');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testRoundTripSuppressesKnownFindingsRegardlessOfLine(): void
    {
        $known = [
            $this->finding('app/code/local/Foo/Bar/etc/config.xml', 10, 'admin_foo', 'adminRouter'),
            $this->finding('app/design/frontend/x/default/template/a.phtml', 3, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod'),
            $this->finding('app/design/frontend/x/default/template/a.phtml', 7, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod'),
        ];
        Baseline::fromFindings($known, self::ROOT)->write($this->file);

        $baseline = Baseline::load($this->file);
        self::assertSame(3, $baseline->count());

        $moved = [
            $this->finding('app/code/local/Foo/Bar/etc/config.xml', 25, 'admin_foo', 'adminRouter'),
            $this->finding('app/design/frontend/x/default/template/a.phtml', 4, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod'),
            $this->finding('app/design/frontend/x/default/template/a.phtml', 9, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod'),
        ];
        self::assertSame([[], []], $baseline->apply($moved, self::ROOT));
    }

    public function testReportsNewFindingsBeyondTheCount(): void
    {
        $template = 'app/design/frontend/x/default/template/a.phtml';
        Baseline::fromFindings([$this->finding($template, 3, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod')], self::ROOT)
            ->write($this->file);

        $extra = $this->finding($template, 8, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod');
        $other = $this->finding('app/code/local/Foo/Baz/etc/config.xml', 5, 'admin_baz', 'adminRouter');
        [$new, $unmatched] = Baseline::load($this->file)->apply([
            $this->finding($template, 3, 'Mage_Core_Block_Abstract::urlEscape', 'templateMethod'),
            $extra,
            $other,
        ], self::ROOT);

        self::assertSame([$extra, $other], $new);
        self::assertSame([], $unmatched);
    }

    public function testReportsEntriesThatNoLongerMatch(): void
    {
        Baseline::fromFindings([
            $this->finding('app/code/local/Foo/Bar/etc/config.xml', 10, 'admin_foo', 'adminRouter'),
            $this->finding('app/code/local/Foo/Bar/etc/config.xml', 10, 'admin_foo', 'adminRouter'),
        ], self::ROOT)->write($this->file);

        [$new, $unmatched] = Baseline::load($this->file)->apply([
            $this->finding('app/code/local/Foo/Bar/etc/config.xml', 10, 'admin_foo', 'adminRouter'),
        ], self::ROOT);

        self::assertSame([], $new);
        self::assertSame(['app/code/local/Foo/Bar/etc/config.xml: adminRouter "admin_foo" (1 of 2 no longer found)'], $unmatched);
    }

    public function testRejectsInvalidFile(): void
    {
        file_put_contents($this->file, '{"findings": [{"file": "a"}]}');

        $this->expectException(RuntimeException::class);
        Baseline::load($this->file);
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(RuntimeException::class);
        Baseline::load($this->file . '-missing');
    }

    private function finding(string $relativeFile, int $line, string $value, string $kind): ConfigClassFinding
    {
        return new ConfigClassFinding(self::ROOT . '/' . $relativeFile, $line, $value, $kind, 'note');
    }
}
