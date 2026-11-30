<?php

namespace celo4ever\fieldslibrary\presets;

/**
 * Per-item report of a batch preset operation (install, import, file validation). Each item carries an
 * action — add, update, unchanged, skip, conflict, create, valid, invalid, error — and the preset it
 * concerns; batch-level errors (read-only mode, an unparseable payload) are kept apart.
 *
 * @internal
 */
final class BatchReport
{
    public const FAILED_ACTIONS = ['invalid', 'error'];

    private array $items = [];

    private array $errors = [];

    // Pre:  $operation names the batch ('install', 'import', 'validate')
    // Post: an empty report
    public function __construct(public readonly string $operation, public readonly bool $dryRun)
    {
    }

    // Pre:  $item has at least 'action'; usual keys are component, handle, uid, reason, errors, warnings,
    //       file, index
    // Post: $item is appended
    public function add(array $item): void
    {
        $this->items[] = $item;
    }

    // Pre:  $error is a ValidationOutcome::error() entry
    // Post: $error is appended to the batch-level errors
    public function addError(array $error): void
    {
        $this->errors[] = $error;
    }

    // Pre:  none
    // Post: returns the items in insertion order
    public function items(): array
    {
        return $this->items;
    }

    // Pre:  none
    // Post: returns the batch-level errors
    public function errors(): array
    {
        return $this->errors;
    }

    // Pre:  none
    // Post: returns action => number of items, in first-seen order
    public function counts(): array
    {
        $counts = [];
        foreach ($this->items as $item) {
            $counts[$item['action']] = ($counts[$item['action']] ?? 0) + 1;
        }

        return $counts;
    }

    // Pre:  none
    // Post: returns true when there are no batch-level errors and no item failed
    public function ok(): bool
    {
        if ($this->errors !== []) {
            return false;
        }
        foreach ($this->items as $item) {
            if (in_array($item['action'], self::FAILED_ACTIONS, true)) {
                return false;
            }
        }

        return true;
    }

    // Pre:  none
    // Post: returns the batch-level errors followed by every item error, item errors prefixed with the
    //       item's 'path' (or 'items[<n>]' when it has none)
    public function allErrors(): array
    {
        $errors = $this->errors;
        foreach ($this->items as $n => $item) {
            $prefix = $item['path'] ?? "items[{$n}]";
            foreach ($item['errors'] ?? [] as $error) {
                $errors[] = ValidationOutcome::error(
                    ValidationOutcome::joinPath($prefix, (string) $error['path']),
                    (string) $error['code'],
                    (string) $error['message'],
                );
            }
        }

        return $errors;
    }

    // Pre:  every item 'warnings' entry is a ValidationOutcome::warning() entry
    // Post: returns every item warning, in item order, its path prefixed with the item's 'path' (or
    //       'items[<n>]' when it has none), as allErrors() does for errors
    public function allWarnings(): array
    {
        $warnings = [];
        foreach ($this->items as $n => $item) {
            $prefix = $item['path'] ?? "items[{$n}]";
            foreach ($item['warnings'] ?? [] as $warning) {
                $warnings[] = ValidationOutcome::warning(
                    ValidationOutcome::joinPath($prefix, (string) $warning['path']),
                    (string) $warning['code'],
                    (string) $warning['message'],
                );
            }
        }

        return $warnings;
    }

    // Pre:  none
    // Post: returns {operation, dryRun, ok, counts, items}
    public function toArray(): array
    {
        return [
            'operation' => $this->operation,
            'dryRun' => $this->dryRun,
            'ok' => $this->ok(),
            'counts' => $this->counts(),
            'items' => $this->items,
        ];
    }
}
