<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Rules;

use CoreCommerce\PHPStanOpenMage\Collectors\FrontendActionCollector;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags actions of frontend controllers (Mage_Core_Controller_Front_Action)
 * that write to the database without any access guard: no form key check
 * (_validateFormKey()), no customer login check (isLoggedIn(),
 * authenticate()) and no preDispatch() of the controller's own. Every
 * frontend route is public, so such an action can be triggered by anyone,
 * by a crawler or through a link on another site (CSRF).
 *
 * Only calls directly inside the action method count, for writes as well
 * as for guards: a write in a helper or model called from the action is not
 * seen. Requires OpenMage core on the scan path, so the controller's parent
 * classes can be resolved. See FrontendActionCollector for what counts as a
 * write and as a guard.
 *
 * Reported once per action, at its first write.
 *
 * @implements Rule<CollectedDataNode>
 */
final class UnguardedFrontendWriteRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $guarded = [];
        $firstWrite = [];
        foreach ($node->get(FrontendActionCollector::class) as $file => $entries) {
            foreach ($entries as [$class, $action, $kind, $line, $description]) {
                $key = strtolower($class . '::' . $action);
                if ($kind === 'guard') {
                    $guarded[$key] = true;
                } elseif (!isset($firstWrite[$key]) || $line < $firstWrite[$key][2]) {
                    $firstWrite[$key] = [$class . '::' . $action, $file, $line, $description];
                }
            }
        }

        $errors = [];
        foreach ($firstWrite as $key => [$action, $file, $line, $description]) {
            if (isset($guarded[$key])) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(sprintf(
                'Frontend action %s() writes to the database (%s) without a form key check (_validateFormKey()), '
                . 'a customer login check or a preDispatch() guard. Every frontend route is public.',
                $action,
                $description
            ))
                ->identifier('openmage.unguardedFrontendWrite')
                ->file($file)
                ->line($line)
                ->build();
        }

        return $errors;
    }
}
