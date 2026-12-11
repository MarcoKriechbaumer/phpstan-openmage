<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Tests\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\ConfigCheck\RegistryLoader;
use CoreCommerce\PHPStanOpenMage\ConfigCheck\TemplateMethodChecker;
use PHPUnit\Framework\TestCase;

final class TemplateMethodCheckerTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../data/templates/removed-methods.phtml';

    public function testFindsRemovedBlockAndHelperMethods(): void
    {
        $checker = new TemplateMethodChecker([
            'Mage_Core_Block_Abstract::htmlEscape' => 'Removed in 20.17.0.',
            'Mage_Core_Block_Abstract::urlEscape' => 'Removed in 20.17.0.',
            'Mage_Core_Helper_Abstract::htmlEscape' => 'Removed in 20.17.0.',
            'Mage_Core_Helper_Abstract::urlEscape' => 'Removed in 20.17.0.',
            'Mage_Catalog_Model_Product::htmlEscape' => 'Other class, ignored.',
        ]);

        $findings = $checker->checkFile(self::TEMPLATE);

        self::assertSame(
            [
                [2, 'Mage_Core_Block_Abstract::htmlEscape'],
                [3, 'Mage_Core_Block_Abstract::urlEscape'],
                [4, 'Mage_Core_Helper_Abstract::htmlEscape'],
                [5, 'Mage_Core_Helper_Abstract::urlEscape'],
                [6, 'Mage_Core_Block_Abstract::HtmlEscape'],
            ],
            array_map(static fn ($finding) => [$finding->line, $finding->value], $findings),
        );
        self::assertSame('templateMethod', $findings[0]->kind);
        self::assertStringStartsWith('Removed in 20.17.0. In a template', $findings[0]->note);
    }

    public function testShippedRegistryCoversHtmlEscape(): void
    {
        $registry = RegistryLoader::load(dirname(__DIR__, 2));
        $findings = (new TemplateMethodChecker($registry['removedMethods']))->checkFile(self::TEMPLATE);

        self::assertCount(5, $findings);
    }

    public function testLocalOverrideRemovesReaddedMethodsOnly(): void
    {
        $registry = [
            'Mage_Core_Block_Abstract::htmlEscape' => 'Removed.',
            'Mage_Core_Block_Abstract::urlEscape' => 'Removed.',
            'Mage_Core_Helper_Abstract::htmlEscape' => 'Removed.',
            'Mage_Catalog_Model_Product::foo' => 'Removed.',
        ];

        self::assertSame(
            [
                'Mage_Core_Block_Abstract::urlEscape' => 'Removed.',
                'Mage_Core_Helper_Abstract::htmlEscape' => 'Removed.',
                'Mage_Catalog_Model_Product::foo' => 'Removed.',
            ],
            TemplateMethodChecker::withoutLocalOverrides($registry, __DIR__ . '/../data/override-root'),
        );
        self::assertSame($registry, TemplateMethodChecker::withoutLocalOverrides($registry, '/nonexistent'));
    }

    public function testEmptyRegistryProducesNoFindings(): void
    {
        self::assertSame([], (new TemplateMethodChecker([]))->checkFile(self::TEMPLATE));
    }

    public function testUnreadableFileProducesNoFindingsInsteadOfThrowing(): void
    {
        self::assertSame([], (new TemplateMethodChecker([]))->checkFile(__DIR__ . '/../data/templates/does-not-exist.phtml'));
    }
}
