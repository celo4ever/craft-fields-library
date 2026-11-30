<?php

namespace celo4ever\fieldslibrary\tests\Presets\Support;

use craft\events\ConfigEvent;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\presets\ConfigStore;

/**
 * ConfigStore in memory that behaves like craft\services\ProjectConfig for the preset paths: values are
 * cleaned with ProjectConfigHelper::cleanupConfig() (maps ksorted, empty arrays dropped), set() only
 * reports a change when the cleaned value differs (or $force), and every change runs the handlers whose
 * '{uid}' pattern matches the path, with tokenMatches filled in as Craft does.
 */
final class InMemoryConfigStore implements ConfigStore
{
    /** @var array<string, array> path => stored (cleaned) value */
    public array $values = [];

    /** @var list<array{0: string, 1: string, 2: ?string}> [operation, path, message] per write */
    public array $writes = [];

    /** @var list<array{0: string, 1: string, 2: callable}> [kind (change|remove), pattern, handler] */
    private array $handlers = [];

    // Pre:  $pattern is a project config path pattern with {uid} tokens; $handler takes a ConfigEvent
    // Post: $handler runs on every add/update of a matching path
    public function onChange(string $pattern, callable $handler): void
    {
        $this->handlers[] = ['change', $pattern, $handler];
    }

    // Pre:  as onChange()
    // Post: $handler runs on every removal of a matching path
    public function onRemove(string $pattern, callable $handler): void
    {
        $this->handlers[] = ['remove', $pattern, $handler];
    }

    // Pre:  none
    // Post: as ProjectConfig::get(): the value stored at $path, with every value stored below it nested in, so a map reads
    //       back the items set at their own paths
    public function get(string $path): mixed
    {
        $value = $this->values[$path] ?? null;
        foreach ($this->values as $key => $child) {
            if (str_starts_with($key, $path . '.')) {
                $value = is_array($value) ? $value : [];
                ProjectConfigHelper::traverseDataArray($value, substr($key, strlen($path) + 1), $child);
            }
        }

        return $value;
    }

    // Pre:  $value is a Project Config payload
    // Post: as ProjectConfig::set(): stores the cleaned value and runs the change handlers when it differs
    //       from the stored one or $force; returns whether the config was modified
    public function set(string $path, array $value, string $message, bool $force = false): bool
    {
        $clean = ProjectConfigHelper::cleanupConfig($value);
        $previous = $this->values[$path] ?? null;
        if ($clean === $previous && !$force) {
            return false;
        }
        $this->values[$path] = $clean;
        $this->writes[] = ['set', $path, $message];
        $this->dispatch('change', $path, $previous, $clean);

        return true;
    }

    // Pre:  none
    // Post: removes $path and runs the remove handlers when it existed
    public function remove(string $path, string $message): void
    {
        if (!array_key_exists($path, $this->values)) {
            return;
        }
        $previous = $this->values[$path];
        unset($this->values[$path]);
        $this->writes[] = ['remove', $path, $message];
        $this->dispatch('remove', $path, $previous, null);
    }

    // Pre:  $value is a payload as it arrives from another environment's YAML
    // Post: stores it as `project-config/apply` would and runs the change handlers, without logging a write
    public function applyExternal(string $path, array $value): void
    {
        $previous = $this->values[$path] ?? null;
        $this->values[$path] = ProjectConfigHelper::cleanupConfig($value);
        $this->dispatch('change', $path, $previous, $this->values[$path]);
    }

    // Pre:  $kind is 'change' or 'remove'
    // Post: every handler of $kind whose pattern matches $path ran once with a ConfigEvent for it
    private function dispatch(string $kind, string $path, mixed $old, mixed $new): void
    {
        foreach ($this->handlers as [$handlerKind, $pattern, $handler]) {
            if ($handlerKind !== $kind) {
                continue;
            }
            $regex = '/^' . str_replace('\{uid\}', '(' . ProjectConfig::UID_PATTERN . ')', preg_quote($pattern, '/')) . '$/';
            if (preg_match($regex, $path, $matches) !== 1) {
                continue;
            }
            $event = new ConfigEvent();
            $event->path = $path;
            $event->oldValue = $old;
            $event->newValue = $new;
            $event->tokenMatches = array_slice($matches, 1);
            $handler($event);
        }
    }
}
