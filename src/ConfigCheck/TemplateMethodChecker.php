<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds calls to removed block and helper methods in .phtml templates.
 *
 * PHPStan does not analyse templates by default, and $this is untyped there,
 * so openmage.removedMethod never sees them. Yet that is where calls like
 * $this->htmlEscape() live, and where they fail worst:
 * Mage_Core_Block_Template::fetchView() catches the Throwable, so outside
 * developer mode the block renders empty, with nothing logged unless
 * dev/log/active is on.
 *
 * Checked receivers, read from the token stream:
 * - $this->method(...)              against methods removed from
 *                                    Mage_Core_Block_Abstract / _Template
 * - ...helper(...)->method(...)      (Mage::helper() or $this->helper())
 *                                    against methods removed from
 *                                    Mage_Core_Helper_Abstract
 * Only the base classes count: every template block and helper extends them,
 * so a method removed there is gone everywhere unless a module re-adds it.
 * A common fix is a local override of the base class that re-adds the
 * method (app/code/local/Mage/Core/Block/Abstract.php); withoutLocalOverrides()
 * drops those methods from the registry before checking.
 */
final class TemplateMethodChecker
{
    private const BLOCK_CLASSES = ['Mage_Core_Block_Abstract', 'Mage_Core_Block_Template'];
    private const HELPER_CLASSES = ['Mage_Core_Helper_Abstract'];

    /** @var array<string, array{class: string, note: string}> lower-cased method name => registry entry */
    private array $blockMethods;

    /** @var array<string, array{class: string, note: string}> */
    private array $helperMethods;

    /**
     * @param array<string, string> $removedMethods "Class::method" => note, as in config/removed-methods.neon
     */
    public function __construct(array $removedMethods)
    {
        $this->blockMethods = self::methodsOf($removedMethods, self::BLOCK_CLASSES);
        $this->helperMethods = self::methodsOf($removedMethods, self::HELPER_CLASSES);
    }

    /**
     * Drops registry entries that the installation re-adds through a local
     * override of the core class (app/code/local/Mage/Core/Block/Abstract.php
     * declaring htmlEscape(), for example).
     *
     * @param array<string, string> $removedMethods
     * @return array<string, string>
     */
    public static function withoutLocalOverrides(array $removedMethods, string $magentoRoot): array
    {
        $sources = [];
        foreach ([...self::BLOCK_CLASSES, ...self::HELPER_CLASSES] as $class) {
            $file = $magentoRoot . '/app/code/local/' . str_replace('_', '/', $class) . '.php';
            $sources[$class] = is_file($file) ? (string) file_get_contents($file) : '';
        }

        return array_filter(
            $removedMethods,
            static function (string $key) use ($sources): bool {
                $parts = explode('::', $key, 2);
                if (count($parts) !== 2 || ($sources[$parts[0]] ?? '') === '') {
                    return true;
                }

                return preg_match('/function\s+&?' . preg_quote($parts[1], '/') . '\s*\(/i', $sources[$parts[0]]) !== 1;
            },
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return ConfigClassFinding[]
     */
    public function checkFile(string $filePath): array
    {
        $code = @file_get_contents($filePath);
        if ($code === false) {
            return [];
        }

        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn (\PhpToken $token): bool => !$token->isIgnorable(),
        ));

        $findings = [];
        foreach ($tokens as $i => $token) {
            if ($i < 2
                || !$token->is(T_STRING)
                || !$tokens[$i - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
                || !(isset($tokens[$i + 1]) && $tokens[$i + 1]->text === '(')
            ) {
                continue;
            }

            $method = strtolower($token->text);
            $receiver = $tokens[$i - 2];

            $entry = null;
            if ($receiver->is(T_VARIABLE) && $receiver->text === '$this') {
                $entry = $this->blockMethods[$method] ?? null;
            } elseif ($receiver->text === ')' && self::isHelperCall($tokens, $i - 2)) {
                $entry = $this->helperMethods[$method] ?? null;
            }

            if ($entry === null) {
                continue;
            }

            $findings[] = new ConfigClassFinding(
                $filePath,
                $token->line,
                $entry['class'] . '::' . $token->text,
                'templateMethod',
                rtrim($entry['note'], '.') . '. In a template the call throws inside fetchView(), so outside developer mode the block renders empty.',
            );
        }

        return $findings;
    }

    /**
     * Whether the ")" at $closeIndex closes a call to a method or function
     * named helper.
     *
     * @param list<\PhpToken> $tokens
     */
    private static function isHelperCall(array $tokens, int $closeIndex): bool
    {
        $depth = 0;
        for ($j = $closeIndex; $j >= 0; $j--) {
            if ($tokens[$j]->text === ')') {
                $depth++;
            } elseif ($tokens[$j]->text === '(') {
                $depth--;
                if ($depth === 0) {
                    return $j > 0
                        && $tokens[$j - 1]->is(T_STRING)
                        && strtolower($tokens[$j - 1]->text) === 'helper';
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $removedMethods
     * @param list<string> $classes
     * @return array<string, array{class: string, note: string}>
     */
    private static function methodsOf(array $removedMethods, array $classes): array
    {
        $result = [];
        foreach ($removedMethods as $key => $note) {
            $parts = explode('::', $key, 2);
            if (count($parts) === 2 && in_array($parts[0], $classes, true)) {
                $result[strtolower($parts[1])] = ['class' => $parts[0], 'note' => $note];
            }
        }

        return $result;
    }
}
