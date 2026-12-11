<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * A single finding of the standalone checkers: in config.xml a reference to a
 * class or factory alias that no longer exists in OpenMage core (kind
 * "class" / "alias"), an observer that can never fire because of its scope
 * (kind "areaEvent"), an observer for an event core no longer dispatches (kind
 * "removedEvent"), an observer method removed from its core class (kind
 * "removedObserverMethod"), an observer method missing on the observer's own
 * local/community class (kind "missingObserverMethod"), a cron job whose model alias or method is gone (kind
 * "cronClass" / "cronMethod"), a class rewrite of a removed core class (kind
 * "deadRewrite") or a module's own admin frontName (kind
 * "adminRouter"), a rewrite or table definition under the pre-1.6 name of a
 * core resource group, ignored since OpenMage 20.17.0 (kind "deprecatedNode");
 * in system.xml a source, backend or frontend model that was removed (kind
 * "systemXmlClass");
 * in a .phtml template a call to a removed block or helper method (kind
 * "templateMethod").
 */
final class ConfigClassFinding
{
    public function __construct(
        public readonly string $file,
        public readonly int $line,
        public readonly string $value,
        public readonly string $kind,
        public readonly string $note,
    ) {
    }

    public function __toString(): string
    {
        if ($this->kind === 'areaEvent') {
            return sprintf('%s:%d: event "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'removedEvent') {
            return sprintf('%s:%d: removed event "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'removedObserverMethod') {
            return sprintf('%s:%d: removed observer method %s() - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'missingObserverMethod') {
            return sprintf('%s:%d: missing observer method %s() - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'cronClass') {
            return sprintf('%s:%d: cron model "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'cronMethod') {
            return sprintf('%s:%d: cron method %s() - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'deadRewrite') {
            return sprintf('%s:%d: dead rewrite "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'adminRouter') {
            return sprintf('%s:%d: admin router "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'deprecatedNode') {
            return sprintf('%s:%d: deprecated node "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'systemXmlClass') {
            return sprintf('%s:%d: system.xml model "%s" - %s', $this->file, $this->line, $this->value, $this->note);
        }

        if ($this->kind === 'templateMethod') {
            return sprintf('%s:%d: removed method %s() - %s', $this->file, $this->line, $this->value, $this->note);
        }

        $kindLabel = $this->kind === 'alias' ? 'factory alias' : 'class';

        return sprintf('%s:%d: removed %s "%s" - %s', $this->file, $this->line, $kindLabel, $this->value, $this->note);
    }
}
